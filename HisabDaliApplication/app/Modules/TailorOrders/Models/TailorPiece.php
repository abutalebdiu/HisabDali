<?php

namespace App\Modules\TailorOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M62.02, M62.03 One piece of clothes with its tag and the step it is at. Made by TailorOrders\Support\Orders, moved by TailorWork\Support\Work, given and billed by TailorOrders\Support\OrderMoney. Added by hand (batch 37). */
class TailorPiece extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Taken, cut, being sewn, waiting for the trial, being changed, ready, handed over. */
    public const NEW = 'new';

    public const CUT = 'cut';

    public const SEW = 'sew';

    public const TRIAL = 'trial';

    public const FIX = 'fix';

    public const DONE = 'done';

    public const GIVEN = 'given';

    /** As the board shows them. */
    public const STEPS = [self::NEW, self::CUT, self::SEW, self::TRIAL, self::FIX, self::DONE];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'tried_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'back_count' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(TailorOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TailorLine::class, 'line_id')->withoutGlobalScope('business');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(TailorBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    /** "১২৩-২" */
    public function tagText(): string
    {
        return Display::digits((string) $this->tag);
    }
}
