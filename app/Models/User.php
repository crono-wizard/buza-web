<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** Lowercase letters, digits, dot, dash and underscore (USR-01). */
    public const USERNAME_PATTERN = '/^[a-z0-9._-]{3,50}$/';

    /**
     * MIG-05 (P-45): usernames of the inactive users created for the legacy
     * vendors (legacy.zaid). Nobody else can take one.
     */
    public const LEGACY_USERNAME_PREFIX = 'legacy.';

    public static function isLegacyUsername(string $username): bool
    {
        return str_starts_with(mb_strtolower(trim($username)), self::LEGACY_USERNAME_PREFIX);
    }

    /**
     * The attributes that are mass assignable.
     *
     * role, is_active, must_change_password and can_record_cash_movements are
     * deliberately excluded:
     * they are security-relevant and are set explicitly by Actions.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'can_record_cash_movements' => 'boolean',
        ];
    }

    /**
     * @return HasMany<TrustedDevice, $this>
     */
    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    /**
     * Branches assigned to a staff user (USR-02). Admins have none.
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    /**
     * Branches the user can work in: any active one for admins, the assigned
     * active ones for staff (AUT-04, SUC-02).
     *
     * @return Builder<Branch>
     */
    public function availableBranches(): Builder
    {
        $query = $this->isAdmin() ? Branch::query() : Branch::whereHas('users', fn ($q) => $q->whereKey($this->id));

        return $query->active()->ordered();
    }

    public function canUseBranch(Branch $branch): bool
    {
        return $this->availableBranches()->whereKey($branch->id)->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
