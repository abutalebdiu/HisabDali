<?php

namespace App\Modules\SellerOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M15.08 One product of an online order, as it was when ordered. Added by hand (batch 12). */
class SellerOrderLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'seller_order_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'qty' => 'decimal:3',
            'factor' => 'decimal:6',
            'qty_base' => 'decimal:3',
            'rate_paisa' => 'integer',
            'amount_paisa' => 'integer',
            'ordered_qty' => 'decimal:3',
            'ordered_rate_paisa' => 'integer',
            'commission_bp' => 'integer',
            'before_paisa' => 'integer',
            'coupon_off_paisa' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(OnlineListing::class, 'online_listing_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    /** "চিনিগুঁড়া চাল (৫ কেজির বস্তা)". */
    public function title(): string
    {
        return $this->name.(filled($this->label) ? ' ('.$this->label.')' : '');
    }

    /** "৫ কেজি". */
    public function qtyText(?string $qty = null): string
    {
        $unit = app()->getLocale() === 'en' ? $this->unit?->name_en : null;

        return Display::quantity($qty ?? $this->qty).' '.($unit ?: $this->unit_label);
    }

    /** Another quantity or price than was ordered (M17.08). */
    public function isChanged(): bool
    {
        return (string) $this->qty !== (string) $this->ordered_qty || $this->rate_paisa !== $this->ordered_rate_paisa;
    }
}
