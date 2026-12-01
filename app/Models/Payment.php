<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property int|null $submission_id
 * @property string $amount
 * @property Carbon $paid_at
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Submission|null $submission
 */
#[Fillable(['team_id', 'submission_id', 'amount', 'paid_at', 'method', 'reference', 'note'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Payment $payment): void {
            $attributes = $payment->getAttributes();
            $submissionId = $attributes['submission_id'] ?? null;

            if (($attributes['team_id'] ?? null) !== null || $submissionId === null) {
                return;
            }

            if (! is_int($submissionId) && ! (is_string($submissionId) && ctype_digit($submissionId))) {
                return;
            }

            $submission = Submission::query()->find($submissionId);

            if ($submission === null) {
                return;
            }

            $payment->team_id = $submission->team_id;
        });
    }

    /**
     * One-off payments and manual submissions use the shop currency. Quoted submissions use the approved currency.
     *
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeInCurrency(Builder $query, Team $team, Currency $currency): Builder
    {
        $shopCurrency = $team->businessSettings->currency ?? Currency::Usd;
        $submissions = $team->submissions()->select('submissions.id')
            ->leftJoin('estimates', 'estimates.id', '=', 'submissions.estimate_id')
            ->where(fn ($match) => $match->where('estimates.currency', $currency)
                ->when($currency === $shopCurrency, fn ($defaults) => $defaults->orWhereNull('submissions.estimate_id')));

        return $query->where(fn ($match) => $match->whereIn('payments.submission_id', $submissions)
            ->when($currency === $shopCurrency, fn ($defaults) => $defaults->orWhereNull('payments.submission_id')));
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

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
            'amount' => 'decimal:2',
            'paid_at' => 'date',
            'method' => PaymentMethod::class,
        ];
    }
}
