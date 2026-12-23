<?php

namespace App\Modules\FreeInvoices\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.02 One line of an invoice; source_ids are the milestones, hours or renewals it bills. Written only by Support\Invoices. Added by hand (batch 29). */
class FreeInvoiceLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SOURCES = ['milestone', 'time', 'renewal'];

    public $timestamps = false;

    protected $table = 'free_invoice_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'qty' => 'decimal:2', 'price_minor' => 'integer', 'amount_minor' => 'integer', 'source_ids' => 'array'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FreeInvoice::class, 'invoice_id')->withoutGlobalScope('business');
    }

    /** "2.5", "1". */
    public function qtyText(): string
    {
        return str_contains((string) $this->qty, '.') ? rtrim(rtrim((string) $this->qty, '0'), '.') : (string) $this->qty;
    }
}
