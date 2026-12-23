<?php

namespace App\Modules\LivestockBooks\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Livestock\Models\LivestockBatchKind;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M30.02 What went or came in one trade: heads, or milk, eggs and the like. Written only by Trades. Added by hand (batch 25). */
class LivestockTradeLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Animals, birds, fish themselves; the rest is what they give. */
    public const HEADS = 'heads';

    protected $table = 'livestock_trade_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['heads' => 'integer', 'qty' => 'float', 'amount_paisa' => 'integer'];
    }

    public function batchKind(): BelongsTo
    {
        return $this->belongsTo(LivestockBatchKind::class, 'livestock_batch_kind_id')->withoutGlobalScope('business');
    }
}
