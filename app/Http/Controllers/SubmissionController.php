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
use App\Models\ServiceWaiver;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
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

        $request->validate([
            'status' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $status = $request->string('status')->toString();
        $search = $request->string('search')->trim()->toString();

        $submissions = $current_team->submissions()
            ->with([
                'customer.currentWaiver',
                'cards' => fn ($query) => $query->select('id', 'submission_id', 'name')->orderBy('id')->limit(2),
            ])
            ->withCount('cards')
            ->when($status === 'open', fn ($query) => $query->whereIn('status', [SubmissionStatus::Pending, SubmissionStatus::InProgress]))
            ->when(SubmissionStatus::tryFrom($status), fn ($query, $selected) => $query->where('status', $selected))
            ->when($search !== '', fn ($query) => $query->where(function (Builder $match) use ($search): void {
                if (preg_match('/^#([0-9]+)$/D', $search, $number)) {
                    $match->whereKey((int) $number[1]);

                    return;
                }

                $like = "%{$search}%";
                $match->whereHas('customer', fn ($customer) => $customer
                    ->whereLike('name', $like)->orWhereLike('email', $like)->orWhereLike('handle', $like))
                    ->orWhereHas('cards', fn ($card) => $card->whereLike('name', $like)->orWhereLike('collector_number', $like))
                    ->orWhereHas('shipments', fn ($shipment) => $shipment->whereLike('tracking_number', $like));

                if (ctype_digit($search)) {
                    $match->orWhere('submissions.id', (int) $search);
                }
            }))
            ->latest()
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Submission $submission) => [
                ...$this->submissionSummary($submission),
                'cardNames' => $submission->cards->pluck('name')->all(),
            ]);

        return Inertia::render('submissions/index', [
            'submissions' => $submissions,
            'filters' => [
                'status' => $status === 'open' ? 'open' : SubmissionStatus::tryFrom($status)?->value,
                'search' => $search,
            ],
            'statuses' => SubmissionStatus::options(),
        ]);
    }

    public function create(Request $request, Team $current_team): Response
    {
        Gate::authorize('create', Submission::class);

        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'customer' => ['nullable', 'integer'],
            'waiver' => ['nullable', 'integer'],
        ]);
        $search = $request->string('search')->trim()->toString();
        $selectedId = $request->integer('customer');

        $waivers = $current_team->serviceWaivers()->where('customer_id', $selectedId)
            ->whereNotNull('signed_at')->orderByDesc('signed_at')->orderByDesc('id')
            ->get(['id', 'signed_at', 'card_roster'])->map(fn (ServiceWaiver $waiver) => [
                'id' => $waiver->id,
                'signedDate' => $waiver->signed_at?->toDateString(),
                'cardCount' => count($waiver->card_roster ?? []),
            ]);

        return Inertia::render('submissions/create', [
            'waivers' => $waivers,
            'selectedWaiverId' => $request->filled('waiver')
                ? $waivers->firstWhere('id', $request->integer('waiver'))['id'] ?? null
                : ($waivers->count() === 1 ? $waivers->sole()['id'] : null),
            'customers' => fn () => $this->customerOptions($current_team, search: $search),
            'selectedCustomer' => $selectedId ? ($this->customerOptions($current_team, customerId: $selectedId)[0] ?? null) : null,
            'search' => $search,
        ]);
    }

    public function store(StoreSubmissionRequest $request, Team $current_team, CreateSubmission $createSubmission): RedirectResponse
    {
        Gate::authorize('create', Submission::class);

        $submission = $createSubmission->handle(
            $current_team,
            $this->authenticatedUser($request),
            $request->integer('customer_id'),
            $request->filled('notes') ? $request->string('notes')->toString() : null,
            $request->filled('waiver_id') ? $request->integer('waiver_id') : null,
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
        $taxRate = $submission->billingTaxRate($settings);
        $tax = round($feesTotal * $taxRate / 100, 2);

        return Inertia::render('submissions/show', [
            'submission' => $this->submissionSummary($submission),
            'customer' => $this->customerSummary($submission->customer),
            'sourceEstimateId' => $submission->sourceEstimate()?->id,
            'waiver' => fn () => $this->waiverPayload(($submission->service_waiver_id ? $current_team->serviceWaivers()->where('customer_id', $submission->customer_id)->find($submission->service_waiver_id) : null)
                ?? $submission->customer->currentWaiver
                ?? $current_team->serviceWaivers()->where('customer_id', $submission->customer_id)->orderByDesc('expires_at')->orderByDesc('id')->first()),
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
            'shop' => $this->submissionCardRates($submission, $settings),
            'customers' => Inertia::optional(fn () => $submission->sourceEstimate() === null ? $this->customerOptions($current_team) : []),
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

        DB::transaction(function () use ($current_team, $submission): void {
            $submission = $current_team->submissions()->lockForUpdate()->findOrFail($submission->id);
            abort_if(Submission::query()->whereKey($submission->id)->withForeignOwnership($current_team)->exists(), 409);

            $submission->delete();
        }, attempts: 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Submission deleted.')]);

        return to_route('submissions.index', ['current_team' => $current_team->slug]);
    }

    /**
     * @return list<array{id: int, name: string, email: ?string, hasSignedWaiver: bool}>
     */
    private function customerOptions(Team $team, ?string $search = null, ?int $customerId = null): array
    {
        return array_values($team->customers()
            ->select(['id', 'name', 'email'])
            ->withExists(['serviceWaivers as has_signed_waiver' => fn (Builder $waivers) => $waivers->whereNotNull('signed_at')])
            ->when($customerId !== null, fn ($query) => $query->whereKey($customerId))
            ->when($search !== null, fn ($query) => $query->limit(10))
            ->when($search !== null && $search !== '', fn ($query) => $query->where(fn ($customer) => $customer
                ->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")->orWhereLike('handle', "%{$search}%")))
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'hasSignedWaiver' => (bool) $customer->getAttribute('has_signed_waiver'),
            ])
            ->all());
    }
}
