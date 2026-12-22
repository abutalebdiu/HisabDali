<?php

namespace App\Modules\BuyerEntries\Models;

use App\Models\Voucher;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M17.06 Goods of a part that went back, to be taken out of the buyer's books. Written only by BuyerEntries. Added by hand (batch 13). */
class BuyerEntryReturn extends Model
{
    use HasUuids;

    public const WAITING = 'waiting';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $table = 'buyer_entry_returns';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['lines' => JsonObject::class, 'amount_paisa' => 'integer'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
