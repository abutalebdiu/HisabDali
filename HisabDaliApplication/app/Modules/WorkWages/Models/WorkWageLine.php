<?php

namespace App\Modules\WorkWages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M70.03, M71.03, M72.03 What a reckoning counted: pieces, a job, a day, or more or less by hand with a word; kept as it was. Written by App\Modules\WorkWages\Support\Reckon. Added by hand (batch 42). */
class WorkWageLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Next to the kinds of WorkEntry. */
    public const HAND = 'hand';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'rate_paisa' => 'integer', 'stands' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(WorkWageRun::class, 'run_id')->withoutGlobalScope('business');
    }
}
