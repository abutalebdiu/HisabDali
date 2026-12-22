<?php

namespace App\Modules\OrderReturns\Models;

use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M17.04 How much of one line of the order comes back, in the line's own unit. Added by hand (batch 13). */
class OrderReturnLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'order_return_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'spoiled_qty' => 'decimal:3', 'amount_paisa' => 'integer'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(SellerOrderLine::class, 'seller_order_line_id')->withoutGlobalScope('business');
    }

    public function qtyText(): string
    {
        return Display::quantity((string) $this->qty).' '.$this->line?->unit_label;
    }
}
