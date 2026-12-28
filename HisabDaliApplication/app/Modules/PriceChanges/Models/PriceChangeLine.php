<?php

namespace App\Modules\PriceChanges\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\Items\Models\Item;
use App\Modules\Stock\Support\Num;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M64.04 One of the goods of a price change, its prices for one ton, bag or thousand as they were typed. Written only by Support\PriceChanges. Added by hand (batch 39). */
class PriceChangeLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'price_change_lines';

    protected $guarded = ['*'];

    protected $attributes = ['skipped' => false, 'kept' => false];

    protected function casts(): array
    {
        return ['old_buy_paisa' => 'integer', 'new_buy_paisa' => 'integer', 'old_sell_paisa' => 'integer', 'new_sell_paisa' => 'integer', 'lists' => 'array', 'skipped' => 'boolean', 'kept' => 'boolean'];
    }

    public function change(): BelongsTo
    {
        return $this->belongsTo(PriceChange::class, 'price_change_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Base units in one, in millionths. */
    public function factorSteps(): int
    {
        return Num::parse((string) $this->factor, Num::FACTOR);
    }

    public function unitWord(): string
    {
        return BuildUnits::word((string) $this->unit?->key);
    }

    /** Put on, but this one price ("sell" or "buy") stayed: a change of a later day had said it already. */
    public function heldBack(string $of): bool
    {
        return ! $this->skipped && $this->stock_qty !== null && $this->getAttribute('new_'.$of.'_paisa') !== null && $this->getAttribute('set_'.$of) === null;
    }

    /** What one more on hand costs now, in paisa of the typed unit; null when the selling price stayed. */
    public function sellDiff(): ?int
    {
        return $this->new_sell_paisa === null || $this->old_sell_paisa === null ? null : $this->new_sell_paisa - $this->old_sell_paisa;
    }
}
