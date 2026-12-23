<?php

namespace App\Modules\PressStock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.04 An item the press keeps on its own page beside its papers: ink, plates, chemicals. Written only by Support\PressGoods. Added by hand (batch 29). */
class PressGood extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['ink', 'plate', 'chemical', 'other'];

    protected $table = 'press_goods';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
