<?php

namespace App\Modules\Items\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M04.02 Product (item) of one business, with the light stock fields of
 * M09.01. Kinds: goods (bought to sell), input (used in the business's own
 * work, such as fertiliser on the farm) and service (no stock).
 *
 * BN-11: until stock movements exist, stock on hand is the opening stock
 * kept on this row. Quantities and prices are in the base unit.
 */
class Item extends Model
{
    use \App\Modules\Sync\Support\HasSyncVersion;

    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    public const TYPES = ['goods', 'input', 'service'];

    protected $fillable = [
        'item_type', 'name', 'name_en', 'category_id', 'code', 'base_unit_id', 'pack_unit_id', 'pack_factor',
        'buy_price', 'sell_price', 'track_stock', 'low_stock_qty', 'registration_no', 'details',
    ];

    protected $attributes = [
        'item_type' => 'goods',
        'track_stock' => true,
        'is_restricted' => false,
        'opening_qty' => 0,
        'status' => self::ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'pack_factor' => 'decimal:6',
            'buy_price' => 'decimal:2',
            'sell_price' => 'decimal:2',
            'sell_unit_paisa' => 'integer', // batch 51: the price as typed for a big unit (PriceNow::typedSell)
            'track_stock' => 'boolean',
            'low_stock_qty' => 'decimal:3',
            'is_restricted' => 'boolean',
            'details' => 'array',
            'opening_qty' => 'decimal:3',
            'opening_rate' => 'decimal:4',
            'opening_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function packUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'pack_unit_id');
    }

    public function isArchived(): bool
    {
        return $this->status === self::ARCHIVED;
    }

    /**
     * Added by hand (batch 3, Stock): the item's running quantity and value
     * (M09.02 / M13.07 item_costs). Null until the item's first stock
     * movement; until then the BN-11 opening columns are read.
     */
    public function stockCost(): HasOne
    {
        return $this->hasOne(\App\Modules\Stock\Models\ItemCost::class, 'item_id')->withoutGlobalScope('business');
    }

    /** SQL for the quantity on hand of the "items" row, for filters and sorting (batch 3, Stock). */
    public static function onHandSql(): string
    {
        return '(COALESCE((SELECT ic.qty_on_hand FROM item_costs ic WHERE ic.item_id = items.id), items.opening_qty))';
    }

    /** Quantity on hand in the base unit: item_costs once stock moves (M09.02), else the BN-11 opening stock. */
    public function stockQty(): float
    {
        if (! $this->track_stock) {
            return 0.0;
        }

        $cost = $this->stockCost;

        return $cost ? (float) $cost->qty_on_hand : (float) $this->opening_qty;
    }

    /** Value of the stock at moving average cost (M13.07), else the BN-11 opening price. */
    public function stockValue(): float
    {
        $cost = $this->track_stock ? $this->stockCost : null;

        if ($cost) {
            return round(((int) $cost->value_paisa) / 100, 2);
        }

        return round($this->stockQty() * (float) ($this->opening_rate ?? $this->buy_price ?? 0), 2);
    }

    /** Stock state for the list: none, out, low or ok. */
    public function stockState(): string
    {
        if (! $this->track_stock) {
            return 'none';
        }
        $qty = $this->stockQty();
        if ($qty <= 0) {
            return 'out';
        }

        return $this->low_stock_qty !== null && $qty <= (float) $this->low_stock_qty ? 'low' : 'ok';
    }

    /** Profit per base unit at the listed prices, or null when a price is missing. */
    public function marginPerUnit(): ?float
    {
        if ($this->buy_price === null || $this->sell_price === null) {
            return null;
        }

        return round((float) $this->sell_price - (float) $this->buy_price, 2);
    }

    public function unitSymbol(): string
    {
        $unit = $this->baseUnit;

        return $unit ? (app()->getLocale() === 'en' ? $unit->symbol_en : $unit->symbol_bn) : '';
    }

    public function packSymbol(): ?string
    {
        $unit = $this->packUnit;

        return $unit ? (app()->getLocale() === 'en' ? $unit->name_en : $unit->name_bn) : null;
    }

    /**
     * A quantity as people say it: "১,০০০ কেজি (২০ বস্তা)". The pack count
     * is added when the item has a pack unit (FR-M04.03-05 shows both).
     */
    public function quantityText(float $qty): string
    {
        $text = Display::quantity($qty).' '.$this->unitSymbol();
        if ($this->pack_factor && (float) $this->pack_factor > 0 && $qty > 0) {
            $text .= ' ('.Display::quantity(round($qty / (float) $this->pack_factor, 3)).' '.$this->packSymbol().')';
        }

        return $text;
    }

    public function brand(): ?string
    {
        return $this->details['brand'] ?? null;
    }

    public function packSize(): ?string
    {
        return $this->details['pack_size'] ?? null;
    }

    /** Name with spaces collapsed and in lower case, for the same-name check (BR-M04.02-04). */
    public static function normalizeName(?string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $name)));
    }

    /** Search by name, English name or code; Bangla digits in a code match too. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $digits = strtr($term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return $query->where(function (Builder $q) use ($like, $digits) {
            $q->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(name_en) LIKE ?', [$like])
                ->orWhereRaw('LOWER(code) LIKE ?', ['%'.addcslashes(mb_strtolower($digits), '%_\\').'%']);
        });
    }
}
