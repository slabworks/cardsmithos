<?php

namespace App\Models;

use App\Enums\CardIssue;
use Database\Factories\RepairAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @phpstan-import-type TreatmentReading from Card
 *
 * @phpstan-type SharedRun array{name:string,variant?:string|null,details?:array<string,string|null>,readings?:list<TreatmentReading>,unexpected?:string|null,finish?:string|null,starting_weight?:numeric-string|int|float|null,products?:list<string>}
 *
 * @property int $id
 * @property list<SharedRun>|null $shared_runs
 * @property string $title
 * @property string $body
 * @property string|null $materials
 * @property string|null $observed_damage
 * @property list<string>|null $damage_tags
 * @property string|null $status
 * @property string|null $outcome
 * @property-read CatalogCard|null $card
 * @property-read CatalogSet $set
 * @property-read User $author
 */
#[Fillable(['catalog_set_id', 'catalog_card_id', 'user_id', 'source_card_id', 'shared_runs', 'title', 'body', 'materials', 'observed_damage', 'outcome', 'status', 'damage_tags'])]
class RepairAttempt extends Model implements HasMedia
{
    /** @use HasFactory<RepairAttemptFactory> */
    use HasFactory, InteractsWithMedia;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['shared_runs' => 'array', 'damage_tags' => 'array'];
    }

    /** @return list<string> */
    public function damageLabels(): array
    {
        return array_map(fn (string $tag): string => CardIssue::from($tag)->label(), $this->damage_tags ?? []);
    }

    /** @return BelongsTo<CatalogCard,$this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(CatalogCard::class, 'catalog_card_id');
    }

    /** @return BelongsTo<CatalogSet,$this> */
    public function set(): BelongsTo
    {
        return $this->belongsTo(CatalogSet::class, 'catalog_set_id');
    }

    /** @return BelongsTo<User,$this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
