<?php

namespace App\Modules\VetVisits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\VoucherLine;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M78.02, M78.04 What a line of the sale was for: a fee, the way to a farm, other work or goods. The sums stand on the line of the voucher. Added by hand (batch 45). */
class VetBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Goods out of the stock; the others are kinds of fees (VetFee::KINDS). */
    public const GOODS = 'goods';

    protected $table = 'vet_bill_lines';

    protected $guarded = ['*'];

    public function voucherLine(): BelongsTo
    {
        return $this->belongsTo(VoucherLine::class);
    }
}
