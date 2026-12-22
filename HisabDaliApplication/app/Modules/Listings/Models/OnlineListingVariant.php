<?php

namespace App\Modules\Listings\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M15.05, M15.11 One size, colour or weight of a listing: a stock product
 * sold in one unit, with its price, minimum order and wholesale steps.
 * Prices come from ListingPrices, stock from ListingStock. Added by hand
 * (batch 12).
 */
class OnlineListingVariant extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'online_listing_variants';

    protected $fillable = ['item_id', 'unit_id', 'label', 'price_paisa', 'min_order', 'order_step', 'max_order', 'sort'];

    protected $attributes = ['min_order' => 1, 'order_step' => 1, 'in_stock' => false, 'sort' => 0];

    protected function casts(): array
    {
        return [
            'price_paisa' => 'integer',
            'price_now_paisa' => 'integer',
            'price_before_paisa' => 'integer',
            'min_order' => 'decimal:3',
            'order_step' => 'decimal:3',
            'max_order' => 'decimal:3',
            'in_stock' => 'boolean',
            'sort' => 'integer',
        ];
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

    public function tiers(): HasMany
    {
        return $this->hasMany(OnlineListingTier::class)->orderBy('min_qty');
    }

    /** Its own words ("লাল, L"), else the product's name. */
    public function title(): string
    {
        return filled($this->label) ? (string) $this->label : (string) $this->item?->name;
    }

    public function unitLabel(): string
    {
        return (string) (app()->getLocale() === 'en' ? $this->unit?->name_en : $this->unit?->name_bn);
    }

    /** "৫ কেজি" from "5.000". */
    public function qtyText(string|float|int $qty): string
    {
        return Display::quantity($qty).' '.$this->unitLabel();
    }
}
