<?php

namespace App\Modules\RecurringBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.13 One run of a recurring bill: the bill of one due date (SRS R1
 * Part 7 §7.4). Added by hand. Made by BillScheduler; paid, skipped and
 * synced with its vouchers by Bills.
 */
class RecurringBillRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DUE = 'due';

    public const OVERDUE = 'overdue';

    public const PAID = 'paid';

    public const SKIPPED = 'skipped';

    public const OPEN = [self::DUE, self::OVERDUE];

    protected $table = 'recurring_bill_runs';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::DUE,
        'paid_paisa' => 0,
        'meta' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date:Y-m-d',
            'last_date' => 'date:Y-m-d',
            'remind_on' => 'date:Y-m-d',
            'paid_on' => 'date:Y-m-d',
            'amount_paisa' => 'integer',
            'paid_paisa' => 'integer',
            'reminded_at' => 'datetime',
            'last_day_reminded_at' => 'datetime',
            'overdue_at' => 'datetime',
            'skipped_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(RecurringBill::class, 'recurring_bill_id')->withoutGlobalScope('business');
    }

    public function billVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'bill_voucher_id')->withoutGlobalScope('business');
    }

    public function paidVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'paid_voucher_id')->withoutGlobalScope('business');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isPayable(): bool
    {
        return $this->auto_create === 'payable';
    }

    /** A payable run whose bill (EX on 2010) is posted. */
    public function hasPostedBill(): bool
    {
        return $this->bill_voucher_id !== null && $this->billVoucher?->isPosted();
    }

    /** What is still to pay: amount − paid, or null while a variable amount is not typed. */
    public function openPaisa(): ?int
    {
        return $this->amount_paisa === null ? null : max(0, (int) $this->amount_paisa - (int) $this->paid_paisa);
    }

    /**
     * The first day it can be marked as paid: the day of the bill. Batch 34 (M56.01): when its date is the last day to pay, so
     * that it was made before that date, people pay it earlier too.
     */
    public function firstPayDay(): string
    {
        $date = $this->bill_date->toDateString();

        return (int) $this->bill?->ahead_days > 0 || ($this->created_at !== null && $this->created_at->timezone('Asia/Dhaka')->toDateString() < $date)
            ? $this->bill_date->subDays((int) config('hisabdali.my_bills.early_pay_days', 62))->toDateString() : $date;
    }

    /** "দোকান ভাড়া · ০৫/০১/২০২৭" for pickers and messages. */
    public function optionLabel(): string
    {
        return $this->name.' · '.\App\Support\Display::date($this->bill_date);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn($this->qualifyColumn('status'), self::OPEN);
    }

    public function auditType(): string
    {
        return 'recurring_bill_run';
    }

    public function auditLabel(): string
    {
        return $this->optionLabel();
    }
}
