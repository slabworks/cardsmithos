<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use App\Enums\CardPhotoMarkType;
use Carbon\CarbonImmutable;
use Database\Factories\CardPhotoMarkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A labelled issue drawn on one card photo.
 *
 * Geometry is stored as fractions of the photo, from 0 to 1.
 * Circle: x, y, width, height. Arrow: x1, y1, x2, y2. Text: x, y.
 *
 * @property int $id
 * @property int $media_id
 * @property CardPhotoMarkType $type
 * @property string $label
 * @property array{x?: float, y?: float, width?: float, height?: float, x1?: float, y1?: float, x2?: float, y2?: float} $geometry
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Media $media
 * @property int $team_id
 * @property int $team_number
 */
#[Fillable(['media_id', 'type', 'label', 'geometry', 'completed_at'])]
class CardPhotoMark extends Model
{
    use HasTeamNumber;

    protected function numberingTeamId(): int
    {
        return $this->media->team_id;
    }

    /** @use HasFactory<CardPhotoMarkFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CardPhotoMarkType::class,
            'geometry' => 'array',
            'completed_at' => 'datetime',
        ];
    }
}
