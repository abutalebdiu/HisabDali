<?php

namespace App\Modules\EduFees\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M73.02 What a receipt paid of one thing asked. Written by Support\Receipts only. Added by hand (batch 43). */
class EduReceiptLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_receipt_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer'];
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(EduCharge::class, 'charge_id')->withoutGlobalScope('business');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(EduReceipt::class, 'receipt_id')->withoutGlobalScope('business');
    }
}
