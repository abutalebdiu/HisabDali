<?php

namespace App\Modules\Pos\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M14.04 One staff member who may sell at one outlet. Written by hand (batch 9). */
class OutletStaff extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'pos_outlet_staff';

    protected $guarded = ['id'];

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class, 'pos_outlet_id')->withoutGlobalScope('business');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
