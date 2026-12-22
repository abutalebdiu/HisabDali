<?php

namespace App\Modules\HrLeave\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.03 One day of an approved leave, in half days; not live once the leave is taken back. Written only by Leaves. Added by hand (batch 19). */
class HrLeaveDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'hr_leave_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'halves' => 'integer', 'paid' => 'boolean', 'live' => 'boolean'];
    }

    public function leave(): BelongsTo
    {
        return $this->belongsTo(HrLeave::class, 'hr_leave_id')->withoutGlobalScope('business');
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(HrLeaveKind::class, 'hr_leave_kind_id')->withoutGlobalScope('business');
    }
}
