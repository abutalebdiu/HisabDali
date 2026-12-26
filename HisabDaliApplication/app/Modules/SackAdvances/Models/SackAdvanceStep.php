<?php

namespace App\Modules\SackAdvances\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ColdLots\Models\ColdLot;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M61.04 One thing that happened to an advance:
 *
 *   came         money of the lender came to the storage
 *   given        it went on to the farmer
 *   paid_in      the farmer gave the storage money for the lender
 *   passed       the storage gave money to the lender
 *   paid_direct  the lender says that the farmer paid him
 *   said         the lender says so much is still owed; 0 = nothing
 *   freed        the lender let sacks of a lot go
 *
 * The first four have a voucher (LenderMoneyType). Written only by
 * Support\SackAdvances. Added by hand (batch 37).
 */
class SackAdvanceStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Through the hands of the storage: way of the voucher. */
    public const MONEY = ['came' => 'in', 'given' => 'out', 'paid_in' => 'in', 'passed' => 'out'];

    public const KINDS = ['came', 'given', 'paid_in', 'passed', 'paid_direct', 'said', 'freed'];

    protected $table = 'sack_advance_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'paisa' => 'integer', 'sacks' => 'integer', 'undone_at' => 'datetime'];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(SackAdvance::class, 'sack_advance_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ColdLot::class, 'cold_lot_id')->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }
}
