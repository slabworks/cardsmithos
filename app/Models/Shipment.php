<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use App\Enums\ShipmentCarrier;
use App\Enums\ShipmentDirection;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $submission_id
 * @property ShipmentDirection $direction
 * @property string $amount
 * @property Carbon|null $shipped_at
 * @property ShipmentCarrier|null $carrier
 * @property string|null $reference
 * @property string|null $tracking_number
 * @property string|null $address_line
 * @property string|null $address_city
 * @property string|null $address_region
 * @property string|null $address_postal_code
 * @property string|null $address_country
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Submission $submission
 * @property int $team_id
 * @property int $team_number
 */
#[Fillable([
    'submission_id',
    'direction',
    'amount',
    'shipped_at',
    'carrier',
    'reference',
    'tracking_number',
    'address_line',
    'address_city',
    'address_region',
    'address_postal_code',
    'address_country',
])]
class Shipment extends Model
{
    use HasTeamNumber;

    protected function numberingTeamId(): int
    {
        return $this->submission->team_id;
    }

    /** @use HasFactory<ShipmentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => ShipmentDirection::class,
            'carrier' => ShipmentCarrier::class,
            'amount' => 'decimal:2',
            'shipped_at' => 'date',
        ];
    }
}
