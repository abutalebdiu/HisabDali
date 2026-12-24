<?php

namespace App\Modules\MosquePay\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M48.03 The pay of a month from a day on. Written only by Support\Staff. Added by hand (batch 30). */
class MosqueStaffRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mosque_staff_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'monthly_paisa' => 'integer'];
    }
}
