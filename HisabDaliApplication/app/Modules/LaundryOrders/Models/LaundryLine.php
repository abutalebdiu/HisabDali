<?php

namespace App\Modules\LaundryOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\Stock\Support\Num;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M43.01 One garment with one kind of work, some pieces of it, or a weight.
 * name is in Bangla as it was on that day ("শার্ট, ধোয়া ও ইস্ত্রি"). A price agreed below the
 * list (list_paisa) is a discount: offPaisa(). Written by
 * App\Modules\LaundryOrders\Support\Orders. Added by hand (batch 27).
 */
class LaundryLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'laundry_order_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'qty' => 'decimal:3', 'pieces' => 'integer', 'list_paisa' => 'integer', 'price_paisa' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(LaundryGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(LaundryWork::class, 'work_id')->withoutGlobalScope('business');
    }

    /** The single clothes of this line; the column pieces is their number. */
    public function tags(): HasMany
    {
        return $this->hasMany(LaundryPiece::class, 'line_id')->withoutGlobalScope('business')->orderBy('no');
    }

    /** Name in the page language: garment and kind of work as they are called now. */
    public function label(): string
    {
        return app()->getLocale() === 'en' ? implode(', ', array_filter([$this->garment?->label(), $this->work?->label()])) : (string) $this->name;
    }

    /** "৩টা" or "২.৫ কেজি (৩টা)" */
    public function qtyText(): string
    {
        return $this->unit === LaundryWork::KG
            ? (string) __('laundry_orders.kilo_pieces', ['kg' => Display::quantity((string) $this->qty), 'n' => Display::number($this->pieces)])
            : (string) __('laundry_orders.n_pieces', ['n' => Display::quantity((string) $this->qty)]);
    }

    /** What the line costs by the list, before the agreed price: never less than amount_paisa. */
    public function grossPaisa(): int
    {
        return max($this->amount_paisa, Num::mulDiv(Num::parse((string) $this->qty, Num::QTY), max((int) $this->list_paisa, $this->price_paisa), 1000));
    }

    /** What was taken off by a price below the list; 0 where the price is the list's or higher. */
    public function offPaisa(): int
    {
        return $this->grossPaisa() - $this->amount_paisa;
    }
}
