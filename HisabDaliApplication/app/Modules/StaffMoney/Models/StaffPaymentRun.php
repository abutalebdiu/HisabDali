<?php

namespace App\Modules\StaffMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M79.09 The part of a payment that was for one salary sheet of payroll. Written only by StaffPayments. Added by hand (batch 19). */
class StaffPaymentRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'staff_payment_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'created_at' => 'datetime'];
    }
}
