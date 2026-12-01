<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\CustomerCardStatus;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Http\Requests\StoreCardRequest;
use App\Http\Requests\UpdateCardRequest;
use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CardController extends Controller
{
    use PresentsShopResources;

    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Submission::class);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'customer' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(CardStatus::class)],
        ]);
        $filters = [
            'name' => trim($validated['name'] ?? ''),
            'customer' => trim($validated['customer'] ?? ''),
            'status' => $validated['status'] ?? '',
        ];

        $cards = Card::query()
            ->join('submissions', 'submissions.id', '=', 'cards.submission_id')
            ->join('customers', 'customers.id', '=', 'submissions.customer_id')
            ->where('submissions.team_id', $current_team->id)
            ->when($filters['name'] !== '', fn ($query) => $query->where('cards.name', 'like', '%'.$filters['name'].'%'))
            ->when($filters['customer'] !== '', fn ($query) => $query->where('customers.name', 'like', '%'.$filters['customer'].'%'))
            ->when($filters['status'] !== '', fn ($query) => $query->where('cards.status', $filters['status']))
            ->select([
                'cards.id', 'cards.name', 'cards.tcg', 'cards.collector_number', 'cards.status',
                'cards.submission_id', 'cards.catalog_card_id', 'customers.id as customer_id', 'customers.name as customer_name',
            ])
            ->with('catalogCard:id,image_path')
            ->latest('cards.id')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Card $card): array {
                return [
                    'id' => $card->id,
                    'name' => $card->name,
                    'tcgLabel' => $card->tcg->label(),
                    'collector_number' => $card->collector_number,
                    'statusLabel' => $card->status->label(),
                    'statusColor' => $card->status->color(),
                    'imageUrl' => $card->catalogCard?->imageUrl(),
                    'customer' => [
                        'id' => $card->getAttribute('customer_id'),
                        'name' => $card->getAttribute('customer_name'),
                    ],
                    'submissionId' => $card->submission_id,
                ];
            });

        return Inertia::render('cards/index', [
            'cards' => $cards,
            'filters' => $filters,
            'statuses' => CardStatus::options(),
        ]);
    }

    public function edit(Team $current_team, Submission $submission, Card $card): Response
    {
        Gate::authorize('update', $card);

        $card->load(['media.marks', 'customerUpdate', 'catalogCard', 'treatments.creator', 'repairSteps']);
        $submission->load('customer.currentWaiver');
        $settings = $current_team->businessSettings;

        return Inertia::render('submissions/cards/edit', [
            'submission' => $this->submissionSummary($submission),
            'card' => $this->cardPayload($card),
            'shop' => [
                'currency' => $settings?->currency->value ?? 'USD',
                'hourlyRate' => $settings?->hourly_rate,
                'defaultFixedRate' => $settings?->default_fixed_rate,
            ],
            ...$this->workflowOptions(),
        ]);
    }

    public function store(StoreCardRequest $request, Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        DB::transaction(function () use ($request, $current_team, $submission): void {
            $card = $submission->cards()->make($this->applyCatalogCard([
                ...$request->validated(),
                'status' => $request->validated('status', CardStatus::Pending->value),
                'fee_is_manual' => $request->feeIsManual(),
            ], $request));

            $card->applyShopRate($current_team->businessSettings);
            $card->save();

            $this->startWorkIfNeeded($submission, $card);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card added.')]);

        return back();
    }

    public function update(UpdateCardRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $current_team, $submission, $card): void {
            $card = Card::query()->lockForUpdate()->findOrFail($card->id);
            $card->fill($this->applyCatalogCard([
                ...$request->safe()->except(['customer_status', 'customer_steps_taken', 'customer_discussion']),
                'fee_is_manual' => $request->feeIsManual(),
            ], $request));

            $card->applyShopRate($current_team->businessSettings);
            $card->save();

            if ($card->status !== CardStatus::InProgress) {
                $card->treatments()->whereNull('ended_at')->update(['ended_at' => now()]);
            }

            $this->syncCustomerUpdate($card, $request);
            $this->startWorkIfNeeded($submission, $card);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card updated.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('delete', $card);

        $card->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card removed.')]);

        return back();
    }

    private function syncCustomerUpdate(Card $card, UpdateCardRequest $request): void
    {
        if (! $request->exists('customer_status')
            && ! $request->exists('customer_steps_taken')
            && ! $request->exists('customer_discussion')) {
            return;
        }

        $card->customerUpdate()->updateOrCreate(
            [],
            [
                'status' => $request->validated('customer_status') ?? CustomerCardStatus::Pending->value,
                'steps_taken' => $request->validated('customer_steps_taken'),
                'discussion' => $request->validated('customer_discussion'),
            ],
        );
    }

    /**
     * A catalog pick stores that card's name, game, and collector number.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function applyCatalogCard(array $attributes, StoreCardRequest $request): array
    {
        $catalogCard = $request->catalogCard();

        if ($catalogCard === null) {
            return $attributes;
        }

        $attributes['name'] = $catalogCard->name;
        $attributes['tcg'] = $catalogCard->game;
        $attributes['collector_number'] = $catalogCard->collectorNumber();
        $attributes['catalog_card_id'] = $catalogCard->id;

        return $attributes;
    }

    /**
     * Starting work on any card moves a pending submission into progress.
     */
    private function startWorkIfNeeded(Submission $submission, Card $card): void
    {
        if (
            $submission->status === SubmissionStatus::Pending
            && $card->status->requiresSignedWaiver()
            && $submission->hasSignedWaiver()
        ) {
            $submission->update(['status' => SubmissionStatus::InProgress]);
        }
    }
}
