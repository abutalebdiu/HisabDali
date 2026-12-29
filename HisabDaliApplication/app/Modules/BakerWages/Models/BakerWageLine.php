<?php

namespace App\Modules\BakerWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M67.05 A batch (or a maker's share of it), a day he worked, or more or less by hand with a word, in a reckoning. Written by App\Modules\BakerWages\Support\Reckon. Added by hand (batch 40). */
class BakerWageLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BATCH = 'batch';

    public const DAY = 'day';

    public const HAND = 'hand';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'share' => 'integer', 'shares' => 'integer', 'stands' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(BakerWageRun::class, 'run_id')->withoutGlobalScope('business');
    }
}
