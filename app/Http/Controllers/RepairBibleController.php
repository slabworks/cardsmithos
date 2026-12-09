<?php

namespace App\Http\Controllers;

use App\Catalog\SearchCatalogCards;
use App\Catalog\SetRepairSummary;
use App\Enums\CardIssue;
use App\Enums\CardStatus;
use App\Http\Requests\StoreRepairAttemptRequest;
use App\Models\Card;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\Media;
use App\Models\RepairAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RepairBibleController extends Controller
{
    public function index(Request $request, SearchCatalogCards $search): Response
    {
        $request->validate(['q' => 'nullable|string|max:120', 'set_id' => 'nullable|integer|exists:catalog_sets,id', 'has_entries' => 'sometimes|boolean']);
        $term = trim($request->string('q')->toString());
        $like = '%'.addcslashes($term, '%_\\').'%';

        return Inertia::render('repair-bible/index', [
            'draft' => $request->filled('source_card_id') ? $this->worksheetDraft($request) : null,
            'q' => $term,
            'hasEntries' => $request->boolean('has_entries'),
            'selectedSetId' => $request->integer('set_id') ?: null,
            'damageOptions' => CardIssue::options(),
            'setOptions' => $this->setOptions(),

            'sets' => CatalogSet::query()->withCount('repairAttempts')
                ->when($request->boolean('has_entries'), fn ($query) => $query->has('repairAttempts'))
                ->when($request->filled('set_id'), fn ($query) => $query->whereKey($request->integer('set_id')))
                ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhereIn('id', $search->matching($term)->select('catalog_set_id'))))
                ->orderBy('name')->orderBy('id')->paginate(24)->withQueryString()->through(fn (CatalogSet $set): array => [...$this->setInfo($set), 'entryCount' => $set->repair_attempts_count, 'logoUrl' => $set->logo_url, 'symbolUrl' => $set->symbol_url]),
        ]);
    }

    public function guide(string $slug): Response
    {
        $files = glob(app_path('Documents/techniques/*/'.$slug.'.md')) ?: [];
        abort_unless(count($files) === 1, 404);
        $content = file_get_contents($files[0]);
        abort_if($content === false, 404);

        $content = preg_replace_callback('~\[([^\]]+)\]\(([^:()]+\.md)\)~', function (array $match) use ($files): string {
            $target = realpath(dirname($files[0]).'/'.$match[2]);
            if (! $target || ! str_starts_with($target, app_path('Documents/techniques/'))) {
                return $match[1];
            }

            return '['.$match[1].']('.route('repair-bible.guide', pathinfo($target, PATHINFO_FILENAME)).')';
        }, $content);

        return Inertia::render('repair-bible/guide', ['html' => $this->markdown($content)]);
    }

    private function checkSource(Card $card): void
    {
        Gate::authorize('update', $card);
        if (! in_array($card->status, [CardStatus::Complete, CardStatus::Repaired, CardStatus::Failed], true)) {
            throw ValidationException::withMessages(['source_card_id' => 'Finish the card before sharing its repair.']);
        }
    }

    /** @return array<string,mixed> */
    private function worksheetDraft(Request $request): array
    {
        $card = Card::query()->findOrFail($request->integer('source_card_id'));
        $this->checkSource($card);
        $sheet = $card->treatment_worksheet ?? [];
        $printing = $card->catalogCard;
        $steps = $sheet['steps'] ?? [];

        return [
            'id' => $card->id, 'version' => $sheet['version'] ?? 0,
            'title' => Str::limit($card->name.' repair', 180, ''),
            'body' => implode("\n", array_map(fn (array $step, int $i) => ($i + 1).'. '.$step['name'].(empty($step['variant']) ? '' : ' ('.$step['variant'].')'), $steps, array_keys($steps))),
            'materials' => implode(', ', $sheet['products'] ?? []),
            'status' => match ($card->status) {
                CardStatus::Repaired => 'success', CardStatus::Failed => 'failure', default => ''
            },
            'outcome' => $card->condition_after?->label(),
            'card' => $printing ? [...$this->cardInfo($printing), 'imageUrl' => $printing->imageUrl()] : null,
            'readingCount' => array_sum(array_map(fn (array $run) => count($run['readings'] ?? []), $steps)),
            'unexpectedCount' => count(array_filter(array_column($steps, 'unexpected'))),
        ];
    }

    /** @return list<array{id:int,name:string,context:string,code:?string}> */
    private function setOptions(): array
    {
        return array_values(CatalogSet::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'game', 'language_code', 'series', 'released_on', 'code'])->map(fn (CatalogSet $set): array => [...$this->setInfo($set), 'code' => $set->code])->all());
    }

    public function searchCards(Request $request, SearchCatalogCards $search): JsonResponse
    {
        $request->validate(['q' => 'required|string|max:120', 'set_id' => 'nullable|integer|exists:catalog_sets,id', 'has_entries' => 'sometimes|boolean']);
        $cards = $search->matching($request->string('q')->trim()->toString())
            ->when($request->boolean('has_entries'), fn ($query) => $query->has('catalogSet.repairAttempts'))
            ->when($request->filled('set_id'), fn ($query) => $query->where('catalog_set_id', $request->integer('set_id')))
            ->with('catalogSet')->orderBy('name')->orderBy('catalog_set_id')->orderBy('id')->limit(20)->get();

        return response()->json(['cards' => $cards->map(fn (CatalogCard $card): array => [...$this->cardInfo($card), 'imageUrl' => $card->imageUrl()])]);
    }

    public function card(CatalogCard $card): RedirectResponse
    {
        return to_route('repair-bible.set', $card->catalog_set_id);
    }

    public function set(Request $request, CatalogSet $set, SetRepairSummary $summary): Response
    {
        $request->validate(['status' => 'nullable|in:success,failure', 'damage' => ['nullable', Rule::enum(CardIssue::class)], 'sort' => 'nullable|in:newest,damage']);
        $damage = $request->string('damage')->toString();
        $sort = $request->string('sort', 'newest')->toString();
        $status = $request->string('status')->toString();
        $query = RepairAttempt::query()->where('catalog_set_id', $set->id)
            ->when($status !== '', fn ($query) => $query->where('status', $status));

        $damageCounts = array_fill_keys(CardIssue::values(), 0);
        $allDamageCount = 0;
        $groups = (clone $query)->select('damage_tags')->selectRaw('count(*) as entries')->groupBy('damage_tags')->get();
        foreach ($groups as $group) {
            $total = $group->getAttribute('entries');
            $entries = is_numeric($total) ? (int) $total : 0;
            $allDamageCount += $entries;
            foreach ($group->damage_tags ?? [] as $tag) {
                $damageCounts[$tag] += $entries;
            }
        }
        $query->when($damage !== '', fn ($query) => $query->whereJsonContains('damage_tags', $damage))
            ->when($sort === 'damage', fn ($query) => $query->orderByRaw('case when damage_tags is null then 1 else 0 end')->orderBy('damage_tags->[0]'));

        return Inertia::render('repair-bible/listing', [
            'set' => $this->setInfo($set),
            'status' => $status,
            'setOptions' => fn () => $request->user() ? $this->setOptions() : [],
            'damageCounts' => $damageCounts,
            'allDamageCount' => $allDamageCount,
            'damage' => $damage, 'sort' => $sort, 'damageOptions' => CardIssue::options(),
            'summary' => Inertia::defer(fn () => $summary->forSet($set)),
            'attempts' => $query->with(['author:id,name', 'card'])->latest('id')->paginate(20)->withQueryString()->through(fn (RepairAttempt $attempt): array => [
                'id' => $attempt->id, 'title' => $attempt->title, 'author' => $attempt->author->name, 'status' => $attempt->status, 'damageLabels' => $attempt->damageLabels(),
                'cardName' => $attempt->card?->name, 'number' => $attempt->card?->collectorNumber(),
            ]),
        ]);
    }

    public function show(Request $request, RepairAttempt $attempt): Response
    {
        $votes = DB::table('repair_attempt_votes')->where('repair_attempt_id', $attempt->id);
        $counts = (clone $votes)->selectRaw('reaction, count(*) as total')->groupBy('reaction')->pluck('total', 'reaction')->map(fn (mixed $total): int => is_numeric($total) ? (int) $total : 0);

        $discussion = DB::table('repair_attempt_comments as comments')->join('users', 'users.id', '=', 'comments.user_id')
            ->where('comments.repair_attempt_id', $attempt->id)
            ->select(['comments.id', 'comments.parent_id', 'users.name as author', 'comments.body', 'comments.created_at']);
        $threads = (clone $discussion)->whereNull('comments.parent_id')->orderByDesc('comments.id')->paginate(20);
        $replies = (clone $discussion)->whereIn('comments.thread_id', $threads->pluck('id'))->orderBy('comments.id')->get();

        return Inertia::render('repair-bible/show', [
            'votes' => [
                'like' => (int) $counts->get('like', 0),
                'dislike' => (int) $counts->get('dislike', 0),
                'mine' => $request->user() ? $votes->where('user_id', $request->user()->id)->value('reaction') : null,
            ],
            'comments' => $threads,
            'replies' => $replies,
            'commentCount' => (clone $discussion)->count(),
            'card' => $attempt->card ? $this->cardInfo($attempt->card) : null,
            'set' => $this->setInfo($attempt->set),
            'attempt' => [
                'id' => $attempt->id, 'title' => $attempt->title, 'author' => $attempt->author->name, 'status' => $attempt->status, 'damageLabels' => $attempt->damageLabels(), 'materialsHtml' => $this->markdown($attempt->materials), 'outcomeHtml' => $this->markdown($attempt->outcome),
                'sharedRuns' => $attempt->shared_runs,
                'observedDamageHtml' => $this->markdown($attempt->observed_damage),
                'html' => $this->markdown($attempt->body),
                'attachments' => $attempt->getMedia('attachments')->map(fn ($media): array => [
                    'url' => $media->getTemporaryUrl(Media::temporaryUrlExpiresAt()), 'video' => str_starts_with((string) $media->mime_type, 'video/'),
                ])->values(),
            ],
        ]);
    }

    private function markdown(?string $text): ?string
    {
        return $text === null ? null : Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    public function store(StoreRepairAttemptRequest $request, CatalogCard $card): RedirectResponse
    {
        return $this->publish($request, $card->catalogSet, $card);
    }

    public function storeForSet(StoreRepairAttemptRequest $request, CatalogSet $set): RedirectResponse
    {
        $request->validate(['catalog_card_id' => ['nullable', 'integer', Rule::exists('catalog_cards', 'id')->where('catalog_set_id', $set->id)]]);
        $card = $request->filled('catalog_card_id') ? $set->cards()->findOrFail($request->integer('catalog_card_id')) : null;

        return $this->publish($request, $set, $card);
    }

    private function publish(StoreRepairAttemptRequest $request, CatalogSet $set, ?CatalogCard $card): RedirectResponse
    {
        $attempt = DB::transaction(function () use ($request, $set, $card): RepairAttempt {
            $source = null;
            $shared = null;
            if ($request->filled('source_card_id')) {
                $source = Card::query()->lockForUpdate()->findOrFail($request->integer('source_card_id'));
                $this->checkSource($source);
                $existing = RepairAttempt::query()->where('source_card_id', $source->id)->first();
                if ($existing) {
                    return $existing;
                }
                $sheet = $source->treatment_worksheet ?? [];
                if (($sheet['version'] ?? 0) !== $request->integer('worksheet_version') || ($source->catalog_card_id && $source->catalog_card_id !== $card?->id)) {
                    throw ValidationException::withMessages(['source_card_id' => 'Reload the completed card to review its current worksheet and printing.']);
                }
                if ($request->boolean('share_measurements')) {
                    $shared = array_map(fn (array $step) => [...Arr::only($step, ['name', 'variant', 'details', 'readings', 'unexpected']), 'finish' => $sheet['finish'] ?? null, 'starting_weight' => $sheet['weight'] ?? null, 'products' => $sheet['products'] ?? []], $sheet['steps'] ?? []);
                }
            }
            $tags = array_filter($request->array('damage_tags'), is_string(...));
            sort($tags, SORT_STRING);
            $attempt = RepairAttempt::create([
                'damage_tags' => $tags ?: null,
                'source_card_id' => $source?->id, 'shared_runs' => $shared,
                'title' => $request->validated('title'),
                'body' => $request->validated('body'),
                'observed_damage' => $request->validated('observed_damage'),
                'materials' => $request->validated('materials'),
                'status' => $request->validated('status'),
                'outcome' => $request->validated('outcome'),
                'catalog_set_id' => $set->id,
                'catalog_card_id' => $card?->id,
                'user_id' => $request->user()?->getKey() ?? abort(401),
            ]);
            try {
                foreach ($request->file('attachments', []) as $file) {
                    $attempt->addMedia($file)->usingFileName(Str::uuid().'.'.$file->extension())->toMediaCollection('attachments');
                }
            } catch (\Throwable $exception) {
                $attempt->clearMediaCollection('attachments');
                throw $exception;
            }

            return $attempt;
        });

        return to_route('repair-bible.show', $attempt);
    }

    /** @return array{id:int,name:string,context:string} */
    private function setInfo(CatalogSet $set): array
    {
        return ['id' => $set->id, 'name' => $set->name, 'context' => implode(' · ', array_filter([$set->game->value, $set->language_code, $set->series, $set->released_on?->toDateString()]))];
    }

    /** @return array{id:int,name:string,number:?string,set:array{id:int,name:string,context:string}} */
    private function cardInfo(CatalogCard $card): array
    {
        return ['id' => $card->id, 'name' => $card->name, 'number' => $card->collectorNumber(), 'set' => $this->setInfo($card->catalogSet)];
    }
}
