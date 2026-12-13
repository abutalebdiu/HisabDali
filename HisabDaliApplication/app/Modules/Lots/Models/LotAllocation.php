<?php

namespace App\Modules\Lots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Models\StockMovement;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * M09.03 The part of one stock movement that went into or out of one lot.
 * Insert-only like the movements themselves; written only by
 * App\Modules\Lots\Support\LotTracker inside StockService. Added by hand.
 */
class LotAllocation extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'lot_allocations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:3',
            'repicked' => 'boolean',
            'expired' => 'boolean',
            'shortage' => 'boolean',
            'occurred_on' => 'date',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lot allocations are final.'));
        static::deleting(fn () => throw new LogicException('Lot allocations are final.'));
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class)->withoutGlobalScope('business');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id')->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }
}
