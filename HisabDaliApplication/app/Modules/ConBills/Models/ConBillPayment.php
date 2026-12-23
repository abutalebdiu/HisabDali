<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.05 What of the client's money goes to one bill; counts while the voucher of its entry stands. Added by hand (batch 28). */
class ConBillPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_bill_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer'];
    }

    public $timestamps = false;

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ConBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ConMoneyEntry::class, 'entry_id')->withoutGlobalScope('business');
    }
}
