<?php

namespace App\Models;

use App\Enums\EstimateDecision;
use App\Enums\Tcg;
use Database\Factories\EstimateItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $estimate_id
 * @property int|null $catalog_card_id
 * @property int $position
 * @property string $name
 * @property Tcg $tcg
 * @property string|null $collector_number
 * @property string|null $set_name
 * @property array{issues: list<string>, notes: ?string, photos: list<array{id: int, annotations: list<array{x: float, y: float, label: string}>}>}|null $inquiry_details
 * @property string|null $repair_notes
 * @property int $fee_cents
 * @property EstimateDecision|null $decision
 * @property-read Estimate $estimate
 * @property-read CatalogCard|null $catalogCard
 */
#[Fillable([
    'catalog_card_id',
    'position',
    'name',
    'tcg',
    'collector_number',
    'set_name',
    'repair_notes',
    'fee_cents',
    'inquiry_details',
    'decision',
])]
class EstimateItem extends Model
{
    /** @use HasFactory<EstimateItemFactory> */
    use HasFactory;

    /** @return BelongsTo<Estimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    /** @return BelongsTo<CatalogCard, $this> */
    public function catalogCard(): BelongsTo
    {
        return $this->belongsTo(CatalogCard::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'inquiry_details' => 'array',
            'tcg' => Tcg::class,
            'decision' => EstimateDecision::class,
            'fee_cents' => 'integer',
            'position' => 'integer',
        ];
    }
}
