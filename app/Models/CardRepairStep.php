<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $card_id
 * @property string $description
 * @property Carbon|null $completed_at
 * @property int $team_id
 * @property int $team_number
 */
#[Fillable(['card_id', 'description', 'completed_at'])]
class CardRepairStep extends Model
{
    use HasTeamNumber;

    protected function numberingTeamId(): int
    {
        return $this->card()->firstOrFail()->team_id;
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
