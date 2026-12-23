<?php

namespace App\Modules\ConLabour\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M45.03 What the wage book of M07 cannot say of a row: trade, overtime, one of a gang. Written only by Support\Sheets and GangJobs. Added by hand (batch 28). */
class ConAttendanceDetail extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_attendance_details';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_gang' => 'boolean', 'overtime_hours' => 'decimal:2', 'overtime_rate_paisa' => 'integer'];
    }
}
