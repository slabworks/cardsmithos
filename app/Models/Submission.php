<?php

namespace App\Models;

use App\Concerns\BindsToActiveShop;
use App\Enums\Currency;
use App\Enums\SubmissionStatus;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property int|null $service_waiver_id
 * @property int|null $estimate_id
 * @property-read Estimate|null $estimate
 * @property int $customer_id
 * @property SubmissionStatus $status
 * @property string|null $notes
 * @property string|null $portal_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read User|null $creator
 * @property-read Customer $customer
 * @property-read Collection<int, Card> $cards
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, Shipment> $shipments
 */
#[Fillable(['team_id', 'user_id', 'customer_id', 'service_waiver_id', 'status', 'notes'])]
class Submission extends Model
{
    use BindsToActiveShop;

    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = [
        'portal_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (Submission $submission): void {
            if (filled($submission->portal_token)) {
                return;
            }

            $submission->portal_token = static::generatePortalToken();
        });

        static::updating(function (Submission $submission): void {
            if ($submission->isDirty('customer_id')) {
                $submission->portal_token = static::generatePortalToken();
                $submission->service_waiver_id = null;
            }
        });
    }

    public static function generatePortalToken(): string
    {
        do {
            $token = Str::password(40, symbols: false);
        } while (static::query()->where('portal_token', $token)->exists());

        return $token;
    }

    public function portalUrl(): string
    {
        return route('portal.show', $this);
    }

    /**
     * Invalidate the shared portal link by issuing a new token.
     */
    public function regeneratePortalToken(): void
    {
        $this->forceFill(['portal_token' => static::generatePortalToken()])->save();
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public function scopeWithShopCustomer(Builder $query): Builder
    {
        return $query->whereHas('customer', fn (Builder $customers) => $customers
            ->whereColumn('customers.team_id', 'submissions.team_id'));
    }

    /**
     * Check every row affected by the database's cascading delete, including links hidden from shop views.
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public function scopeWithForeignOwnership(Builder $query, Team $shop): Builder
    {
        return $query->where(fn (Builder $submissions) => $submissions->where('submissions.team_id', '!=', $shop->id)
            ->orWhereExists(Payment::query()->select('id')->whereColumn('payments.submission_id', 'submissions.id')
                ->where('payments.team_id', '!=', $shop->id)->toBase()));
    }

    /** @return BelongsTo<Estimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    /**
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withShopSubmission();
    }

    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function sourceEstimate(): ?Estimate
    {
        $estimate = $this->estimate;

        return $estimate?->team_id === $this->team_id ? $estimate : null;
    }

    public function billingCurrency(?BusinessSettings $settings): Currency
    {
        return $this->sourceEstimate()->currency ?? $settings->currency ?? Currency::Usd;
    }

    public function cardRateSettings(?BusinessSettings $settings): ?BusinessSettings
    {
        return $settings?->currency === $this->billingCurrency($settings) ? $settings : null;
    }

    public function billingTaxRate(?BusinessSettings $settings): float
    {
        $estimate = $this->sourceEstimate();

        return $estimate === null ? (float) ($settings->tax_rate ?? 0) : $estimate->tax_basis_points / 100;
    }

    /**
     * Work may only start once the customer has a signed waiver on file.
     */
    public function hasSignedWaiver(): bool
    {
        return $this->customer->hasSignedWaiver();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
        ];
    }
}
