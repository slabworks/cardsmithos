<?php

namespace App\Models;

use App\Enums\Currency;
use Database\Factories\BusinessSettingsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int $team_id
 * @property string|null $company_name
 * @property string|null $store_slug
 * @property string|null $bio
 * @property string|null $hourly_rate
 * @property string|null $default_fixed_rate
 * @property Currency $currency
 * @property string|null $tax_rate
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $instagram_handle
 * @property string|null $tiktok_handle
 * @property string|null $country
 * @property string|null $location_name
 * @property string|null $mailing_address
 * @property string|null $waiver_agreement_text
 * @property bool $is_listed_in_directory
 * @property bool $sends_shipping_instructions_on_sign
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 */
#[Fillable([
    'company_name',
    'store_slug',
    'bio',
    'hourly_rate',
    'default_fixed_rate',
    'currency',
    'tax_rate',
    'contact_email',
    'contact_phone',
    'instagram_handle',
    'tiktok_handle',
    'country',
    'location_name',
    'mailing_address',
    'waiver_agreement_text',
    'is_listed_in_directory',
    'sends_shipping_instructions_on_sign',
])]
class BusinessSettings extends Model implements HasMedia
{
    /** @use HasFactory<BusinessSettingsFactory> */
    use HasFactory;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    public const string LOGO_COLLECTION = 'shop-logo';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::LOGO_COLLECTION)->singleFile()
            ->useDisk(Media::diskName())->acceptsMimeTypes(['image/png', 'image/jpeg']);
    }

    public function invoiceLogoDataUri(): ?string
    {
        $logo = $this->getFirstMedia(self::LOGO_COLLECTION);
        if ($logo === null) {
            return null;
        }
        $contents = Storage::disk($logo->disk)->get($logo->getPathRelativeToRoot());

        return $contents === null ? null : 'data:'.$logo->mime_type.';base64,'.base64_encode($contents);
    }

    public function logoUrl(): ?string
    {
        $logo = $this->getFirstMedia(self::LOGO_COLLECTION);

        return $logo === null ? null : route('shop-logo', ['uuid' => $logo->uuid]);
    }

    /**
     * Mirrors the database defaults so a freshly created row reads correctly before a refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'currency' => 'USD',
        'is_listed_in_directory' => false,
        'sends_shipping_instructions_on_sign' => true,
    ];

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Shops that opted into the public directory and have a slug.
     *
     * @param  Builder<BusinessSettings>  $query
     * @return Builder<BusinessSettings>
     */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('is_listed_in_directory', true)->whereNotNull('store_slug')->has('team');
    }

    public function billsHourly(): bool
    {
        return $this->hourly_rate !== null && (float) $this->hourly_rate > 0;
    }

    public function billsFlat(): bool
    {
        return $this->default_fixed_rate !== null && (float) $this->default_fixed_rate > 0;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hourly_rate' => 'decimal:2',
            'default_fixed_rate' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'currency' => Currency::class,
            'is_listed_in_directory' => 'boolean',
            'sends_shipping_instructions_on_sign' => 'boolean',
        ];
    }
}
