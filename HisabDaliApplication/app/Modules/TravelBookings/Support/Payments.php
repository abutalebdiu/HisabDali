<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M44.03 The money of a booking, each step one voucher. The voucher names
 * the operation of the group, so income and charges are read by group; its
 * lines on 2160 and 1100 name the operation of the booking and the customer,
 * so what is held and owed is read by booking, also after it went to another
 * group:
 *
 *   receive     travel_receipt  Dr money / Cr 2160 (paid ahead); once the journey is income Cr 1100
 *   giveBack    travel_refund   Dr 2160 / Cr money, Cr 4959 what the agency keeps by agreement
 *   income      travel_income   Dr 2160 what is paid, Dr 1100 what is not / Cr 4955, once
 *
 * Nothing is counted here: what is held and owed is asked of the ledger
 * under the lock of the booking before each step. A form sent twice gives
 * its first voucher back. Reversals go through Vouchers::reverse, watched by
 * BookingKeeper. [Which day is right, and whether the whole price is the
 * agency's income, is for the accountant to confirm.] Penalties of hotels and
 * airlines and the profit of a package are M44.05. Added by hand (batch 27).
 */
final class Payments
{
    public const TYPES = ['travel_receipt', 'travel_refund', 'travel_income'];

    /** Paid ahead, what the customer owes, the income, and what is kept of a cancelled booking. */
    public const HELD = '2160';

    public const DUE = '1100';

    public const INCOME = '4955';

    public const KEPT = '4959';

    /** @return array{total: int, paid: int, left: int, held: int, over: int, owed: int, party_owed: ?int, rows: list<array<string, mixed>>, late: int, late_days: int, next: ?array<string, mixed>, state: string} as ofMany */
    public static function of(TravelBooking $booking): array
    {
        return self::ofMany([$booking])[(string) $booking->getKey()];
    }

    /**
     * How the money of bookings stands, always from the ledger, with a few
     * queries for a whole page. In paisa:
     *
     *     total   what the booking costs (0 once it is cancelled)
     *     held    2160 now: paid ahead and not yet income or given back
     *     owed    1100 now, after the journey became income
     *     paid    what came in and still counts
     *     left    what is still to come
     *     over    held, but not needed: goes back to the customer
     *     state   waiting, cancelled, paid, late, ahead (paid more than was due by now), ok
     *
     * @param  iterable<TravelBooking>  $bookings  of one business
     * @return array<string, array<string, mixed>> by booking id
     */
    public static function ofMany(iterable $bookings): array
    {
        $bookings = collect($bookings);

        if ($bookings->isEmpty()) {
            return [];
        }

        $businessId = (string) $bookings->first()->business_id;
        $missing = $bookings->reject(fn (TravelBooking $b) => $b->relationLoaded('dues'));
        $missing->isEmpty() || (new Collection($missing->all()))->load('dues');
        $books = self::books($businessId, $bookings->map(fn (TravelBooking $b) => (string) $b->operation_id)->all());
        // A customer may also pay what is owed on the page of collections: then the account of the customer says so.
        $income = $bookings->filter(fn (TravelBooking $b) => $b->isIncome());
        $parties = $income->isEmpty() ? [] : SalesBook::receivables($businessId, $income->pluck('party_id')->map(fn ($id) => (string) $id)->unique()->values()->all());
        $today = BookingSettings::today();
        $out = [];

        foreach ($bookings as $booking) {
            $book = $books[(string) $booking->operation_id] ?? [];
            $held = -($book[self::HELD] ?? 0);
            $owed = $book[self::DUE] ?? 0;
            $cancelled = $booking->state === TravelBooking::CANCELLED;
            $total = $cancelled ? 0 : $booking->total_paisa;
            $partyOwed = $booking->isIncome() ? max(0, $parties[(string) $booking->party_id] ?? 0) : null;
            $left = $booking->isIncome() ? max(0, min($owed, $partyOwed)) : max(0, $total - $held);
            $paid = $booking->isIncome() ? $total - $left + $held : $held;
            $rows = $cancelled ? [] : Dues::states($booking->dues, $paid, $today);
            $late = array_values(array_filter($rows, fn (array $r) => $r['state'] === 'late'));
            $next = collect($rows)->first(fn (array $r) => $r['left'] > 0);
            $due = array_sum(array_map(fn (array $r) => $r['due_on'] <= $today ? $r['paisa'] : 0, $rows));
            $out[(string) $booking->getKey()] = [
                'total' => $total, 'paid' => $paid, 'left' => $left, 'held' => $held, 'over' => $booking->isIncome() || $cancelled ? $held : max(0, $held - $total), 'owed' => $owed, 'party_owed' => $partyOwed,
                'rows' => $rows, 'late' => (int) array_sum(array_column($late, 'left')), 'late_days' => $late === [] ? 0 : (int) CarbonImmutable::parse($late[0]['due_on'])->diffInDays($today), 'next' => $next,
                'state' => match (true) {
                    $cancelled, $booking->state === TravelBooking::WAITING => $booking->state,
                    $left <= 0 => 'paid',
                    $late !== [] => 'late',
                    $paid > $due => 'ahead',
                    default => 'ok',
                },
            ];
        }

        return $out;
    }

    /** Money comes in, any size up to what is still to come; the oldest instalment is paid first. @throws BookingException */
    public static function receive(TravelBooking $booking, int $amount, string $accountId, string $day, string $key, string $userId, ?string $note = null): Voucher
    {
        return self::once($booking, 'travel_receipt', $key, function (TravelBooking $row, Business $business) use ($amount, $accountId, $day, $key, $userId, $note) {
            if ($row->state === TravelBooking::WAITING) {
                throw new BookingException('money_waiting');
            }

            self::state($row, ...TravelBooking::SEATED);
            $left = self::of($row)['left'];

            if ($amount <= 0 || $amount > $left) {
                throw new BookingException($left <= 0 ? 'nothing_due' : 'receive_more', ['amount' => Money::show($left)], 'amount');
            }

            SystemAccounts::ensure($business, self::HELD);

            return self::write($business, $row, 'travel_receipt', $day, [self::payment($accountId, $amount)], $key, $userId, $note, ['to' => $row->isIncome() ? self::DUE : self::HELD]);
        });
    }

    /**
     * Money that is held and not needed goes back: of a cancelled booking,
     * or what was paid beyond the new sum. What the agency keeps by
     * agreement is typed by a person, with a reason, and only for a
     * cancelled booking.
     *
     * @throws BookingException refund_more, keep_reason, keep_cancelled
     */
    public static function giveBack(TravelBooking $booking, int $back, int $keep, ?string $accountId, string $day, string $key, string $userId, ?string $reason = null): Voucher
    {
        return self::once($booking, 'travel_refund', $key, function (TravelBooking $row, Business $business) use ($back, $keep, $accountId, $day, $key, $userId, $reason) {
            $over = self::of($row)['over'];
            $reason = trim((string) $reason);

            if ($back < 0 || $keep < 0 || $back + $keep <= 0) {
                throw new BookingException('amount', [], 'back');
            }
            if ($back + $keep > $over) {
                throw new BookingException('refund_more', ['amount' => Money::show(max(0, $over))], $keep > $over ? 'keep' : 'back');
            }
            if ($keep > 0 && $row->state !== TravelBooking::CANCELLED) {
                throw new BookingException('keep_cancelled', [], 'keep');
            }
            if ($keep > 0 && mb_strlen($reason) < 3) {
                throw new BookingException('keep_reason', [], 'reason');
            }

            $lines = [self::line($business, self::HELD, 'debit', $back + $keep)];
            $keep > 0 && $lines[] = self::line($business, self::KEPT, 'credit', $keep, $reason);
            $back > 0 && $lines[] = self::payment((string) $accountId, $back);

            return self::write($business, $row, 'travel_refund', $day, $lines, $key, $userId, $reason);
        });
    }

    /**
     * The journeys of a group that left are income: one voucher for each
     * booking that has none, none twice.
     *
     * @return int how many were written now
     *
     * @throws BookingException not_left
     */
    public static function income(TravelGroup $group, string $userId): int
    {
        return DB::transaction(function () use ($group, $userId) {
            $row = Groups::lock($group);

            if (! in_array($row->state, [TravelGroup::TRAVELLING, TravelGroup::COMPLETED], true)) {
                throw new BookingException('not_left');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $n = 0;

            foreach (TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $row->getKey())->where('state', TravelBooking::COMPLETED)->whereNull('income_voucher_id')->where('total_paisa', '>', 0)->orderBy('id')->get() as $booking) {
                $n += self::incomeOf($business, $row, $booking, $userId) === null ? 0 : 1;
            }

            return $n;
        });
    }

    /** Set back: the group did not leave after all. @return int how many were taken back @throws BookingException|\App\Modules\Vouchers\Support\VoucherException */
    public static function incomeBack(TravelGroup $group, string $reason, string $userId): int
    {
        return DB::transaction(function () use ($group, $reason, $userId) {
            $bookings = TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->whereNotNull('income_voucher_id')->with('income')->orderBy('id')->get();
            $bookings->each(fn (TravelBooking $b) => Vouchers::reverse($b->income, $reason, $userId));

            return $bookings->count();
        });
    }

    /** Bookings of a group that travelled and are not income yet. */
    public static function notIncome(TravelGroup $group): int
    {
        return TravelBooking::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->where('state', TravelBooking::COMPLETED)->whereNull('income_voucher_id')->where('total_paisa', '>', 0)->count();
    }

    /** Every voucher of this booking, reversed ones too. @return Builder<Voucher> */
    public static function all(TravelBooking $booking): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $booking->business_id)->whereIn('voucher_type', self::TYPES)
            ->whereIn('journal_entry_id', DB::table('ledger_lines')->where('business_id', $booking->business_id)->where('operation_id', $booking->operation_id)->select('entry_id'));
    }

    /** @return Builder<Voucher> those that stand */
    public static function live(TravelBooking $booking): Builder
    {
        return self::all($booking)->where('status', Voucher::POSTED);
    }

    /** The booking a voucher belongs to. */
    public static function bookingOf(Voucher $voucher): ?TravelBooking
    {
        $id = in_array($voucher->voucher_type, self::TYPES, true) ? (((array) $voucher->meta)['travel_booking_id'] ?? null) : null;

        return is_string($id) && Str::isUuid($id) ? TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->find($id) : null;
    }

    // ------------------------------------------------------------------ steps

    private static function incomeOf(Business $business, TravelGroup $group, TravelBooking $booking, string $userId): ?Voucher
    {
        $row = Bookings::lock($booking);

        if ($row->isIncome() || $row->state !== TravelBooking::COMPLETED || $row->total_paisa <= 0) {
            return null;
        }

        $held = min(max(0, self::of($row)['held']), $row->total_paisa);
        $lines = [];
        $held > 0 && $lines[] = self::line($business, self::HELD, 'debit', $held);
        $held < $row->total_paisa && $lines[] = self::line($business, self::DUE, 'debit', $row->total_paisa - $held);
        $lines[] = self::line($business, self::INCOME, 'credit', $row->total_paisa, $group->name);
        // The day of departure; not before money that came in after it was used up.
        $last = (string) self::live($row)->max('voucher_date');
        $day = min(BookingSettings::today(), max($group->departs_on->toDateString(), substr($last, 0, 10)));

        // Books that are closed up to a day: then today.
        if (filled($closed = $business->getAttribute('lock_date')) && $day <= CarbonImmutable::parse($closed)->toDateString()) {
            $day = BookingSettings::today();
        }

        $voucher = self::write($business, $row, 'travel_income', $day, $lines, null, $userId, $group->name);
        $row->forceFill(['income_voucher_id' => $voucher->getKey()])->save();
        DueSchedule::sync($row);

        return $voucher;
    }

    /** Under the lock of the booking: the voucher of this form when it is there, or a new one. @param \Closure(TravelBooking, Business): Voucher $do */
    private static function once(TravelBooking $booking, string $type, string $key, \Closure $do): Voucher
    {
        $key = Bookings::key($key);

        return DB::transaction(function () use ($booking, $type, $key, $do) {
            $row = Bookings::lock($booking);
            $before = Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', $key)->first();

            if ($before !== null) {
                return $before->voucher_type === $type && self::bookingOf($before)?->is($row) ? $before : throw new BookingException('form');
            }

            $voucher = $do($row, Business::query()->findOrFail($row->business_id));
            DueSchedule::sync($row);

            return $voucher;
        });
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $meta */
    private static function write(Business $business, TravelBooking $row, string $type, string $day, array $lines, ?string $key, string $userId, ?string $note, array $meta = []): Voucher
    {
        return Vouchers::create($business, $type, [
            'voucher_date' => $day, 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->group->operation_id, 'client_uuid' => $key,
            'notes' => mb_substr(implode(', ', array_filter([$row->number(), $row->party->name, trim((string) $note)])), 0, 200), 'meta' => ['travel_booking_id' => (string) $row->getKey()] + $meta,
        ], $lines, $userId);
    }

    /** @return array<string, mixed> */
    private static function payment(string $accountId, int $amount): array
    {
        if ($accountId === '') {
            throw new BookingException('account', [], 'account');
        }

        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $amount];
    }

    /** @return array<string, mixed> */
    private static function line(Business $business, string $code, string $side, int $amount, ?string $words = null): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'side' => $side, 'amount_paisa' => $amount, 'description' => blank($words) ? null : mb_substr((string) $words, 0, 190)];
    }

    private static function state(TravelBooking $row, string ...$states): void
    {
        if (! in_array($row->state, $states, true)) {
            throw new BookingException('state', ['state' => $row->stateLabel()]);
        }
    }

    /** Debit less credit by operation and account. @param list<string> $ids @return array<string, array<string, int>> */
    private static function books(string $businessId, array $ids): array
    {
        $out = [];

        foreach (DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $ids)->whereIn('a.code', [self::HELD, self::DUE])
            ->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, COALESCE(SUM(l.debit), 0) - COALESCE(SUM(l.credit), 0) AS net')->get() as $line) {
            $out[(string) $line->operation_id][(string) $line->code] = (int) $line->net;
        }

        return $out;
    }
}
