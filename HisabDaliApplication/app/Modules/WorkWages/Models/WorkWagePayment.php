<?php

namespace App\Modules\WorkWages\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M70.03, M71.03, M72.03 Money given to somebody for his work, with its voucher (Trades: pay); it stands as long as the voucher does. Written by App\Modules\WorkWages\Support\Pays. Added by hand (batch 42). */
class WorkWagePayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['contract' => 'boolean', 'paid_on' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'ahead_paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->voucher?->status === Voucher::POSTED;
    }

    public function auditLabel(): string
    {
        return $this->party?->name.', '.$this->paid_on->format('d-m-Y');
    }
}
