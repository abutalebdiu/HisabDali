<?php

namespace App\Modules\ModuleRegistry\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M24.10 One business chosen by an admin to try a module that is in pilot,
 * whatever its district. Written only by Support\Rollouts. The row stays when
 * the module goes on to everybody, for a later step back (FR-M24.10-14).
 * Added by hand (batch 49).
 */
class ModulePilotBusiness extends Model
{
    use HasUuids;

    protected $table = 'module_pilot_businesses';

    protected $guarded = ['*'];

    public function module(): BelongsTo
    {
        return $this->belongsTo(PlatformModule::class, 'module_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
