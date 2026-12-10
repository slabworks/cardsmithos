<?php

namespace App\Models;

use App\Enums\CardCondition;
use App\Enums\CardStatus;
use App\Enums\CustomerCardStatus;
use App\Enums\RateType;
use App\Enums\Tcg;
use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @phpstan-type TreatmentReading array{phase: string, time: string, weight: numeric-string|int|float, tempUnit?: 'C'|'F', temp?: numeric-string|int|float|null, rh?: numeric-string|int|float|null}
 * @phpstan-type TechniqueRun array{id?: string, name: string, tempUnit?: 'C'|'F', variant?: string|null, readings?: list<TreatmentReading>, unexpected?: string|null, details?: array<string, string|null>}
 *
 * @property int $id
 * @property int $submission_id
 * @property int|null $estimate_item_id
 * @property int|null $catalog_card_id
 * @property string $name
 * @property array{version: int, products: list<string>, steps: list<TechniqueRun>, ...}|null $treatment_worksheet
 * @property Tcg $tcg
 * @property string|null $collector_number
 * @property string|null $work_done
 * @property CardStatus $status
 * @property CardCondition|null $condition_before
 * @property CardCondition|null $condition_after
 * @property int|null $restoration_time
 * @property RateType $rate_type
 * @property string|null $estimated_fee
 * @property string|null $declared_value
 * @property bool $fee_is_manual
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Submission $submission
 * @property-read EstimateItem|null $estimateItem
 * @property-read CatalogCard|null $catalogCard
 * @property-read CardCustomerUpdate $customerUpdate
 */
#[Fillable([
    'submission_id',
    'estimate_item_id',
    'catalog_card_id',
    'name',
    'tcg',
    'collector_number',
    'work_done',
    'treatment_worksheet',
    'status',
    'condition_before',
    'condition_after',
    'restoration_time',
    'rate_type',
    'estimated_fee',
    'declared_value',
    'fee_is_manual',
])]
class Card extends Model implements HasMedia
{
    /** @use HasFactory<CardFactory> */
    use HasFactory;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    public const string PHOTOS_COLLECTION = 'photos';

    public const string CUSTOMER_PHOTOS_COLLECTION = 'customer_photos';

    protected static function booted(): void
    {
        static::created(function (Card $card): void {
            $card->customerUpdate()->firstOrCreate(
                [],
                ['status' => CustomerCardStatus::fromCardStatus($card->status ?? CardStatus::Pending)],
            );
        });
    }

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return BelongsTo<EstimateItem, $this> */
    public function estimateItem(): BelongsTo
    {
        return $this->belongsTo(EstimateItem::class);
    }

    /**
     * @return BelongsTo<CatalogCard, $this>
     */
    public function catalogCard(): BelongsTo
    {
        return $this->belongsTo(CatalogCard::class);
    }

    /**
     * Customer-facing progress for this card. The card is not copied.
     *
     * @return HasOne<CardCustomerUpdate, $this>
     */
    public function customerUpdate(): HasOne
    {
        return $this->hasOne(CardCustomerUpdate::class);
    }

    /** @return HasMany<CardRepairStep, $this> */
    public function repairSteps(): HasMany
    {
        return $this->hasMany(CardRepairStep::class)->orderBy('id');
    }

    /** @return HasMany<CardTreatment, $this> */
    public function treatments(): HasMany
    {
        return $this->hasMany(CardTreatment::class)->orderByDesc('id');
    }

    public function registerMediaCollections(): void
    {
        $disk = Media::diskName();

        $this->addMediaCollection(self::PHOTOS_COLLECTION)
            ->useDisk($disk)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/heic']);

        $this->addMediaCollection(self::CUSTOMER_PHOTOS_COLLECTION)
            ->useDisk($disk)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/heic']);
    }

    public function registerMediaConversions(?\Spatie\MediaLibrary\MediaCollections\Models\Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->nonQueued()
            ->width(400);
    }

    public function quotedFee(): ?string
    {
        $item = $this->estimateItem;

        return $item !== null && $item->estimate_id === $this->submission->sourceEstimate()?->id
            ? number_format($item->fee_cents / 100, 2, '.', '')
            : null;
    }

    /**
     * Apply the shop's rate to this card unless the fee was entered by hand.
     */
    public function applyShopRate(?BusinessSettings $settings): void
    {
        if ($this->fee_is_manual) {
            return;
        }

        $quotedFee = $this->quotedFee();
        if ($quotedFee !== null) {
            $this->estimated_fee = $quotedFee;
            $this->fee_is_manual = true;

            return;
        }

        if ($settings === null) {
            return;
        }

        $this->estimated_fee = match ($this->rate_type) {
            RateType::Hourly => $this->hourlyFee($settings),
            RateType::Flat => $settings->default_fixed_rate,
        };
    }

    private function hourlyFee(BusinessSettings $settings): ?string
    {
        if ($settings->hourly_rate === null || $this->restoration_time === null) {
            return null;
        }

        return number_format(($this->restoration_time / 3600) * (float) $settings->hourly_rate, 2, '.', '');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'treatment_worksheet' => 'array',
            'tcg' => Tcg::class,
            'status' => CardStatus::class,
            'condition_before' => CardCondition::class,
            'condition_after' => CardCondition::class,
            'restoration_time' => 'integer',
            'rate_type' => RateType::class,
            'estimated_fee' => 'decimal:2',
            'declared_value' => 'decimal:2',
            'fee_is_manual' => 'boolean',
        ];
    }
}
