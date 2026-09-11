<?php

namespace App\Models;

use App\Enums\CustomerPlatform;
use App\Enums\ReferralSource;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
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
        return $this->hasMany(Submission::class);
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
        ];
    }
}
