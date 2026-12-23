<?php

namespace App\Modules\DailyDeposits\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M38.04 One time a driver was let off, or a due given up; the voucher is the truth. Written only by LetOffs. Added by hand (batch 22). */
class DailyLetOff extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAIVER = 'waiver';

    public const WRITE_OFF = 'write_off';

    public const KINDS = [self::WAIVER, self::WRITE_OFF];

    protected $table = 'daily_let_offs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'late_days' => 'integer'];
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

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Not taken back. */
    public function counts(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereExists(fn ($v) => $v->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'daily_let_offs.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }
}
