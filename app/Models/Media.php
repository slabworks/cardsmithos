<?php

namespace App\Models;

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

    /**
     * Disk name media should use. The private Cloud bucket is named "s3".
     */
    public static function diskName(?string $disk = null): string
    {
        $disk ??= (string) config('media-library.disk_name');

        if ($disk === 'public' && config('media-library.disk_name') === 's3') {
            return 's3';
        }

        return $disk;
    }

    /**
     * @return Attribute<string, string>
     */
    protected function disk(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => self::diskName($value),
            set: fn (?string $value): ?string => $value,
        );
    }

    /**
     * @return Attribute<string, string>
     */
    protected function conversionsDisk(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $value === null ? null : self::diskName($value),
            set: fn (?string $value): ?string => $value,
        );
    }
}
