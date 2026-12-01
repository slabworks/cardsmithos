<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

/**
 * Card photos live on the private Cloud bucket named "s3".
 * Rows saved while that bucket's disk was named "public" still resolve to "s3".
 */
class Media extends SpatieMedia
{
    /**
     * Issue marks drawn on this photo.
     *
     * @return HasMany<CardPhotoMark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(CardPhotoMark::class, 'media_id')->orderBy('id');
    }

    public function inquiryCardIndex(): ?int
    {
        $index = $this->getCustomProperty('card_index');

        return is_numeric($index) ? (int) $index : null;
    }

    /**
     * Disk name media should use. The private Cloud bucket is named "s3".
     */
    public static function diskName(?string $disk = null): string
    {
        $disk ??= config()->string('media-library.disk_name');

        if ($disk === 'public' && config('media-library.disk_name') === 's3') {
            return 's3';
        }

        return $disk;
    }

    public static function temporaryUrlExpiresAt(): DateTimeInterface
    {
        $minutes = config('media-library.temporary_url_default_lifetime');

        return now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 60);
    }

    /**
     * @return Attribute<string, string|null>
     */
    protected function disk(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): string => self::diskName(is_string($value) ? $value : null),
            set: fn (?string $value): ?string => $value,
        );
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function conversionsDisk(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): ?string => is_string($value) ? self::diskName($value) : null,
            set: fn (?string $value): ?string => $value,
        );
    }
}
