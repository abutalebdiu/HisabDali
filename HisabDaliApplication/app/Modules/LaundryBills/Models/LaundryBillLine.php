<?php

namespace App\Modules\LaundryBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\VoucherLine;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M43.05 One line of a laundry's bill: a line of the order, the express charge, or fetching and bringing. Written only by Bills. Added by hand (batch 27). */
class LaundryBillLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WORK = 'work';

    public const EXPRESS = 'express';

    public const CARRY = 'carry';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'letoff_paisa' => 'integer', 'net_paisa' => 'integer', 'discount_paisa' => 'integer', 'vat_paisa' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(LaundryBill::class, 'laundry_bill_id')->withoutGlobalScope('business');
    }

    public function voucherLine(): BelongsTo
    {
        return $this->belongsTo(VoucherLine::class)->withoutGlobalScope('business');
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(LaundryLine::class, 'order_line_id')->withoutGlobalScope('business');
    }

    /** Name in the page language (or the one given). */
    public function label(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($locale !== 'en') {
            return (string) $this->name;
        }
        if ($this->kind !== self::WORK) {
            return (string) __('laundry_bills.lines.'.$this->kind, [], 'en');
        }

        return implode(', ', array_filter([$this->orderLine?->garment?->label('en'), $this->orderLine?->work?->label('en')])) ?: (string) $this->name;
    }

    /** "৩" or "২.৫ কেজি"; empty for the charges. */
    public function qtyLabel(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $text = $locale === 'en' ? str_replace((string) __('laundry_bills.kilo', [], 'bn'), (string) __('laundry_bills.kilo', [], 'en'), (string) $this->qty_text) : (string) $this->qty_text;

        return $locale === 'en' ? $text : Display::digits($text);
    }
}
