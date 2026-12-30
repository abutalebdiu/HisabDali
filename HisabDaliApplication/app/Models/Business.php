<?php

namespace App\Models;

use App\Support\Business\BusinessBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M02.01 A business. Its staff, roles and data belong to it alone (M02.04).
 * Made by App\Support\Business\BusinessSetup with the owner, the template
 * roles and the modules of its type.
 */
class Business extends Model
{
    use HasUuids;

    /** Batch 51: lockForUpdate() on a business is the lock of its books. */
    protected static string $builder = BusinessBuilder::class;

    protected $fillable = ['owner_id', 'name', 'type', 'district', 'upazila', 'address', 'lat', 'lng', 'settings', 'status', 'trial_ends_on'];

    /** M02.01 settings and their defaults (FR-M02.01-04: unknown keys are never saved). */
    // Starting values of the settings: config('hisabdali.business.settings').

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
            'trial_ends_on' => 'date:Y-m-d',
            'settings' => 'array',
            'suspended_at' => 'datetime',
        ];
    }

    /** One setting, with its default when it was never saved. */
    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? config('hisabdali.business.settings.'.$key) ?? null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** M80.13 (batch 22): there while the owner has the verified mark; loaded with lists of ads, so that a card asks nothing. */
    public function ownerMark(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Modules\IdentityChecks\Models\IdentityCheck::class, 'user_id', 'owner_id')->where('state', 'verified')->select(['id', 'user_id']);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutGlobalScope('business');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class)->withoutGlobalScope('business');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(BusinessModule::class);
    }

    /** Module codes switched on, for example ['M09', 'M11', 'M12', 'M14']. */
    public function enabledModules(): array
    {
        return $this->modules()->where('enabled', true)->pluck('module')->all();
    }

    /** Whole days left in the free trial, or null when there is no trial. */
    public function trialDaysLeft(): ?int
    {
        if (! $this->trial_ends_on) {
            return null;
        }

        return max(0, (int) now('Asia/Dhaka')->startOfDay()->diffInDays($this->trial_ends_on, false));
    }
}
