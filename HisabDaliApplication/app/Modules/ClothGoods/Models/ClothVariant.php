<?php

namespace App\Modules\ClothGoods\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.01 One size, colour and design of a good, and the item (M09) it is. Written only by ClothBook. Added by hand (batch 37). */
class ClothVariant extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cloth_variants';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function good(): BelongsTo
    {
        return $this->belongsTo(ClothGood::class, 'cloth_good_id')->withoutGlobalScope('business');
    }

    /** In use: its item is not in the archive. */
    public function active(): bool
    {
        return $this->item?->status === Item::ACTIVE;
    }

    /** What tells it from the others of the good, as on the item: "লাল · 42"; '' for a good without sizes. */
    public function words(): string
    {
        return implode(' · ', array_filter([$this->design, $this->colour, $this->size], fn ($w) => $w !== ''));
    }
}
