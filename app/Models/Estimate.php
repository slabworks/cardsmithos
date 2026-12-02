<?php

namespace App\Models;

use App\Concerns\BindsToActiveShop;
use App\Concerns\HasTeamNumber;
use App\Enums\Currency;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use Database\Factories\EstimateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $team_number
 * @property int $id
 * @property int $team_id
 * @property int|null $service_waiver_id
 * @property int|null $inquiry_id
 * @property int|null $user_id
 * @property string $token
 * @property EstimateStatus $status
 * @property Currency $currency
 * @property int $tax_basis_points
 * @property string $customer_name
 * @property string|null $customer_email
 * @property string $terms
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $responded_at
 * @property string|null $signer_name
 * @property string|null $signer_ip
 * @property string|null $signer_user_agent
 * @property string|null $customer_note
 * @property int|null $approved_subtotal_cents
 * @property int|null $approved_tax_cents
 * @property int|null $approved_total_cents
 * @property-read Team $team
 * @property-read ServiceWaiver|null $waiver
 * @property-read Submission|null $submission
 * @property-read Inquiry|null $inquiry
 * @property-read User|null $creator
 * @property-read Collection<int, EstimateItem> $items
 * @property-read int $items_count
 */
#[Fillable([
    'service_waiver_id',
    'inquiry_id',
    'user_id',
    'status',
    'currency',
    'tax_basis_points',
    'customer_name',
    'customer_email',
    'terms',
    'published_at',
    'expires_at',
    'responded_at',
    'signer_name',
    'signer_ip',
    'signer_user_agent',
    'customer_note',
    'approved_subtotal_cents',
    'approved_tax_cents',
    'approved_total_cents',
])]
class Estimate extends Model
{
    use BindsToActiveShop;

    /** @use HasFactory<EstimateFactory> */
    use HasFactory;

    use HasTeamNumber;

    public const string TERMS = 'I confirm the cards and prices I approved. A price change requires my approval. No payment is taken when I approve. Return shipping is quoted separately. Repair outcomes and grading results are not guaranteed.';

    protected static function booted(): void
    {
        static::creating(function (Estimate $estimate): void {
            if (filled($estimate->token)) {
                return;
            }

            $estimate->token = static::generateToken();
        });
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::password(40, symbols: false);
        } while (static::query()->where('token', $token)->exists());

        return $token;
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<ServiceWaiver, $this> */
    public function waiver(): BelongsTo
    {
        return $this->belongsTo(ServiceWaiver::class, 'service_waiver_id');
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasOne<Submission, $this> */
    public function submission(): HasOne
    {
        return $this->hasOne(Submission::class);
    }

    public function needsIntakeWaiver(): bool
    {
        return filled($this->customer_email) && $this->service_waiver_id === null && $this->status === EstimateStatus::Responded
            && ($this->inquiry_id === null || ! Inquiry::enabled());
    }

    public function intakeWaiverForEmail(): ?ServiceWaiver
    {
        $email = $this->customer_email;
        if ($this->status !== EstimateStatus::Responded || $this->service_waiver_id === null
            || $email === null || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! $this->items()->where('decision', EstimateDecision::Approved)->exists() || $this->submission()->exists()) {
            return null;
        }

        return $this->waiver()->where('team_id', $this->team_id)
            ->whereNull('signed_at')->where('expires_at', '>', now())
            ->whereIn('customer_id', Customer::query()->select('id')->where('team_id', $this->team_id)->matchingEmail($email))
            ->first();
    }

    /** @return Builder<ServiceWaiver> */
    public function matchingIntakeWaivers(): Builder
    {
        return ServiceWaiver::query()->where('team_id', $this->team_id)
            ->whereNotNull('signed_at')->whereRelation('customer', 'team_id', $this->team_id)
            ->whereRaw('LOWER(TRIM(signer_email)) = ?', [mb_strtolower(trim((string) $this->customer_email))]);
    }

    /** @return HasMany<EstimateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('position')->orderBy('id');
    }

    public function isExpired(): bool
    {
        return $this->status === EstimateStatus::Sent && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function customerUrl(): string
    {
        return route('estimate.show', $this);
    }

    /** @return array{subtotal: int, tax: int, total: int} */
    public function totals(bool $approvedOnly = false): array
    {
        $items = $approvedOnly ? $this->items->where('decision', EstimateDecision::Approved) : $this->items;
        $subtotal = $items->sum(fn (EstimateItem $item): int => $item->fee_cents);
        $tax = intdiv($subtotal * $this->tax_basis_points + 5000, 10000);

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    public static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => EstimateStatus::class,
            'currency' => Currency::class,
            'tax_basis_points' => 'integer',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'approved_subtotal_cents' => 'integer',
            'approved_tax_cents' => 'integer',
            'approved_total_cents' => 'integer',
        ];
    }
}
