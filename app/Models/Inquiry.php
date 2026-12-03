<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\InquiryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property bool $in_person_drop_off
 * @property string $email
 * @property list<array{catalog_card_id?: int|null, name: string, tcg: string, collector_number?: string|null, set_name?: string|null, notes?: string|null, issues?: list<string>}> $cards
 * @property int|null $service_waiver_id
 * @property int|null $customer_id
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property Carbon $created_at
 * @property-read Team $team
 * @property-read ServiceWaiver|null $waiver
 * @property-read Customer|null $customer
 */
#[Fillable(['name', 'email', 'in_person_drop_off', 'cards'])]
class Inquiry extends Model implements HasMedia
{
    /** @use HasFactory<InquiryFactory> */
    use HasFactory;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    public const string PHOTOS_COLLECTION = 'damage_photos';

    public static function enabled(): bool
    {
        return (bool) config('cardsmithos.inquiries.enabled');
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<ServiceWaiver, $this> */
    public function waiver(): BelongsTo
    {
        return $this->belongsTo(ServiceWaiver::class, 'service_waiver_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return Builder<ServiceWaiver> */
    public function matchingSignedWaivers(): Builder
    {
        return ServiceWaiver::query()->where('team_id', $this->team_id)->whereNotNull('signed_at')
            ->where(fn (Builder $query) => $query->whereNull('customer_id')->orWhereHas('customer',
                fn (Builder $customers) => $customers->where('team_id', $this->team_id)))
            ->whereRaw('LOWER(TRIM(signer_email)) = ?', [$this->email]);
    }

    /** @return HasMany<Estimate, $this> */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTOS_COLLECTION)
            ->useDisk(Media::diskName())
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['in_person_drop_off' => 'boolean', 'cards' => 'array', 'confirmed_at' => 'immutable_datetime'];
    }
}
