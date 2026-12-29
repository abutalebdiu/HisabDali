<?php

namespace App\Modules\EduPay\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\EduStudents\Models\EduGroup;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M74.04 One class held, or how many students of a batch, on the slip of a teacher. Written only by Support\Slips. Added by hand (batch 44). */
class EduPayLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_pay_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['n' => 'integer', 'rate_paisa' => 'integer', 'sum_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(EduPaySlip::class, 'slip_id')->withoutGlobalScope('business');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EduGroup::class, 'group_id')->withoutGlobalScope('business');
    }
}
