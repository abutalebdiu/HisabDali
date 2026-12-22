<?php

namespace App\Modules\OnlineStock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M09.05 One order line that is out for delivery. Written only by
 * Support\OnTheWay; the source of its transfer movements. Written by hand
 * (batch 11).
 */
class StockOnWay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ON_WAY = 'on_way';

    public const DELIVERED = 'delivered';

    public const RETURNED = 'returned';

    public const STATUSES = [self::ON_WAY, self::DELIVERED, self::RETURNED];

    protected $table = 'stock_on_way';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::ON_WAY,
        'delivered_qty' => 0,
        'returned_qty' => 0,
        'damaged_qty' => 0,
    ];

    protected function casts(): array
    {
        return [
            'qty_base' => 'decimal:3',
            'delivered_qty' => 'decimal:3',
            'returned_qty' => 'decimal:3',
            'damaged_qty' => 'decimal:3',
            'sent_on' => 'date',
            'sent_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** Text search over the order number and the item's name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->whereRaw('lower("source_label") like ?', [$like])
                ->orWhereIn('item_id', Item::query()->whereRaw('lower(name) like ?', [$like])->select('id'));
        });
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    public function damageEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'damage_entry_id')->withoutGlobalScope('business');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isOnWay(): bool
    {
        return $this->status === self::ON_WAY;
    }

    /** Quantity in thousandths of the base unit. */
    public function qty(): int
    {
        return Num::parse((string) $this->qty_base, Num::QTY);
    }
}
