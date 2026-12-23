<?php

namespace App\Modules\FreeInvoices\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FreeProjects\Models\FreeProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.02 What one step of money does to one invoice (paid on it) or to one advance (lot_id = the receipt that brought it), plus or minus. Written only by Support\Receipts. Added by hand (batch 29). */
class FreeReceiptRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $attributes = ['value_paisa' => 0];

    protected $table = 'free_receipt_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['minor' => 'integer', 'paisa' => 'integer', 'value_paisa' => 'integer'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(FreeReceipt::class, 'receipt_id')->withoutGlobalScope('business');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FreeInvoice::class, 'invoice_id')->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(FreeReceipt::class, 'lot_id')->withoutGlobalScope('business');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(FreeProject::class, 'project_id')->withoutGlobalScope('business');
    }

    /** Only rows whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('free_receipts as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->whereColumn('r.id', 'free_receipt_rows.receipt_id')->where('v.status', 'posted'));
    }
}
