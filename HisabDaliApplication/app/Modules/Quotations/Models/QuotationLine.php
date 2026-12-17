<?php

namespace App\Modules\Quotations\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M12.07 One item line of a quotation or order. Added by hand.
 * Written only by App\Modules\Quotations\Support\Quotations.
 */
class QuotationLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'quotation_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty' => 'decimal:3',
            'invoiced_qty' => 'decimal:3',
            'rate_paisa' => 'integer',
            'amount_paisa' => 'integer',
            'discount_paisa' => 'integer',
            'bill_share_paisa' => 'integer',
            'vat_paisa' => 'integer',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id')->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /** Quantity in thousandths. */
    public function qtyMilli(): int
    {
        return Num::parse((string) $this->qty, Num::QTY);
    }

    public function invoicedMilli(): int
    {
        return Num::parse((string) ($this->invoiced_qty ?? '0'), Num::QTY);
    }

    public function leftMilli(): int
    {
        return max(0, $this->qtyMilli() - $this->invoicedMilli());
    }

    /** Own discount plus the share of the bill discount. */
    public function allDiscountPaisa(): int
    {
        return (int) $this->discount_paisa + (int) $this->bill_share_paisa;
    }

    /** Amount after every discount, before VAT. */
    public function netPaisa(): int
    {
        return (int) $this->amount_paisa - $this->allDiscountPaisa();
    }

    public function unitLabel(): string
    {
        $unit = $this->unit;

        if (! $unit) {
            return '';
        }

        return (string) (app()->getLocale() === 'en' ? ($unit->symbol_en ?: $unit->name_en) : ($unit->symbol_bn ?: $unit->name_bn));
    }
}
