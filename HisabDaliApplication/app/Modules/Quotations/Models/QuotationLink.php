<?php

namespace App\Modules\Quotations\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M12.07 A voucher made from an order: an invoice (sale) with the
 * quantities and discounts it took per line, or an advance (collection).
 * Added by hand.
 */
class QuotationLink extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const INVOICE = 'invoice';

    public const ADVANCE = 'advance';

    protected $table = 'quotation_links';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_paisa' => 'integer',
            'lines' => 'array',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function isPosted(): bool
    {
        return $this->voucher?->status === Voucher::POSTED;
    }
}
