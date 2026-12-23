<?php

namespace App\Modules\ServiceBooks\Models;

use App\Models\Voucher;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.11 One thing of a bill that belongs in the provider's books: its voucher, or why there is none. Written only by App\Modules\ServiceBooks\Support. Added by hand (batch 23). */
class BookEntry extends Model
{
    use HasUuids;

    public const SALE = 'sale';

    public const FEE = 'fee';

    public const PAYMENT = 'payment';

    public const LET_OFF = 'let_off';

    public const WAITING = 'waiting';

    public const WRITTEN = 'written';

    public const PROBLEM = 'problem';

    /** The business writes its books by itself. */
    public const OFF = 'off';

    public const NOTHING = 'nothing';

    /** The payment was undone, and its voucher with it. */
    public const UNDONE = 'undone';

    /** Somebody reversed the voucher by hand: it is never written again by itself. */
    public const TAKEN_OUT = 'taken_out';

    protected $table = 'service_book_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'tries' => 'integer', 'next_try_at' => 'datetime'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(JobBook::class, 'service_job_book_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ServiceBill::class, 'service_bill_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ServiceBillPayment::class, 'service_bill_payment_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Still to be written. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('service_book_entries.state', [self::WAITING, self::PROBLEM]);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, [self::WAITING, self::PROBLEM], true);
    }
}
