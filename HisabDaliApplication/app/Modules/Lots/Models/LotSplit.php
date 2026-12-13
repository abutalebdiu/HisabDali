<?php

namespace App\Modules\Lots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M08.02 Lot split (FR-M08.02-10): part of a harvest lot's balance in one
 * store moved into a new lot. Stand-in for the stock_adjustment voucher of
 * kind lot_split. Written only by App\Modules\Lots\Support\LotSplits. Added by hand.
 */
class LotSplit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const POSTED = 'posted';

    public const REVERSED = 'reversed';

    protected $table = 'lot_splits';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'factor' => 'decimal:6',
            'qty_base' => 'decimal:3',
            'split_on' => 'date:Y-m-d',
            'reversed_on' => 'date:Y-m-d',
            'reversed_at' => 'datetime',
        ];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class)->withoutGlobalScope('business');
    }

    public function toLot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'to_lot_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isReversed(): bool
    {
        return $this->status === self::REVERSED;
    }
}
