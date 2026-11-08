<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use Database\Factories\EstimateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property int|null $service_waiver_id
 * @property int|null $inquiry_id
 * @property int|null $user_id
 * @property string $token
 * @property EstimateStatus $status
 * @property Currency $currency
 * @property int $tax_basis_points
 * @property string $customer_name
 * @property string $customer_email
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
    /** @use HasFactory<EstimateFactory> */
    use HasFactory;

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
        $subtotal = (int) $items->sum('fee_cents');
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
