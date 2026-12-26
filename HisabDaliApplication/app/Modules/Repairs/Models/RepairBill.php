<?php

namespace App\Modules\Repairs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M63.03 A thing was handed back, with its bill if there was one. The money is the sale (voucher). Written by App\Modules\Repairs\Support\RepairMoney. Added by hand (batch 38). */
class RepairBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OPEN = 'open';

    public const REVERSED = 'reversed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['given_on' => 'date:Y-m-d', 'work_paisa' => 'integer', 'reversed_at' => 'immutable_datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class, 'ticket_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->state === self::OPEN;
    }
}
