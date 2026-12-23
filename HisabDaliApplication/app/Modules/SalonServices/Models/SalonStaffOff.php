<?php

namespace App\Modules\SalonServices\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.01 Days on which somebody of a salon does not work. No reason is asked. Written only by Support\Staff. Added by hand (batch 26). */
class SalonStaffOff extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'salon_staff_offs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(SalonStaff::class, 'staff_id')->withoutGlobalScope('business');
    }
}
