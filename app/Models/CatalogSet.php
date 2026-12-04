<?php

namespace App\Models;

use App\Enums\Tcg;
use Database\Factories\CatalogSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Tcg $game
 * @property string $external_id
 * @property string $name
 * @property string|null $logo_url
 * @property string|null $symbol_url
 * @property string|null $code
 * @property string|null $series
 * @property string $language_code
 * @property Carbon|null $released_on
 * @property int $remote_total
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $repair_attempts_count
 * @property-read Collection<int, CatalogCard> $cards
 */
#[Fillable([
    'game',
    'external_id',
    'name',
    'code',
    'series',
    'logo_url',
    'symbol_url',
    'language_code',
    'released_on',
    'remote_total',
    'synced_at',
])]
class CatalogSet extends Model
{
    /** @use HasFactory<CatalogSetFactory> */
    use HasFactory;

    /**
     * @return HasMany<CatalogCard, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(CatalogCard::class);
    }

    /** @return HasMany<RepairAttempt, $this> */
    public function repairAttempts(): HasMany
    {
        return $this->hasMany(RepairAttempt::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game' => Tcg::class,
            'released_on' => 'date',
            'remote_total' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
