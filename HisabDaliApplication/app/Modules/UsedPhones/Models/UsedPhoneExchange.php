<?php

namespace App\Modules\UsedPhones\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M63.04 An old phone in, another one out: the vouchers that belong together. Written by Support\Exchanges only. Added by hand (batch 38). */
class UsedPhoneExchange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const VOUCHERS = ['purchase_voucher_id', 'sale_voucher_id', 'set_off_voucher_id', 'money_voucher_id'];

    protected $table = 'used_phone_exchanges';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function phone(): BelongsTo
    {
        return $this->belongsTo(UsedPhone::class, 'used_phone_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'purchase_voucher_id')->withoutGlobalScope('business');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'sale_voucher_id')->withoutGlobalScope('business');
    }

    public function setOff(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'set_off_voucher_id')->withoutGlobalScope('business');
    }

    public function money(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'money_voucher_id')->withoutGlobalScope('business');
    }
}
