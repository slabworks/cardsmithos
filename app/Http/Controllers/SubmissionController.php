<?php

namespace App\Http\Controllers;

use App\Actions\Submissions\CreateSubmission;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Http\Requests\StoreSubmissionRequest;
use App\Http\Requests\UpdateSubmissionRequest;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SubmissionController extends Controller
{
    use PresentsShopResources;

    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Submission::class);

        $status = SubmissionStatus::tryFrom((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $submissions = $current_team->submissions()
            ->with(['customer.currentWaiver'])
            ->withCount('cards')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->whereHas('customer', fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Submission $submission) => $this->submissionSummary($submission));

        return Inertia::render('submissions/index', [
            'submissions' => $submissions,
            'filters' => [
                'status' => $status?->value,
                'search' => $search,
            ],
            'statuses' => SubmissionStatus::options(),
        ]);
    }

    public function create(Request $request, Team $current_team): Response
    {
        Gate::authorize('create', Submission::class);

        return Inertia::render('submissions/create', [
            'customers' => $this->customerOptions($current_team),
            'selectedCustomerId' => $request->integer('customer') ?: null,
        ]);
    }

    public function store(StoreSubmissionRequest $request, Team $current_team, CreateSubmission $createSubmission): RedirectResponse
    {
        Gate::authorize('create', Submission::class);

        $submission = $createSubmission->handle(
            $current_team,
            $request->user(),
            (int) $request->validated('customer_id'),
            $request->validated('notes'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Submission created.')]);

        return to_route('submissions.show', ['current_team' => $current_team->slug, 'submission' => $submission]);
    }

    public function show(Team $current_team, Submission $submission): Response
    {
        Gate::authorize('view', $submission);

        $submission->load([
            'customer.currentWaiver',
            'cards' => fn ($query) => $query->with(['media.marks', 'customerUpdate', 'catalogCard', 'treatments.creator', 'repairSteps'])->orderBy('id'),
            'payments' => fn ($query) => $query->orderByDesc('paid_at')->orderByDesc('id'),
            'shipments' => fn ($query) => $query->orderByDesc('shipped_at')->orderByDesc('id'),
        ]);

        $settings = $current_team->businessSettings;
        $feesTotal = $submission->cards->sum(fn (Card $card) => (float) $card->estimated_fee);
        $shippingTotal = $submission->shipments->sum(fn (Shipment $shipment) => (float) $shipment->amount);
        $paidTotal = $submission->payments->sum(fn (Payment $payment) => (float) $payment->amount);
        $taxRate = (float) ($settings === null ? 0 : $settings->tax_rate);
        $tax = round(($feesTotal + $shippingTotal) * $taxRate / 100, 2);

        return Inertia::render('submissions/show', [
            'submission' => $this->submissionSummary($submission),
            'customer' => $this->customerSummary($submission->customer),
            'waiver' => $this->waiverPayload($submission->customer->currentWaiver),
            'cards' => $submission->cards->map(fn (Card $card) => $this->cardPayload($card))->values(),
            'payments' => $submission->payments->map(fn (Payment $payment) => $this->paymentPayload($payment))->values(),
            'shipments' => $submission->shipments->map(fn (Shipment $shipment) => $this->shipmentPayload($shipment))->values(),
            'totals' => [
                'fees' => number_format($feesTotal, 2, '.', ''),
                'shipping' => number_format($shippingTotal, 2, '.', ''),
                'tax' => number_format($tax, 2, '.', ''),
                'taxRate' => $taxRate,
                'paid' => number_format($paidTotal, 2, '.', ''),
                'balance' => number_format($feesTotal + $shippingTotal + $tax - $paidTotal, 2, '.', ''),
            ],
            'shop' => [
                'currency' => $settings?->currency->value ?? 'USD',
                'hourlyRate' => $settings?->hourly_rate,
                'defaultFixedRate' => $settings?->default_fixed_rate,
            ],
            'customers' => Inertia::defer(fn () => $this->customerOptions($current_team)),
            ...$this->workflowOptions(),
        ]);
    }

    public function update(UpdateSubmissionRequest $request, Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        DB::transaction(function () use ($request, $submission): void {
            $submission = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            $submission->update($request->validated());

            if (in_array($submission->status, [SubmissionStatus::Complete, SubmissionStatus::Cancelled], true)) {
                CardTreatment::query()->whereIn('card_id', $submission->cards()->select('id'))
                    ->whereNull('ended_at')->update(['ended_at' => now()]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Submission updated.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('delete', $submission);

        $submission->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Submission deleted.')]);

        return to_route('submissions.index', ['current_team' => $current_team->slug]);
    }

    /**
     * @return list<array{id: int, name: string, hasSignedWaiver: bool}>
     */
    private function customerOptions(Team $team): array
    {
        return array_values($team->customers()
            ->with('currentWaiver')
            ->orderBy('name')
            ->get()
            ->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'hasSignedWaiver' => $customer->hasSignedWaiver(),
            ])
            ->all());
    }
}
