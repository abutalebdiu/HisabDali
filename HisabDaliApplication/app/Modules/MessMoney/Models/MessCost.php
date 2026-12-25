<?php

namespace App\Modules\MessMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Mess\Models\MessMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.03 Who did the shopping of a cost, beside its voucher. Written by Support\MessCosts only. Added by hand (batch 33). */
class MessCost extends Model
{
    use BelongsToBusiness;

    protected $table = 'mess_costs';

    protected $primaryKey = 'voucher_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(MessMember::class, 'member_id')->withoutGlobalScope('business');
    }
}
