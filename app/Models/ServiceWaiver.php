<?php

namespace App\Models;

use App\Concerns\BindsToActiveShop;
use App\Concerns\HasTeamNumber;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Database\Factories\ServiceWaiverFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * @property int $team_number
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
 * @property list<array{catalog_card_id?: ?int, name: string, tcg: string, collector_number?: ?string, set_name?: ?string, notes?: ?string}>|null $card_roster
 * @property string|null $package_code
 * @property Carbon|null $shipping_instructions_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read Customer|null $customer
 * @property-read Collection<int, Estimate> $estimates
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
    'card_roster',
    'package_code',
    'shipping_instructions_sent_at',
])]
class ServiceWaiver extends Model
{
    use BindsToActiveShop;

    /** @use HasFactory<ServiceWaiverFactory> */
    use HasFactory;

    use HasTeamNumber;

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

    /** @return HasMany<Inquiry, $this> */
    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class);
    }

    public function pendingInquiryEmail(): ?string
    {
        return $this->inquiries()->where('team_id', $this->team_id)->whereNull('confirmed_at')->first(['email'])?->email;
    }

    /** @return HasMany<Estimate, $this> */
    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    public static function standardAgreementText(): string
    {
        return config()->string('cardsmithos.waiver.agreement_text');
    }

    public function agreementText(): string
    {
        return $this->agreement_text ?? self::standardAgreementText();
    }

    /**
     * Create the package slip code once, then keep it so reprints match the same waiver.
     */
    public function ensurePackageCode(): string
    {
        if (filled($this->package_code)) {
            return $this->package_code;
        }

        do {
            $code = self::generatePackageCode();
        } while (self::query()->where('package_code', $code)->exists());

        $this->forceFill(['package_code' => $code])->save();

        return $code;
    }

    /**
     * PNG of the QR code that opens this waiver. Embedded in the shipping instructions email.
     */
    public function packageQrPng(): string
    {
        return (new Writer(new GDLibRenderer(360)))->writeString(
            route('packages.show', $this->packageCodeLabel()),
        );
    }

    public function packageCodeLabel(): ?string
    {
        if (blank($this->package_code)) {
            return null;
        }

        return substr($this->package_code, 0, 4).'-'.substr($this->package_code, 4);
    }

    public static function normalizePackageCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function generatePackageCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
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
            'card_roster' => 'array',
            'expires_at' => 'datetime',
            'signed_at' => 'datetime',
            'shipping_instructions_sent_at' => 'datetime',
        ];
    }
}
