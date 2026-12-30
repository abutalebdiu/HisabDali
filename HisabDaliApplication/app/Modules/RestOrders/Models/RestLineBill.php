<?php

namespace App\Modules\RestOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M82.02 So many of a line stand on this bill. Written by App\Modules\RestOrders\Support\Orders only. Added by hand (batch 46). */
class RestLineBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_line_bills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }
}
