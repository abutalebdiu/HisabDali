<?php

namespace App\Modules\DailyDeposits\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M38.02 Money a driver handed in once; the voucher is the truth, this row knows the day, the form and the SMS. Written only by Deposits and DepositSms. Added by hand (batch 21). */
class DailyDeposit extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DUE = 'due';

    public const INCOME = 'income';

    public const SMS_WAITING = 'waiting';

    public const SMS_SENDING = 'sending';

    public const SMS_SENT = 'sent';

    public const SMS_FAILED = 'failed';

    public const SMS_SKIPPED = 'skipped';

    protected $table = 'daily_deposits';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'sms_from' => 'datetime', 'late_days' => 'integer'];
    }

    public function dailyDay(): BelongsTo
    {
        return $this->belongsTo(DailyDay::class, 'daily_deposit_day_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Still money in: its voucher was not reversed. */
    public function counts(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    /** Only those whose voucher stands. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereExists(fn ($v) => $v->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'daily_deposits.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    /** Written on another day than the one it is for. */
    public function writtenLater(): bool
    {
        return $this->created_at !== null && $this->created_at->copy()->timezone('Asia/Dhaka')->toDateString() !== $this->day->toDateString();
    }
}
