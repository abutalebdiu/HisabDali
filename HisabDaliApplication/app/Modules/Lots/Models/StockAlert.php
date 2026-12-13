<?php

namespace App\Modules\Lots\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NTF-21 (lot expiring or expired, M09.03) and NTF-22 (low stock, M09.04)
 * raised for one business; the unique dedupe key keeps a rerun from
 * raising one twice. Written only by App\Modules\Lots\Support\StockAlerts. Added by hand.
 */
class StockAlert extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['lot_expiring', 'lot_expired', 'low_stock'];

    public const UPDATED_AT = null;

    protected $table = 'stock_alerts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'notified' => 'boolean', 'created_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class)->withoutGlobalScope('business');
    }
}
