<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A person with an account. Signs in with mobile number and password
 * (SRS M01.02). Works in businesses through memberships (owner or staff,
 * M02.03) and may also be a HisabDali admin (platform_admins, M24.01).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    protected $fillable = [
        'name', 'mobile', 'email', 'password', 'district', 'upazila', 'locale', 'ui_theme', 'ui_color',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'status' => 'active',
        'locale' => 'bn',
        'ui_theme' => 'light',
        'ui_color' => 'emerald',
    ];

    protected function casts(): array
    {
        return [
            'mobile_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'locked_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            // M26.04 (batch 49): when the person said whether they are 18; empty = never asked.
            'age_asked_at' => 'datetime',
        ];
    }

    /**
     * An account an owner made for a staff member (temporary password, BN-08)
     * that its person has not opened yet. A sign-up on the same number may
     * take it over, but only once that number is verified by OTP.
     */
    public function isClaimable(): bool
    {
        return $this->added_by !== null && $this->must_change_password && $this->mobile_verified_at === null;
    }

    /** Every membership, including invitations not yet accepted and removed ones. */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutGlobalScope('business');
    }

    /** Memberships that open a business today. */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()
            ->where('status', Membership::ACTIVE)
            ->whereHas('business', fn ($q) => $q->where('status', '!=', 'closed'));
    }

    public function platformAdmin(): HasOne
    {
        return $this->hasOne(PlatformAdmin::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** True when this person may open the admin panel (M24.01, FR-M24.01-01). */
    public function isPlatformAdmin(): bool
    {
        $admin = $this->platformAdmin;

        return $this->isActive() && $admin !== null && $admin->status === PlatformAdmin::ACTIVE && $admin->roles !== [];
    }

    /** "01711000001" for the screen: the stored "+8801711000001" without the country code. */
    public function localMobile(): string
    {
        return str_starts_with((string) $this->mobile, '+88') ? substr($this->mobile, 3) : (string) $this->mobile;
    }
}
