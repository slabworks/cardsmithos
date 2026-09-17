<?php

namespace App\Models;

use App\Enums\CustomerCardStatus;
use Database\Factories\CardCustomerUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Customer-visible progress for a card. The card itself is not copied.
 *
 * @property int $id
 * @property int $card_id
 * @property CustomerCardStatus $status
 * @property string|null $steps_taken
 * @property string|null $discussion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Card $card
 */
#[Fillable(['card_id', 'status', 'steps_taken', 'discussion'])]
class CardCustomerUpdate extends Model
{
    /** @use HasFactory<CardCustomerUpdateFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return list<string>
     */
    public function steps(): array
    {
        if ($this->steps_taken === null || trim($this->steps_taken) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), preg_split('/\r\n|\r|\n/', $this->steps_taken) ?: []),
            fn (string $step): bool => $step !== '',
        ));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CustomerCardStatus::class,
        ];
    }
}
