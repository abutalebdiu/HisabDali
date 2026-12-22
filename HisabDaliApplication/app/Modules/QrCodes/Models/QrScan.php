<?php

namespace App\Modules\QrCodes\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M35.02 How often the page of a code was opened on one day (Asia/Dhaka): a number, nothing about who. Written by QrScans. Added by hand (batch 18). */
class QrScan extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'qr_scans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'scans' => 'integer'];
    }
}
