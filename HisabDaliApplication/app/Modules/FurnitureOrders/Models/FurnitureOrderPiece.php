<?php

namespace App\Modules\FurnitureOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M71.01 One kind of furniture of an order: how many, size as it was typed, wood, finish, design and the price of one. Added by hand (batch 42). */
class FurnitureOrderPiece extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UNITS = ['inch', 'ft'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'qty' => 'integer', 'price_paisa' => 'integer', 'paisa' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(FurnitureOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    /** "লম্বা ৮৪, চওড়া ৭২ ইঞ্চি", or empty. A paper gives its own language and way of writing numbers. */
    public function size(?string $locale = null, ?callable $number = null): string
    {
        $number ??= Display::digits(...);
        $out = [];
        $bare = true;

        foreach (['length', 'width', 'height'] as $side) {
            if (filled($this->$side)) {
                $out[] = __('furniture_orders.sides.'.$side, ['n' => $number((string) $this->$side)], $locale);
                $bare = $bare && preg_match('/^[\d.]+$/', (string) $this->$side) === 1;
            }
        }

        // Where the unit was typed with the figure it is not said twice.
        return $out === [] ? '' : implode(', ', $out).($bare ? ' '.__('furniture_orders.units.'.$this->unit, [], $locale) : '');
    }

    /** Size, wood, finish and design in one line, for a paper. */
    public function words(?string $locale = null, ?callable $number = null): string
    {
        return implode(' · ', array_filter([$this->size($locale, $number), $this->wood, $this->finish, $this->design], filled(...)));
    }
}
