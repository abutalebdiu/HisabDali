<?php

namespace App\Modules\RestOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M82.02 A dish of an order in one size, whole plates. qty = all that was
 * ordered; of it qty_sent went to the kitchen, qty_cancelled was called off
 * after that, qty_billed stands on bills. Written by
 * App\Modules\RestOrders\Support\Orders only. Added by hand (batch 46).
 */
class RestOrderLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_order_lines';

    protected $guarded = ['*'];

    protected $attributes = ['qty_sent' => 0, 'qty_cancelled' => 0, 'qty_billed' => 0, 'to_kitchen' => true];

    protected function casts(): array
    {
        return ['position' => 'integer', 'price_paisa' => 'integer', 'to_kitchen' => 'boolean', 'qty' => 'integer', 'qty_sent' => 'integer', 'qty_cancelled' => 'integer', 'qty_billed' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** What the guest gets. */
    public function live(): int
    {
        return $this->qty - $this->qty_cancelled;
    }

    /** Not on a bill yet. */
    public function open(): int
    {
        return $this->qty - $this->qty_cancelled - $this->qty_billed;
    }

    /** At the kitchen and not called off. */
    public function atKitchen(): int
    {
        return max(0, $this->qty_sent - $this->qty_cancelled);
    }

    public function unsent(): int
    {
        return $this->to_kitchen ? $this->qty - max($this->qty_sent, $this->qty_cancelled) : 0;
    }

    /** The lowest number it can be changed to without calling off: what the kitchen has and what stands on a bill. */
    public function least(): int
    {
        return max($this->atKitchen(), $this->qty_billed);
    }

    /** How many of what went to the kitchen may still be called off. */
    public function mayCancel(): int
    {
        return min($this->atKitchen(), $this->open());
    }

    public function qtyText(): string
    {
        return Display::digits((string) $this->live());
    }
}
