<?php

namespace App\Models;

use App\Concerns\HasTeamNumber;
use App\Enums\CustomerPlatform;
use App\Enums\ReferralSource;
use Database\Factories\CustomerFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * @property int $team_number
 * @property int $id
 * @property int $team_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property CustomerPlatform|null $platform
 * @property string|null $handle
 * @property ReferralSource|null $referral_source
 * @property string|null $address_line
 * @property string|null $address_city
 * @property string|null $address_region
 * @property string|null $address_postal_code
 * @property string|null $address_country
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team $team
 * @property-read User|null $creator
 * @property-read Collection<int, Submission> $submissions
 * @property-read Collection<int, ServiceWaiver> $serviceWaivers
 * @property-read ServiceWaiver|null $currentWaiver
 */
#[Fillable([
    'team_id',
    'user_id',
    'name',
    'email',
    'phone',
    'platform',
    'handle',
    'referral_source',
    'address_line',
    'address_city',
    'address_region',
    'address_postal_code',
    'address_country',
    'notes',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use HasTeamNumber;

    /**
     * Phone and address stay readable in PHP, and are omitted from JSON serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'phone',
        'address_line',
        'address_city',
        'address_region',
        'address_postal_code',
        'address_country',
    ];

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeMatchingEmail(Builder $query, string $email): Builder
    {
        return $query->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))]);
    }

    /**
     * Encrypt contact columns that are still stored as plaintext.
     *
     * Reads and writes go through the query builder so the encrypted cast does not
     * decrypt legacy values or encrypt them a second time.
     */
    public static function encryptPlaintextContactDetails(): void
    {
        self::transformStoredContactDetails(encrypt: true);
    }

    /**
     * Restore plaintext contact columns. Used when rolling back the encryption migration.
     */
    public static function decryptStoredContactDetails(): void
    {
        self::transformStoredContactDetails(encrypt: false);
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
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class)->withShopCustomer();
    }

    /**
     * @return HasMany<ServiceWaiver, $this>
     */
    public function serviceWaivers(): HasMany
    {
        return $this->hasMany(ServiceWaiver::class)
            ->where('service_waivers.team_id', self::waiverCustomerTeam());
    }

    /**
     * Latest signed waiver on file for this customer.
     *
     * @return HasOne<ServiceWaiver, $this>
     */
    public function currentWaiver(): HasOne
    {
        return $this->hasOne(ServiceWaiver::class)->ofMany(
            ['signed_at' => 'max'],
            fn (Builder $query) => $query->whereNotNull('signed_at')
                ->where('service_waivers.team_id', self::waiverCustomerTeam()),
        );
    }

    /** @return Builder<Customer> */
    private static function waiverCustomerTeam(): Builder
    {
        return self::query()->select('customers.team_id')
            ->whereColumn('customers.id', 'service_waivers.customer_id');
    }

    public function hasSignedWaiver(): bool
    {
        if ($this->relationLoaded('currentWaiver')) {
            return $this->currentWaiver !== null;
        }

        if ($this->relationLoaded('serviceWaivers')) {
            return $this->serviceWaivers->contains(
                fn (ServiceWaiver $waiver) => $waiver->isSigned(),
            );
        }

        return $this->serviceWaivers()->whereNotNull('signed_at')->exists();
    }

    /**
     * Address fields, used as the default for shipments.
     *
     * @return array{address_line: string|null, address_city: string|null, address_region: string|null, address_postal_code: string|null, address_country: string|null}
     */
    public function addressAttributes(): array
    {
        return [
            'address_line' => $this->address_line,
            'address_city' => $this->address_city,
            'address_region' => $this->address_region,
            'address_postal_code' => $this->address_postal_code,
            'address_country' => $this->address_country,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => CustomerPlatform::class,
            'referral_source' => ReferralSource::class,
            'phone' => 'encrypted',
            'address_line' => 'encrypted',
            'address_city' => 'encrypted',
            'address_region' => 'encrypted',
            'address_postal_code' => 'encrypted',
            'address_country' => 'encrypted',
        ];
    }

    /**
     * @return list<string>
     */
    private static function contactAttributeNames(): array
    {
        return [
            'phone',
            'address_line',
            'address_city',
            'address_region',
            'address_postal_code',
            'address_country',
        ];
    }

    private static function transformStoredContactDetails(bool $encrypt): void
    {
        $table = (new self)->getTable();
        $columns = self::contactAttributeNames();

        DB::table($table)
            ->orderBy('id')
            ->chunkById(100, function ($customers) use ($columns, $encrypt, $table): void {
                foreach ($customers as $customer) {
                    $updates = [];

                    foreach ($columns as $column) {
                        $value = $customer->{$column};

                        if (! is_string($value)) {
                            continue;
                        }

                        $encrypted = self::storedValueIsEncrypted($value);

                        if ($encrypt && ! $encrypted) {
                            $updates[$column] = Crypt::encryptString($value);
                        }

                        if (! $encrypt && $encrypted) {
                            $updates[$column] = Crypt::decryptString($value);
                        }
                    }

                    if ($updates === []) {
                        continue;
                    }

                    DB::table($table)->where('id', $customer->id)->update($updates);
                }
            });
    }

    private static function storedValueIsEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
