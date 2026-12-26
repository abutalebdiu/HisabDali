<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Models\User;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * M09.02 One stock movement. Append-only (FR-M09.02-01): the model refuses
 * update and delete, and on PostgreSQL a trigger does too. Written only by
 * App\Modules\Stock\Support\StockService.
 */
class StockMovement extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Movement types (BR-M09.02-01, -02). In-types add stock, out-types take it. */
    public const TYPES = [
        'opening', 'harvest_in', 'transfer_in', 'transfer_out', 'adjust_in', 'adjust_out', 'damage_out', 'reversal',
        'purchase_in', 'purchase_return_out', 'sale_out', 'sale_return_in', 'consume_out',
        'own_use_out', 'seed_keep_out', 'seed_keep_in', 'landlord_share_out', 'donation_out',
        'process_out', 'process_in', // batch 37: goods made out of other goods (paddy dried or milled, M61.01)
    ];

    public const UPDATED_AT = null;

    protected $table = 'stock_movements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:3',
            'qty' => 'decimal:3',
            'factor' => 'decimal:6',
            'unit_cost' => 'decimal:4',
            'total_cost_paisa' => 'integer',
            'balance_after' => 'decimal:3',
            'store_balance_after' => 'decimal:3',
            'shortage' => 'boolean',
            'occurred_on' => 'date',
            'device_time' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are final; add a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Stock movements are final; add a reversal instead.'));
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

    public function isIn(): bool
    {
        return (float) $this->qty_base > 0;
    }
}
