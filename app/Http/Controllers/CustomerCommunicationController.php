<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendCustomerCommunicationRequest;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use App\Notifications\Customers\CustomerCommunication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomerCommunicationController extends Controller
{
    public function index(Team $current_team, Customer $customer): Response
    {
        Gate::authorize('view', $customer);

        return Inertia::render('customers/communications', [
            'customer' => ['id' => $customer->team_number, ...$customer->only(['name', 'email'])],
            'submissions' => $customer->submissions()->with(['cards', 'shipments', 'payments', 'estimate:id,team_id,currency,tax_basis_points'])->latest()->get()->map(fn (Submission $submission) => [
                'id' => $submission->team_number,
                'status' => $submission->status->label(),
                'invoice' => $this->invoiceTotals($submission, $current_team),
                'createdAt' => $submission->created_at?->toISOString(),
            ]),
        ]);
    }

    public function store(SendCustomerCommunicationRequest $request, Team $current_team, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);
        $submission = $customer->submissions()->where('team_id', $current_team->id)->findOrFail($request->integer('submission_id'));

        if (blank($customer->email)) {
            throw ValidationException::withMessages(['email' => __('Add an email address to this customer before sending.')]);
        }

        $user = $this->authenticatedUser($request);
        $type = $request->string('type')->toString();
        $lines = match ($type) {
            'received' => [__('Your package has been received and your cards are in the queue. :name will be in contact with progress.', ['name' => $user->name])],
            'progress' => [__('There is progress on your cards. Please check your customer portal for the latest updates and photos.')],
            'finished' => [__('Your cards are finished! :name will be in contact with next steps. You can reach them at :email.', ['name' => $user->name, 'email' => $user->email])],
            'shipped' => [__('Your package has been shipped. Your tracking number is :tracking.', ['tracking' => $request->string('tracking_number')->toString()]), __('If you have any questions, contact :name at :email.', ['name' => $user->name, 'email' => $user->email])],
            'invoice' => $this->invoiceLines($submission, $current_team, $request->float('additional_fees'), $request->float('shipping_needed')),
            default => throw ValidationException::withMessages(['type' => __('Choose a supported email option.')]),
        };

        Notification::route('mail', $customer->email)->notify(new CustomerCommunication(
            $customer->name,
            $type,
            $submission->portalUrl(),
            $user->name,
            $user->email,
            $lines,
            $customer->team_id,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email queued for :email.', ['email' => $customer->email])]);

        return back();
    }

    /** @return list<string> */
    private function invoiceLines(Submission $submission, Team $team, float $additionalFees, float $shippingNeeded): array
    {
        $totals = $this->invoiceTotals($submission, $team, $additionalFees, $shippingNeeded);
        $money = fn (float $amount): string => $totals['currency'].' '.number_format($amount, 2);

        return [
            __('Estimated invoice for submission #:id. These amounts are estimates and may change.', ['id' => $submission->team_number]),
            'Card fees: '.$money($totals['fees']),
            'Additional fees: '.$money($additionalFees),
            'Recorded shipping: '.$money($totals['shipping']),
            'Additional shipping needed: '.$money($shippingNeeded),
            'Tax: '.$money($totals['tax']),
            'Estimated total: '.$money($totals['total']),
            'Payments received: '.$money($totals['paid']),
            'Estimated balance due: '.$money($totals['balance']),
            'Credit remaining: '.$money($totals['credit']),
            'Please pay with the agreed upon method.',
            $totals['unpricedCards'] > 0
                ? 'Some cards do not yet have an estimated fee. Their fees are not included.'
                : 'Card fees reflect the current estimates on file.',
            'Shipping includes recorded costs and the additional estimate above. Any shipping not yet priced is excluded.',
        ];
    }

    /** @return array{currency: string, fees: float, shipping: float, paid: float, taxRate: float, tax: float, total: float, balance: float, credit: float, unpricedCards: int} */
    private function invoiceTotals(Submission $submission, Team $team, float $additionalFees = 0, float $shippingNeeded = 0): array
    {
        $submission->loadMissing(['cards', 'shipments', 'payments']);
        $settings = $team->settings();
        $fees = round($submission->cards->sum(fn (Card $card): float => (float) $card->estimated_fee), 2);
        $shipping = round($submission->shipments->sum(fn (Shipment $shipment): float => (float) $shipment->amount), 2);
        $paid = round($submission->payments->sum(fn (Payment $payment): float => (float) $payment->amount), 2);
        $taxRate = $submission->billingTaxRate($settings);
        $subtotal = round($fees + $shipping + $additionalFees + $shippingNeeded, 2);
        $tax = round(($fees + $additionalFees) * $taxRate / 100, 2);
        $total = round($subtotal + $tax, 2);

        return [
            'currency' => $submission->billingCurrency($settings)->value,
            'fees' => $fees,
            'shipping' => $shipping,
            'paid' => $paid,
            'taxRate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'balance' => max(0, round($total - $paid, 2)),
            'credit' => max(0, round($paid - $total, 2)),
            'unpricedCards' => $submission->cards->whereNull('estimated_fee')->count(),
        ];
    }
}
