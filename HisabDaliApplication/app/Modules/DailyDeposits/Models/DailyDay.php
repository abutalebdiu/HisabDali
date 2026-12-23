<?php

namespace App\Modules\DailyDeposits\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M38 One vehicle in one shift on one day: who drove, the target, did it run, and the voucher of the due. Written only by DayBook. Added by hand (batch 21). */
class DailyDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FIXED = 'fixed';

    public const VARIABLE = 'variable';

    public const FREE = 'free';

    public const NONE = 'none';

    public const RAN = 'ran';

    public const STOOD = 'stood';

    public const DROPPED = 'dropped';

    protected $table = 'daily_deposit_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'target_paisa' => 'integer', 'by_hand' => 'boolean', 'hand_at' => 'datetime', 'late_days' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class)->withoutGlobalScope('business');
    }

    public function dueVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'due_voucher_id')->withoutGlobalScope('business');
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(DailyDeposit::class, 'daily_deposit_day_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    /** What he was let off of this day's due, or was given up (M38.04). */
    public function letOffs(): HasMany
    {
        return $this->hasMany(DailyLetOff::class, 'daily_deposit_day_id')->withoutGlobalScope('business')->orderBy('created_at');
    }

    /** Of this day's due, taken away without money and not taken back. */
    public function letOff(): int
    {
        return (int) $this->letOffs->filter(fn (DailyLetOff $l) => $l->counts())->sum('amount_paisa');
    }

    /** What the driver owes for this day, in paisa: what its voucher says while it stands. */
    public function due(): int
    {
        $voucher = $this->due_voucher_id === null ? null : $this->dueVoucher;

        return $voucher !== null && $voucher->isPosted() ? (int) $voucher->total_paisa : 0;
    }

    /** What was handed in on this day and still counts. */
    public function paid(): int
    {
        return (int) $this->deposits->filter(fn (DailyDeposit $d) => $d->counts())->sum('amount_paisa');
    }

    public function stood(): bool
    {
        return $this->state === self::STOOD;
    }

    /** Money of a variable target is income at once; everything else is set against what is owed. */
    public function depositKind(): string
    {
        return $this->mode === self::VARIABLE ? DailyDeposit::INCOME : DailyDeposit::DUE;
    }
}
