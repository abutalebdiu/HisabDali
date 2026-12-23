<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M45.05 One piece of work in a running bill, on wish. Added by hand (batch 28). */
class ConBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'con_bill_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'quantity' => 'decimal:3', 'rate_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public $timestamps = false;

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ConBill::class, 'bill_id')->withoutGlobalScope('business');
    }
}
