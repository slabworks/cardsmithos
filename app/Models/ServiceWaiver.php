<?php

namespace App\Models;

use Database\Factories\ServiceWaiverFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $team_id
 * @property int|null $customer_id
 * @property Carbon $expires_at
 * @property Carbon|null $signed_at
 * @property string|null $signer_name
 * @property string|null $signer_email
 * @property string|null $signer_ip
 * @property string|null $signer_user_agent
 * @property string|null $agreement_text
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Customer|null $customer
 */
#[Fillable([
    'team_id',
    'customer_id',
    'expires_at',
    'signed_at',
    'signer_name',
    'signer_email',
    'signer_ip',
    'signer_user_agent',
    'agreement_text',
])]
class ServiceWaiver extends Model
{
    /** @use HasFactory<ServiceWaiverFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    public function isExpired(): bool
    {
        return ! $this->isSigned() && $this->expires_at->isPast();
    }

    public function status(): string
    {
        return match (true) {
            $this->isSigned() => 'signed',
            $this->isExpired() => 'expired',
            default => 'unsigned',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status()) {
            'signed' => 'Signed',
            'expired' => 'Expired',
            default => 'Unsigned',
        };
    }

    public function statusColor(): string
    {
        return match ($this->status()) {
            'signed' => 'emerald',
            'expired' => 'red',
            default => 'amber',
        };
    }

    /**
     * Public, signed URL the customer uses to sign. Null once signed or expired.
     */
    public function signingUrl(): ?string
    {
        if ($this->isSigned() || $this->isExpired()) {
            return null;
        }

        return $this->signedUrlFor('waiver.show');
    }

    /**
     * Signed with a relative signature so it survives proxies and scheme changes,
     * then made absolute for sharing.
     */
    public function signedUrlFor(string $route): string
    {
        return url(URL::temporarySignedRoute($route, $this->expires_at, ['serviceWaiver' => $this], absolute: false));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }
}
