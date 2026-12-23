<?php

namespace App\Modules\SalonServices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Membership;
use App\Modules\Hr\Models\Employee;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M42.01 Somebody who works on customers in a salon: a party with the role
 * "worker" (name and mobile are the party's), linked to the employee while
 * M79 is on. "name" is not a column. Written only by
 * App\Modules\SalonServices\Support\Staff. Added by hand (batch 26).
 *
 * @property-read string $name
 */
class SalonStaff extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_staff';

    protected $guarded = ['*'];

    protected $with = ['party'];

    protected $attributes = ['all_services' => true, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['all_services' => 'boolean', 'active' => 'boolean', 'hours' => 'array', 'sort' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class)->withoutGlobalScope('business');
    }

    /** What this person does; empty and without meaning while all_services is on. */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(SalonService::class, 'salon_staff_services', 'staff_id', 'service_id')->withoutGlobalScope('business');
    }

    public function offs(): HasMany
    {
        return $this->hasMany(SalonStaffOff::class, 'staff_id')->withoutGlobalScope('business')->orderBy('from_on');
    }

    public function getNameAttribute(): string
    {
        return (string) $this->party?->name;
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public function auditType(): string
    {
        return 'salon_staff';
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
