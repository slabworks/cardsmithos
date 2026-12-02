<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use Database\Factories\TodoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $team_number
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property string $body
 * @property Carbon|null $due_on
 * @property Carbon|null $remind_on
 * @property int|null $remind_days_before
 * @property Carbon|null $reminder_sent_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read User|null $creator
 */
#[Fillable(['team_id', 'user_id', 'body', 'due_on', 'remind_on', 'remind_days_before', 'reminder_sent_at', 'completed_at'])]
class Todo extends Model
{
    /** @use HasFactory<TodoFactory> */
    use HasFactory;

    use HasTeamNumber;

    public static function enabled(): bool
    {
        return (bool) config('cardsmithos.todos.enabled');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Send to the author while they belong to the shop, then fall back to its owner.
     */
    public function reminderRecipient(): ?User
    {
        $team = $this->team()->first();
        if ($team === null) {
            return null;
        }

        $author = $this->user_id === null ? null : $team->members()->find($this->user_id);

        return $author ?? $team->owner();
    }

    /**
     * Store the due date and when to email about it.
     *
     * Days-before reminders are counted back from the due date. Changing the
     * send day clears a reminder that already went out, so the new day can send.
     */
    public function applySchedule(?string $dueOn, string $mode, ?string $remindOn, ?int $daysBefore): void
    {
        $dueOn = $this->dateString($dueOn);
        $nextRemindOn = match ($mode) {
            'days_before' => $dueOn !== null && $daysBefore !== null
                ? Carbon::parse($dueOn)->subDays($daysBefore)->toDateString()
                : null,
            'on_date' => $this->dateString($remindOn),
            default => null,
        };

        if ($nextRemindOn !== $this->remind_on?->toDateString()) {
            $this->reminder_sent_at = null;
        }

        $this->due_on = $dueOn === null ? null : Carbon::parse($dueOn);
        $this->remind_on = $nextRemindOn === null ? null : Carbon::parse($nextRemindOn);
        $this->remind_days_before = $mode === 'days_before' ? $daysBefore : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'remind_on' => 'date',
            'remind_days_before' => 'integer',
            'reminder_sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    private function dateString(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toDateString();
    }
}
