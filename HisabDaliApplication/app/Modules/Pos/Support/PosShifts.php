<?php

namespace App\Modules\Pos\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Models\PosShift;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M14.05 Open, close and reopen a shift (day) of an outlet's cash drawer.
 * Written by hand (batch 10).
 *
 *  - Expected cash is never typed: opening cash + what the books of the
 *    outlet's cash account moved since the opening (POS bills in cash,
 *    returns, collections, expenses, transfers …). The account's balance is
 *    read under the same row lock as a cash count (M13.02), so nothing can
 *    be posted to it between the figure and the save.
 *  - The page sends back the expected figure it showed; when the books
 *    moved meanwhile (a bill came in), nothing is saved and the new figure
 *    is shown.
 *  - Counted against expected: the difference is kept on the shift and
 *    posted through CashCounts::save (M13.02), never as lines of our own.
 *    Above the tolerance a reason is needed; below it a standard text is
 *    written. The cash count takes books + difference as the counted
 *    amount, since the account may hold more than this drawer.
 *  - Money handed over is an ordinary account_transfer voucher; what is
 *    left is the suggested opening cash of the next shift.
 *  - One open shift per outlet and per cash account: two drawers on one
 *    account could not be told apart (each outlet then needs its own cash
 *    account, M13.02).
 *  - Reopening (own permission, with a reason) is only for the outlet's
 *    newest shift; the cash count and the hand-over are reversed first.
 */
final class PosShifts
{
    /** The outlet's open shift, or null. */
    public static function openAt(Outlet $outlet): ?PosShift
    {
        return PosShift::withoutGlobalScope('business')->where('business_id', $outlet->business_id)
            ->where('pos_outlet_id', $outlet->getKey())->where('status', PosShift::OPEN)->first();
    }

    /** The outlet's newest closed shift, or null. */
    public static function lastClosed(Outlet $outlet): ?PosShift
    {
        return PosShift::withoutGlobalScope('business')->where('business_id', $outlet->business_id)
            ->where('pos_outlet_id', $outlet->getKey())->where('status', PosShift::CLOSED)
            ->orderByDesc('closed_at')->orderByDesc('created_at')->first();
    }

    /**
     * The shift that was open at this moment (a bill made offline, M14.06):
     * open or closed since.
     */
    public static function at(Outlet $outlet, CarbonInterface $when): ?PosShift
    {
        return PosShift::withoutGlobalScope('business')->where('business_id', $outlet->business_id)
            ->where('pos_outlet_id', $outlet->getKey())
            ->where('opened_at', '<=', $when)
            ->where(fn (Builder $q) => $q->where('status', PosShift::OPEN)->orWhere('closed_at', '>=', $when))
            ->orderByDesc('opened_at')->first();
    }

    /** Must a bill at the counter have an open shift (the owner's choice, off by default)? */
    public static function required(Business $business): bool
    {
        return (bool) PosSettings::forBusiness($business, 'shift_required');
    }

    /** A difference up to this many paisa needs no reason. */
    public static function tolerance(Business $business): int
    {
        return max(0, (int) PosSettings::forBusiness($business, 'shift_tolerance_paisa'));
    }

    /**
     * Shifts this person may see: everything for the owner and for people
     * who may reopen shifts, else only the outlets they work at.
     */
    public static function visible(Business $business, ?string $userId): Builder
    {
        $query = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey());

        if (PosOutlets::isOwner($business, $userId) || Access::allows('commerce.pos.shift.reopen')) {
            return $query;
        }

        $ids = Outlet::withoutGlobalScope('business')->where('business_id', $business->getKey())->get()
            ->filter(fn (Outlet $o) => PosOutlets::mayWorkAt($business, $o, $userId))
            ->map(fn (Outlet $o) => (string) $o->getKey())->values()->all();

        return $query->whereIn('pos_outlet_id', $ids);
    }

    /** Expected cash now: opening cash + what the books of the account moved since the opening. */
    public static function expected(PosShift $shift, int $book): int
    {
        return $shift->opening_cash_paisa + $book - $shift->opening_book_paisa;
    }

    /**
     * Open a shift.
     *
     * @throws PosException
     */
    public static function open(Business $business, Outlet $outlet, int $openingPaisa, ?string $note, ?string $userId): PosShift
    {
        if (! PosOutlets::maySell($business, $outlet, $userId)) {
            throw new PosException($outlet->isActive() ? 'not_your_outlet' : 'outlet_closed', ['name' => $outlet->name], 'pos_outlet_id');
        }

        return DB::transaction(function () use ($business, $outlet, $openingPaisa, $note, $userId) {
            // One at a time per business: the running number, and two people opening the same outlet at once.
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $account = self::lockAccount($business, (string) $outlet->payment_account_id);

            $open = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', PosShift::OPEN)
                ->where(fn (Builder $q) => $q->where('pos_outlet_id', $outlet->getKey())->orWhere('payment_account_id', $account->getKey()))
                ->with('outlet')->first();

            if ($open && (string) $open->pos_outlet_id === (string) $outlet->getKey()) {
                throw new PosException('already_open', ['number' => $open->number], 'pos_outlet_id', 'pos_shifts');
            }
            if ($open) {
                throw new PosException('account_in_use', ['account' => $account->label(), 'outlet' => (string) $open->outlet?->name, 'number' => $open->number], 'pos_outlet_id', 'pos_shifts');
            }

            $last = self::lastClosed($outlet);
            $left = $last?->left_paisa;
            $note = self::text($note);

            if ($left !== null && abs($openingPaisa - $left) > self::tolerance($business) && $note === null) {
                throw new PosException('opening_note_needed', ['left' => Money::show($left)], 'opening_note', 'pos_shifts');
            }

            $shift = new PosShift(['opening_note' => $note]);
            $shift->forceFill([
                'business_id' => $business->getKey(),
                'pos_outlet_id' => $outlet->getKey(),
                'payment_account_id' => $account->getKey(),
                'number' => self::number($business),
                'status' => PosShift::OPEN,
                'opened_at' => now(),
                'opened_by' => $userId,
                'opening_cash_paisa' => $openingPaisa,
                'opening_book_paisa' => CashCounts::book($account),
                'last_left_paisa' => $left,
            ])->save();

            Audit::record('commerce.pos.shift.opened', $shift,
                summary: __('pos_shifts.audit.opened', ['number' => $shift->number, 'outlet' => $outlet->name, 'cash' => Money::show($openingPaisa)], 'bn'),
                meta: ['pos_outlet_id' => (string) $outlet->getKey(), 'opening_cash_paisa' => $openingPaisa, 'opening_book_paisa' => $shift->opening_book_paisa, 'last_left_paisa' => $left],
                business: $business);

            return $shift;
        });
    }

    /**
     * Close a shift with the cash counted.
     *
     * @param  array{counted_paisa: int, expected_seen_paisa: int, breakdown?: list<array{note: int, count: int}>, reason?: ?string, handover_account_id?: ?string, handover_paisa?: int}  $data
     *
     * @throws PosException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function close(Business $business, PosShift $shift, array $data, ?string $userId): PosShift
    {
        $closed = DB::transaction(function () use ($business, $shift, $data, $userId) {
            $locked = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw new PosException('not_open', ['number' => $locked->number], 'counted_cash', 'pos_shifts');
            }

            $account = self::lockAccount($business, (string) $locked->payment_account_id);
            $book = CashCounts::book($account);
            $expected = self::expected($locked, $book);
            $counted = (int) $data['counted_paisa'];
            $difference = $counted - $expected;

            if ($expected !== (int) $data['expected_seen_paisa']) {
                throw new PosException('cash_moved', ['expected' => Money::signed($expected)], 'counted_cash', 'pos_shifts');
            }

            [$min, $max] = PosSettings::range('shift.reason');
            $reason = self::text($data['reason'] ?? null);
            if (abs($difference) > self::tolerance($business) && ($reason === null || mb_strlen($reason) < $min)) {
                throw new PosException('reason_needed', ['difference' => Money::signed($difference), 'min' => $min, 'max' => $max], 'reason', 'pos_shifts');
            }

            $handover = max(0, (int) ($data['handover_paisa'] ?? 0));
            $toId = $handover > 0 ? (string) ($data['handover_account_id'] ?? '') : '';
            if ($handover > 0) {
                self::checkHandover($business, $account, $toId, $handover, $counted);
            }

            // The figures as they stand, before the difference and the hand-over touch the account.
            $now = now();
            $summary = PosShiftReport::for($locked, $book, $now);

            $count = self::postDifference($business, $locked, $account, $book, $difference, $counted, (array) ($data['breakdown'] ?? []), $reason, $userId);
            $voucher = $handover > 0 ? self::handOver($business, $locked, $account, $toId, $handover, $userId) : null;

            $locked->forceFill([
                'status' => PosShift::CLOSED,
                'closed_at' => $now,
                'closed_by' => $userId,
                'closing_book_paisa' => $book,
                'expected_paisa' => $expected,
                'counted_paisa' => $counted,
                'difference_paisa' => $difference,
                'breakdown' => array_values((array) ($data['breakdown'] ?? [])),
                'reason' => $difference === 0 ? null : $reason,
                'summary' => $summary,
                'cash_count_id' => $count?->getKey(),
                'handover_account_id' => $handover > 0 ? $toId : null,
                'handover_paisa' => $handover,
                'handover_voucher_id' => $voucher?->getKey(),
                'left_paisa' => $counted - $handover,
            ])->save();

            Audit::record('commerce.pos.shift.closed', $locked,
                summary: __('pos_shifts.audit.closed', ['number' => $locked->number, 'expected' => Money::signed($expected), 'counted' => Money::show($counted), 'difference' => Money::signed($difference)], 'bn'),
                meta: ['expected_paisa' => $expected, 'counted_paisa' => $counted, 'difference_paisa' => $difference, 'cash_count_id' => $count ? (string) $count->getKey() : null, 'handover_paisa' => $handover, 'reason' => $reason],
                business: $business);

            return $locked;
        });

        self::tell($business, $closed);

        return $closed;
    }

    /**
     * Open a closed shift again: only the outlet's newest one, with a
     * reason. Its hand-over and its difference are reversed first, so the
     * expected cash is worked out afresh at the next closing.
     *
     * @throws PosException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function reopen(Business $business, PosShift $shift, string $reason, ?string $userId): PosShift
    {
        return DB::transaction(function () use ($business, $shift, $reason, $userId) {
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $locked = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isClosed()) {
                throw new PosException('not_closed', ['number' => $locked->number], 'reason', 'pos_shifts');
            }

            $newer = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->where(fn (Builder $q) => $q->where('pos_outlet_id', $locked->pos_outlet_id)->orWhere('payment_account_id', $locked->payment_account_id))
                ->where('opened_at', '>', $locked->opened_at)->whereKeyNot($locked->getKey())->orderBy('opened_at')->first();

            if ($newer) {
                throw new PosException('newer_shift', ['number' => $locked->number, 'newer' => $newer->number], 'reason', 'pos_shifts');
            }

            self::lockAccount($business, (string) $locked->payment_account_id);

            // Someone may have reversed one of them by hand already; then there is nothing left to undo.
            $voucher = $locked->handover_voucher_id ? Voucher::withoutGlobalScope('business')->find($locked->handover_voucher_id) : null;
            if ($voucher && $voucher->isPosted()) {
                Vouchers::reverse($voucher, $reason, $userId);
            }

            $count = $locked->cash_count_id ? CashCount::withoutGlobalScope('business')->find($locked->cash_count_id) : null;
            if ($count && $count->canReverse()) {
                CashCounts::reverse($count, $reason, $userId);
            }

            $was = ['closed_at' => $locked->closed_at?->toIso8601String(), 'closed_by' => $locked->closed_by, 'expected_paisa' => $locked->expected_paisa, 'counted_paisa' => $locked->counted_paisa, 'difference_paisa' => $locked->difference_paisa, 'handover_paisa' => $locked->handover_paisa];

            $locked->forceFill([
                'status' => PosShift::OPEN,
                'closed_at' => null, 'closed_by' => null, 'closing_book_paisa' => null, 'expected_paisa' => null,
                'counted_paisa' => null, 'difference_paisa' => null, 'breakdown' => [], 'reason' => null, 'summary' => null,
                'cash_count_id' => null, 'handover_account_id' => null, 'handover_paisa' => 0, 'handover_voucher_id' => null, 'left_paisa' => null,
                'reopen_count' => $locked->reopen_count + 1,
                'reopened_at' => now(),
                'reopened_by' => $userId,
                'reopen_reason' => $reason,
            ])->save();

            Audit::record('commerce.pos.shift.reopened', $locked,
                summary: __('pos_shifts.audit.reopened', ['number' => $locked->number], 'bn'),
                meta: ['reason' => $reason, 'was' => $was], business: $business);

            return $locked;
        });
    }

    // ------------------------------------------------------------------ steps

    /** The account under a row lock, the way CashCounts::save takes it. @throws PosException */
    private static function lockAccount(Business $business, string $accountId): Account
    {
        $account = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($accountId)->lockForUpdate()->first();

        if (! $account) {
            throw new PosException('no_account', [], 'pos_outlet_id', 'pos_shifts');
        }

        return $account;
    }

    /** @throws PosException */
    private static function checkHandover(Business $business, Account $drawer, string $toId, int $handover, int $counted): void
    {
        if ($handover > $counted) {
            throw new PosException('handover_over', ['counted' => Money::show($counted)], 'handover_amount', 'pos_shifts');
        }

        if ($toId === '' || $toId === (string) $drawer->getKey() || ! PosOutlets::isPaymentAccount($business, $toId)) {
            throw new PosException('handover_account', [], 'handover_account_id', 'pos_shifts');
        }
    }

    /**
     * The difference in the books, through a cash count. Null when there is
     * none, when posting is off, or when the books are so far below zero
     * that the account would stay under zero (the page then says that the
     * difference is only written on the shift).
     *
     * @param  list<array{note: int, count: int}>  $breakdown
     */
    private static function postDifference(Business $business, PosShift $shift, Account $account, int $book, int $difference, int $counted, array $breakdown, ?string $reason, ?string $userId): ?CashCount
    {
        if ($difference === 0 || ! PosSettings::get('shift.post_difference') || $book + $difference < 0) {
            return null;
        }

        $text = $reason !== null && mb_strlen($reason) >= PosSettings::range('shift.reason')[0]
            ? $reason : (string) __('pos_shifts.auto_reason', ['number' => $shift->number], 'bn');

        // The notes add up to the drawer; they are kept on the cash count only when the drawer is the whole account.
        return CashCounts::save($business, $account, $book + $difference, $book, $book + $difference === $counted ? $breakdown : [], true, $text, $userId);
    }

    private static function handOver(Business $business, PosShift $shift, Account $drawer, string $toId, int $amount, ?string $userId): Voucher
    {
        return Vouchers::create($business, 'account_transfer', [
            'voucher_date' => PosSettings::today(),
            'notes' => __('pos_shifts.handover_note', ['number' => $shift->number], 'bn'),
            'meta' => ['pos_shift_id' => (string) $shift->getKey()],
        ], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $toId, 'amount_paisa' => $amount],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $drawer->getKey(), 'amount_paisa' => $amount],
        ], $userId);
    }

    /** SH-26-00012: the business's next number of the year (called under the business row lock). */
    private static function number(Business $business): string
    {
        $prefix = PosSettings::get('shift.number_prefix').'-'.now('Asia/Dhaka')->format('y').'-';
        $last = PosShift::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), (int) PosSettings::get('shift.number_digits'), '0', STR_PAD_LEFT);
    }

    /** Tell the people who may reopen shifts about a difference above the tolerance. Never stops the closing. */
    private static function tell(Business $business, PosShift $shift): void
    {
        if (! PosSettings::get('shift.notify_difference') || abs((int) $shift->difference_paisa) <= self::tolerance($business)) {
            return;
        }

        try {
            $values = [
                'outlet' => (string) $shift->outlet?->name,
                'number' => $shift->number,
                'difference' => Money::show((int) $shift->difference_paisa),
                'counted' => Money::show((int) $shift->counted_paisa),
                'expected' => Money::signed((int) $shift->expected_paisa),
            ];
            $key = $shift->difference_paisa < 0 ? 'short' : 'over';

            Notify::send($business, null, 'pos.shift_difference', $values + [
                'title' => __('pos_shifts.notify.title', $values, 'bn'),
                'body' => __('pos_shifts.notify.'.$key, $values, 'bn'),
                '_dedupe' => 'pos-shift-'.$shift->getKey().'-'.$shift->reopen_count,
                '_subject_type' => 'pos_shift',
                '_subject_id' => (string) $shift->getKey(),
            ], route('panel.pos_shifts.show', $shift, false));
        } catch (\Throwable $e) {
            Log::warning('POS shift notice not sent', ['shift' => (string) $shift->getKey(), 'error' => $e->getMessage()]);
        }
    }

    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
