<?php

namespace App\Modules\Stock\Models;

use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item line of a stock entry (voucher_lines stand-in, see StockEntry). */
class StockEntryLine extends Model
{
    use HasUuids;

    protected $table = 'stock_entry_lines';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'factor' => 'decimal:6',
            'qty_base' => 'decimal:3',
            'rate' => 'decimal:4',
            'amount_paisa' => 'integer',
            'counted_qty_base' => 'decimal:3',
            'book_qty_base' => 'decimal:3',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'stock_entry_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    public function toStore(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'to_stock_location_id')->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
