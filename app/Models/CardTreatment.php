<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use App\Enums\TreatmentStage;
use Database\Factories\CardTreatmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $card_id
 * @property int|null $user_id
 * @property TreatmentStage $stage
 * @property string|null $notes
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $remind_at
 * @property Carbon|null $reminder_sent_at
 * @property-read Card $card
 * @property-read User|null $creator
 * @property int $team_id
 * @property int $team_number
 */
#[Fillable(['stage', 'notes', 'user_id', 'started_at', 'ended_at', 'remind_at', 'reminder_sent_at'])]
class CardTreatment extends Model
{
    use HasTeamNumber;

    protected function numberingTeamId(): int
    {
        return $this->card->team_id;
    }

    /** @use HasFactory<CardTreatmentFactory> */
    use HasFactory;

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'stage' => TreatmentStage::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'remind_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }
}
