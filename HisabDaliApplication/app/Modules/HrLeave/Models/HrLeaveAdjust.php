<?php

namespace App\Modules\HrLeave\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.03 Leave days given or taken by hand, with the reason (days left from before the software). Never changed or deleted. Written only by LeaveBalances. Added by hand (batch 19). */
class HrLeaveAdjust extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'hr_leave_adjusts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'halves' => 'integer', 'created_at' => 'datetime'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(HrLeaveKind::class, 'hr_leave_kind_id')->withoutGlobalScope('business');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
