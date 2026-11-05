<?php

namespace App\Http\Controllers;

use App\Enums\RateType;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Http\Requests\StoreInvoiceRequest;
use App\Models\Card;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Invoices are one-off PDFs: nothing is persisted.
 */
class InvoiceController extends Controller
{
    use PresentsShopResources;

    public function create(Team $current_team, Submission $submission): Response
    {
        Gate::authorize('view', $submission);

        $submission->load(['customer', 'cards', 'shipments']);
        $settings = $current_team->settings();

        $items = $submission->cards
            ->filter(fn (Card $card) => $card->estimated_fee !== null)
            ->map(fn (Card $card) => $card->rate_type === RateType::Hourly && $card->restoration_time
                ? [
                    'card_id' => $card->id,
                    'description' => "{$card->name} — {$card->tcg->label()} (hourly)",
                    'quantity' => round($card->restoration_time / 3600, 2),
                    'unit_price' => (float) ($settings->hourly_rate ?? 0),
                ]
                : [
                    'card_id' => $card->id,
                    'description' => "{$card->name} — {$card->tcg->label()}",
                    'quantity' => 1,
                    'unit_price' => (float) $card->estimated_fee,
                ])
            ->values();

        return Inertia::render('invoices/create', [
            'submission' => $this->submissionSummary($submission),
            'customer' => $this->customerSummary($submission->customer),
            'defaults' => [
                'invoice_number' => $this->defaultInvoiceNumber($submission),
                'issued_at' => now()->toDateString(),
                'items' => $items,
                'shipping' => (float) $submission->shipments->sum(fn (Shipment $shipment) => (float) $shipment->amount),
                'packaging' => 0,
                'handling' => 0,
                'tax_rate' => (float) ($settings->tax_rate ?? 0),
            ],
            'shop' => [
                'name' => $settings->company_name ?? $current_team->name,
                'currency' => $settings->currency->value,
                'contactEmail' => $settings->contact_email,
            ],
        ]);
    }

    /**
     * Build and stream the PDF. Submitted as a plain form so the browser downloads it.
     */
    public function store(StoreInvoiceRequest $request, Team $current_team, Submission $submission): SymfonyResponse
    {
        Gate::authorize('view', $submission);

        $submission->load('customer');
        $settings = $current_team->settings();
        $validated = $request->validated();

        $items = $request->collect('items')->map(fn (array $item) => [
            'description' => $item['description'],
            'quantity' => (float) $item['quantity'],
            'unit_price' => (float) $item['unit_price'],
            'total' => round((float) $item['quantity'] * (float) $item['unit_price'], 2),
        ]);

        $extras = collect([
            'Shipping' => (float) ($validated['shipping'] ?? 0),
            'Packaging' => (float) ($validated['packaging'] ?? 0),
            'Handling' => (float) ($validated['handling'] ?? 0),
        ])->filter(fn (float $amount) => $amount > 0);

        $subtotal = round($items->sum('total') + $extras->sum(), 2);
        $taxRate = (float) ($validated['tax_rate'] ?? 0);
        $tax = round(($subtotal - $extras->get('Shipping', 0)) * $taxRate / 100, 2);
        $total = round($subtotal + $tax, 2);

        $invoiceNumber = $validated['invoice_number'] ?? $this->defaultInvoiceNumber($submission);

        $pdf = Pdf::loadView('invoices.pdf', [
            'invoiceNumber' => $invoiceNumber,
            'issuedAt' => isset($validated['issued_at']) ? Carbon::parse($validated['issued_at']) : now(),
            'dueAt' => isset($validated['due_at']) ? Carbon::parse($validated['due_at']) : null,
            'shop' => $settings,
            'shopName' => $settings->company_name ?? $current_team->name,
            'customer' => $submission->customer,
            'submission' => $submission,
            'items' => $items,
            'extras' => $extras,
            'subtotal' => $subtotal,
            'taxRate' => $taxRate,
            'tax' => $tax,
            'total' => $total,
            'currency' => $settings->currency,
            'notes' => $validated['notes'] ?? null,
        ])->setPaper('letter');

        return $pdf->download(Str::slug($invoiceNumber).'.pdf');
    }

    private function defaultInvoiceNumber(Submission $submission): string
    {
        return sprintf('INV-%s-%04d', now()->format('Ymd'), $submission->id);
    }
}
