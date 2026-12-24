<?php

namespace App\Modules\CoopLoans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.03 What a member was let off, of the service charge or of the loan itself. One that hangs on a voucher counts only while that voucher stands. Written by Support\MemberLoans only. Added by hand (batch 30). */
class CoopLoanLet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CHARGE = 'charge';

    public const LOAN = 'loan';

    protected $table = 'coop_loan_lets';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['paisa' => 'integer', 'day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('coop_loan_lets.undone_at')->where(fn ($q) => $q->whereNull('coop_loan_lets.voucher_id')
            ->orWhereExists(fn ($v) => $v->from('vouchers')->whereColumn('vouchers.id', 'coop_loan_lets.voucher_id')->where('vouchers.status', Voucher::POSTED)->selectRaw('1')));
    }
}
