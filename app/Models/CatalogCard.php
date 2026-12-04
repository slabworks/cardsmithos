<?php

namespace App\Models;

use App\Enums\Tcg;
use Database\Factories\CatalogCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $catalog_set_id
 * @property Tcg $game
 * @property string $external_id
 * @property string $name
 * @property string|null $number
 * @property string|null $printed_number
 * @property string|null $rarity
 * @property string $language_code
 * @property string|null $image_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CatalogSet $catalogSet
 */
#[Fillable([
    'catalog_set_id',
    'game',
    'external_id',
    'name',
    'number',
    'printed_number',
    'rarity',
    'language_code',
    'image_path',
])]
class CatalogCard extends Model
{
    /** @use HasFactory<CatalogCardFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<CatalogSet, $this>
     */
    public function catalogSet(): BelongsTo
    {
        return $this->belongsTo(CatalogSet::class);
    }

    /**
     * The number printed on the card, falling back to the set index.
     */
    public function collectorNumber(): ?string
    {
        return $this->printed_number ?? $this->number;
    }

    /**
     * Short-lived URL for the stored front image, when the disk can sign one.
     */
    public function imageUrl(): ?string
    {
        if (! config('services.scrydex.images')) {
            return null;
        }

        if ($this->image_path === null) {
            $preview = 'set-artwork/cards/'.$this->external_id.'.webp';

            return preg_match('/^demo-[a-z0-9-]+$/D', $this->external_id) && is_file(public_path($preview)) ? asset($preview) : null;
        }

        $disk = Storage::disk('s3');

        if ($disk->providesTemporaryUrls()) {
            return $disk->temporaryUrl(
                $this->image_path,
                Media::temporaryUrlExpiresAt(),
            );
        }

        return $disk->url($this->image_path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game' => Tcg::class,
        ];
    }
}
