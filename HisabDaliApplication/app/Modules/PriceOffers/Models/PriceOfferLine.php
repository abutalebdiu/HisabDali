<?php

namespace App\Modules\PriceOffers\Models;

use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M16.05 One product of a price offer with what lies on the table now; written only by PriceOffers. Added by hand (batch 17). */
class PriceOfferLine extends Model
{
    use HasUuids;

    protected $table = 'price_offer_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer', 'qty' => 'decimal:3', 'rate_paisa' => 'integer', 'shop_rate_paisa' => 'integer',
            'can_give' => 'boolean', 'agreed' => 'boolean', 'used_at' => 'datetime', 'back_at' => 'datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(PriceOffer::class, 'price_offer_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(OnlineListingVariant::class, 'online_listing_variant_id')->withoutGlobalScope('business');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    /** Thousandths of the unit. */
    public function milli(): int
    {
        return $this->qty === null ? 0 : Num::parse((string) $this->qty, Num::QTY);
    }

    public function amountPaisa(): ?int
    {
        return $this->rate_paisa === null || $this->qty === null ? null : Num::mulDiv($this->rate_paisa, $this->milli(), 1000);
    }

    /** "২০ কেজি". */
    public function qtyText(): string
    {
        return $this->qty === null ? '' : trim(Display::quantity($this->qty).' '.$this->unit_label);
    }

    /** "20" for a form field. */
    public function plainQty(): string
    {
        return $this->qty === null ? '' : rtrim(rtrim((string) $this->qty, '0'), '.');
    }
}
