<?php

namespace App\Http\Controllers;

use App\Catalog\CatalogGames;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Enums\Tcg;
use App\Http\Controllers\Concerns\PresentsEstimates;
use App\Http\Requests\StoreEstimateRequest;
use App\Http\Requests\UpdateEstimateRequest;
use App\Models\CatalogCard;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Team;
use App\Notifications\Estimates\EstimatePublished;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EstimateController extends Controller
{
    use PresentsEstimates;

    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Estimate::class);

        $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $search = $request->string('search')->trim()->toString();
        $awaitingIntake = $request->query('view') === 'intake';
        $estimates = $current_team->estimates()
            ->with(['waiver' => fn ($query) => $query->whereBelongsTo($current_team)->select('id', 'team_number')])
            ->when(Inquiry::enabled(), fn ($query) => $query->with([
                'inquiry' => fn ($inquiries) => $inquiries->whereBelongsTo($current_team)->select('id', 'team_number'),
            ]))
            ->when($awaitingIntake, fn ($query) => $query
                ->where('status', EstimateStatus::Responded)
                ->whereHas('items', fn ($items) => $items->where('decision', EstimateDecision::Approved))
                ->whereDoesntHave('submission', fn ($query) => $query->whereBelongsTo($current_team)))
            ->when($search !== '', fn ($query) => $query->where(function (Builder $match) use ($search): void {
                if (preg_match('/^#?([0-9]+)$/D', $search, $number)) {
                    $match->where('team_number', (int) $number[1]);

                    return;
                }

                $match->whereLike('customer_name', "%{$search}%")->orWhereLike('customer_email', "%{$search}%");
            }))
            ->withCount('items')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Estimate $estimate) => [
                'id' => $estimate->team_number,
                'status' => $estimate->status->value,
                'statusLabel' => $estimate->isExpired() ? 'Expired' : $estimate->status->label(),
                'customerName' => $estimate->customer_name,
                'customerEmail' => $estimate->customer_email,
                'waiverId' => $estimate->waiver?->team_number,
                'inquiryId' => Inquiry::enabled() ? $estimate->inquiry?->team_number : null,
                'cardsCount' => $estimate->items_count,
                'totalCents' => $estimate->status === EstimateStatus::Responded
                    ? $estimate->approved_total_cents
                    : null,
                'currency' => $estimate->currency->value,
                'updatedAt' => $estimate->updated_at?->toISOString(),
            ]);

        return Inertia::render('estimates/index', [
            'estimates' => $estimates,
            'awaitingIntake' => $awaitingIntake,
            'search' => $search,
        ]);
    }

    public function create(Request $request, Team $current_team): Response
    {
        Gate::authorize('create', Estimate::class);

        $selected = $this->signedWaivers($current_team)
            ->where('team_number', $request->integer('waiver'))
            ->first();

        return Inertia::render('estimates/create', [
            'selectedWaiver' => $selected ? $this->waiverOption($selected) : null,
        ]);
    }

    public function waivers(Request $request, Team $current_team): JsonResponse
    {
        Gate::authorize('create', Estimate::class);

        $term = $request->string('q')->trim()->toString();

        $waivers = $this->signedWaivers($current_team)
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(function (Builder $inner) use ($like): void {
                    $inner->where('signer_name', 'like', $like)
                        ->orWhere('signer_email', 'like', $like);
                });
            })
            ->latest('signed_at')
            ->limit(20)
            ->get()
            ->map(fn (ServiceWaiver $waiver) => $this->waiverOption($waiver));

        return response()->json(['waivers' => $waivers]);
    }

    public function store(StoreEstimateRequest $request, Team $current_team): RedirectResponse
    {
        Gate::authorize('create', Estimate::class);

        $estimate = DB::transaction(function () use ($request, $current_team): Estimate {
            $waiver = $request->filled('service_waiver_id')
                ? $this->signedWaiver($current_team, $request->integer('service_waiver_id')) : null;
            $settings = $current_team->settings();
            $estimate = $current_team->estimates()->create([
                'service_waiver_id' => $waiver?->id,
                'user_id' => $this->authenticatedUser($request)->id,
                'status' => EstimateStatus::Draft,
                'currency' => $settings->currency,
                'tax_basis_points' => Estimate::cents((string) ($settings->tax_rate ?? '0')),
                'customer_name' => $waiver === null ? $request->validated('customer_name') : $waiver->signer_name,
                'customer_email' => $waiver === null ? $request->validated('customer_email') : $waiver->signer_email,
                'terms' => Estimate::TERMS,
            ]);

            if ($waiver !== null && $request->boolean('import_cards')) {
                $this->copyRoster($estimate, $waiver);
            }

            return $estimate;
        });

        return to_route('estimates.show', [$current_team, $estimate]);
    }

    public function show(Team $current_team, Estimate $estimate): Response
    {
        Gate::authorize('view', $estimate);
        $estimate->load([
            'items.catalogCard',
            'waiver' => fn ($query) => $query->whereBelongsTo($current_team)->with([
                'customer' => fn ($customers) => $customers->whereBelongsTo($current_team)->select('id', 'team_number'),
            ]),
        ]);
        $canPrepareWaiver = $estimate->inquiry_id === null && $estimate->needsIntakeWaiver()
            && $estimate->items->contains('decision', EstimateDecision::Approved);

        return Inertia::render('estimates/show', [
            'estimate' => $this->estimatePayload($estimate),
            'submissionId' => $estimate->submission()->whereBelongsTo($current_team)->value('team_number'),
            'matchingWaivers' => fn () => $estimate->needsIntakeWaiver()
                ? $estimate->matchingIntakeWaivers()->latest('signed_at')->get(['team_number as id', 'signer_name'])
                : [],
            'canPrepareWaiver' => $canPrepareWaiver,
            'shippingInstructions' => fn (): array => [
                'automatic' => $current_team->businessSettings->sends_shipping_instructions_on_sign ?? true,
                'hasMailingAddress' => filled($current_team->businessSettings?->mailing_address),
            ],
            'estimateCustomers' => fn () => $canPrepareWaiver
                ? $current_team->customers()->matchingEmail((string) $estimate->customer_email)->orderBy('name')->get(['team_number as id', 'name']) : [],
            'waiver' => $estimate->waiver === null ? null : [
                'id' => $estimate->waiver->team_number,
                'customerId' => $estimate->waiver->customer?->team_number,
                'isSigned' => $estimate->waiver->isSigned(),
                'isExpired' => $estimate->waiver->isExpired(),
                'signingUrl' => $estimate->waiver->signingUrl(),
                'signerName' => $estimate->waiver->signer_name,
                'signerEmail' => $estimate->waiver->signer_email,
                'shippingInstructionsSentAt' => $estimate->waiver->shipping_instructions_sent_at?->toISOString(),
                'cardCount' => count($estimate->waiver->card_roster ?? []),
            ],
            'tcgs' => Tcg::options(),
            'catalogGames' => CatalogGames::enabled(),
        ]);
    }

    public function update(UpdateEstimateRequest $request, Team $current_team, Estimate $estimate): RedirectResponse
    {
        Gate::authorize('update', $estimate);

        DB::transaction(function () use ($request, $estimate): void {
            $estimate = Estimate::query()->lockForUpdate()->findOrFail($estimate->id);
            if ($estimate->status !== EstimateStatus::Draft) {
                throw ValidationException::withMessages(['estimate' => 'Sent estimates stay as the customer received them. Create a new estimate to change the quote.']);
            }

            $rows = $request->items();
            $ids = array_filter(array_column($rows, 'id'), fn (?int $id): bool => $id !== null);
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['items' => 'Each card can only appear once in this save.']);
            }

            $existing = $estimate->items()->get()->keyBy('id');
            foreach ($ids as $id) {
                if (! $existing->has($id)) {
                    throw ValidationException::withMessages(['items' => 'Save only the cards on this estimate.']);
                }
            }

            if ($ids === []) {
                $estimate->items()->delete();
            } else {
                $estimate->items()->whereNotIn('id', $ids)->delete();
            }

            foreach ($rows as $index => $row) {
                $attributes = [
                    'catalog_card_id' => $row['catalog_card_id'],
                    'position' => $index + 1,
                    'name' => $row['name'],
                    'tcg' => $row['tcg'],
                    'collector_number' => filled($row['collector_number']) ? $row['collector_number'] : null,
                    'set_name' => filled($row['set_name']) ? $row['set_name'] : null,
                    'fee_cents' => Estimate::cents($row['fee']),
                ];

                if ($row['id'] === null) {
                    $estimate->items()->create($attributes);

                    continue;
                }

                $item = $existing->get($row['id']) ?? throw ValidationException::withMessages([
                    'items' => 'Save only the cards on this estimate.',
                ]);
                $item->update($attributes);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estimate saved.')]);

        return back();
    }

    public function destroy(Team $current_team, Estimate $estimate): RedirectResponse
    {
        Gate::authorize('delete', $estimate);
        $estimate->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estimate deleted.')]);

        return to_route('estimates.index', $current_team);
    }

    public function import(Team $current_team, Estimate $estimate): RedirectResponse
    {
        Gate::authorize('update', $estimate);

        DB::transaction(function () use ($estimate): void {
            $estimate = Estimate::query()->lockForUpdate()->findOrFail($estimate->id);
            if ($estimate->status !== EstimateStatus::Draft) {
                throw ValidationException::withMessages(['estimate' => 'Sent estimates stay as the customer received them.']);
            }

            $waiver = $estimate->waiver()->where('team_id', $estimate->team_id)->lockForUpdate()->first();
            if ($waiver === null || ($waiver->card_roster ?? []) === []) {
                throw ValidationException::withMessages(['estimate' => 'This waiver has no cards to add.']);
            }

            $this->copyRoster($estimate, $waiver);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cards from the waiver were added.')]);

        return back();
    }

    public function send(Team $current_team, Estimate $estimate): RedirectResponse
    {
        return $this->publishEstimate($current_team, $estimate, emailCustomer: true);
    }

    public function publish(Team $current_team, Estimate $estimate): RedirectResponse
    {
        return $this->publishEstimate($current_team, $estimate, emailCustomer: false);
    }

    private function publishEstimate(Team $current_team, Estimate $estimate, bool $emailCustomer): RedirectResponse
    {
        Gate::authorize('update', $estimate);

        DB::transaction(function () use ($current_team, $estimate, $emailCustomer): void {
            $estimate = Estimate::query()->lockForUpdate()->findOrFail($estimate->id);

            if ($estimate->status === EstimateStatus::Responded || $estimate->isExpired()) {
                throw ValidationException::withMessages(['estimate' => 'This estimate can no longer be sent.']);
            }

            if ($estimate->status === EstimateStatus::Draft) {
                if (! $estimate->items()->exists()) {
                    throw ValidationException::withMessages(['estimate' => 'Add at least one card before sharing the estimate.']);
                }

                if ($estimate->service_waiver_id !== null && $estimate->inquiry_id === null) {
                    $waiver = $this->signedWaiver($current_team, $estimate->service_waiver_id);
                    $estimate->customer_name = (string) $waiver->signer_name;
                    $estimate->customer_email = $waiver->signer_email;
                }

                $settings = $current_team->settings();
                $estimate->update([
                    'status' => EstimateStatus::Sent,
                    'currency' => $settings->currency,
                    'tax_basis_points' => Estimate::cents((string) ($settings->tax_rate ?? '0')),
                    'published_at' => now(),
                    'expires_at' => now()->addDays(30),
                ]);
            }

            if (blank($estimate->customer_name) || (($emailCustomer || $estimate->customer_email !== null)
                && ! filter_var($estimate->customer_email, FILTER_VALIDATE_EMAIL))) {
                throw ValidationException::withMessages(['estimate' => 'Email delivery requires a customer name and valid email address.']);
            }
            if ($emailCustomer) {
                Notification::route('mail', $estimate->customer_email)
                    ->notify((new EstimatePublished($estimate))->afterCommit());
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $emailCustomer ? __('Estimate sent.') : __('Estimate link ready to share.')]);

        return back();
    }

    /** @return HasMany<ServiceWaiver, Team> */
    private function signedWaivers(Team $team): HasMany
    {
        return $team->serviceWaivers()
            ->whereNotNull('signed_at')
            ->whereNotNull('signer_email')
            ->whereNotNull('signer_name');
    }

    /** @return array{id: int, signerName: string, signerEmail: string, cardCount: int, signedAt: string|null} */
    private function waiverOption(ServiceWaiver $waiver): array
    {
        return [
            'id' => $waiver->team_number,
            'signerName' => (string) $waiver->signer_name,
            'signerEmail' => (string) $waiver->signer_email,
            'cardCount' => count($waiver->card_roster ?? []),
            'signedAt' => $waiver->signed_at?->toISOString(),
        ];
    }

    private function signedWaiver(Team $team, int $waiverId): ServiceWaiver
    {
        $waiver = $team->serviceWaivers()->whereKey($waiverId)->first();

        if ($waiver === null || ! $waiver->isSigned() || blank($waiver->signer_email) || blank($waiver->signer_name)) {
            throw ValidationException::withMessages([
                'service_waiver_id' => 'Choose a signed waiver that includes the customer’s email.',
            ]);
        }

        return $waiver;
    }

    private function copyRoster(Estimate $estimate, ServiceWaiver $waiver): void
    {
        $roster = $waiver->card_roster ?? [];
        $catalogCards = $this->catalogCardsFor($roster);
        $lastPosition = $estimate->items()->max('position');
        $position = is_numeric($lastPosition) ? (int) $lastPosition : 0;

        foreach ($roster as $index => $card) {
            $position++;
            $catalog = $catalogCards[$index];
            $estimate->items()->create([
                'catalog_card_id' => $catalog?->id,
                'position' => $position,
                'name' => $catalog instanceof CatalogCard ? $catalog->name : $card['name'],
                'tcg' => $catalog instanceof CatalogCard ? $catalog->game->value : $card['tcg'],
                'collector_number' => $catalog instanceof CatalogCard
                    ? $catalog->collectorNumber()
                    : (filled($card['collector_number'] ?? null) ? $card['collector_number'] : null),
                'set_name' => $catalog instanceof CatalogCard
                    ? $catalog->catalogSet->name
                    : (filled($card['set_name'] ?? null) ? $card['set_name'] : null),
                'fee_cents' => 0,
            ]);
        }
    }

    /**
     * The catalog card the customer selected, or the single printing that matches the name and number they wrote down.
     *
     * @param  list<array{catalog_card_id?: ?int, name: string, tcg: string, collector_number?: ?string, set_name?: ?string, notes?: ?string}>  $roster
     * @return list<CatalogCard|null>
     */
    private function catalogCardsFor(array $roster): array
    {
        $ids = [];
        foreach ($roster as $card) {
            if (isset($card['catalog_card_id'])) {
                $ids[] = $card['catalog_card_id'];
            }
        }

        $byId = $ids === []
            ? new Collection
            : CatalogCard::query()->with('catalogSet')->whereKey($ids)->get()->keyBy('id');

        $names = [];
        $games = [];
        foreach ($roster as $card) {
            $id = $card['catalog_card_id'] ?? null;
            if ($id !== null && $byId->has($id)) {
                continue;
            }

            $names[] = $card['name'];
            $games[] = $card['tcg'];
        }

        $candidates = $names === []
            ? new Collection
            : CatalogCard::query()
                ->with('catalogSet')
                ->whereIn('name', array_values(array_unique($names)))
                ->whereIn('game', array_values(array_unique($games)))
                ->get();

        $matches = [];
        foreach ($roster as $card) {
            $id = $card['catalog_card_id'] ?? null;
            if ($id !== null && $byId->has($id)) {
                $matched = $byId->get($id);
                $matches[] = $matched instanceof CatalogCard ? $matched : null;

                continue;
            }

            $matches[] = $this->matchCatalogCard($card, $candidates);
        }

        return $matches;
    }

    /**
     * @param  array{catalog_card_id?: ?int, name: string, tcg: string, collector_number?: ?string, set_name?: ?string, notes?: ?string}  $card
     * @param  Collection<int, CatalogCard>  $candidates
     */
    private function matchCatalogCard(array $card, Collection $candidates): ?CatalogCard
    {
        $pool = $candidates->filter(function (CatalogCard $catalog) use ($card): bool {
            return $catalog->game->value === $card['tcg']
                && strcasecmp($catalog->name, $card['name']) === 0;
        })->values();

        if ($pool->isEmpty()) {
            return null;
        }

        $number = $card['collector_number'] ?? null;
        if (filled($number)) {
            $numbered = $pool->filter(fn (CatalogCard $catalog): bool => $this->sameCollectorNumber($number, $catalog))->values();
            if ($numbered->isEmpty()) {
                return null;
            }

            $pool = $numbered;
        }

        $setName = $card['set_name'] ?? null;
        if (filled($setName)) {
            $bySet = $pool->filter(fn (CatalogCard $catalog): bool => strcasecmp($catalog->catalogSet->name, $setName) === 0)->values();
            if ($bySet->isNotEmpty()) {
                $pool = $bySet;
            }
        }

        return $pool->count() === 1 ? $pool->first() : null;
    }

    private function sameCollectorNumber(string $rosterNumber, CatalogCard $catalog): bool
    {
        $wanted = mb_strtolower(trim($rosterNumber));

        foreach ([$catalog->number, $catalog->printed_number] as $printed) {
            if ($printed === null || $printed === '') {
                continue;
            }

            $printed = mb_strtolower(trim($printed));
            if ($printed === $wanted || str_starts_with($printed, $wanted.'/') || str_starts_with($wanted, $printed.'/')) {
                return true;
            }
        }

        return false;
    }
}
