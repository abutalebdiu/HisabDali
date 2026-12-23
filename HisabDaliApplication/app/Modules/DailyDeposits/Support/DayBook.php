<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M38.01 The days: one row for each vehicle and shift that has a driver on
 * that day, and the voucher of what that driver owes for it.
 *
 *     DayBook::open($business, '2026-12-23');   // the morning job, and the list of the day
 *
 * open() brings the rows in line with the duties and the targets, as often
 * as it is called: a new duty makes a row and (fixed target) its due, a
 * substitute takes the due over, a target changed from that day corrects
 * it, a duty that is gone takes it away. It leaves alone what a person
 * decided (did not run, another amount) and a day on which money came in,
 * but for the amount of the same driver's due.
 *
 * A due of which part was let off or given up (M38.04) is left as it is by
 * open(), and by hand only after that is taken back (DailyKeeper).
 *
 * Only days that can still be written are touched (DailySettings), so an old
 * or closed day never moves. Everything here and in Deposits and Targets
 * first locks the row of the business: the job, the page and two people at
 * once come one after the other, and the unique index is the last guard.
 *
 * The only writer of daily_deposit_days. Added by hand (batch 21).
 */
final class DayBook
{
    /** @return int rows that could not be brought in line (written in the log) */
    public static function open(Business $business, string $day): int
    {
        if (in_array($business->status, ['suspended', 'closed'], true) || ! DailySettings::isOpen($business, $day) || self::changes($business, $day) === []) {
            return 0;
        }
        // No new entries for a business whose fee is long overdue (M32.06), as with recurring bills.
        if (Subscriptions::limited($business)) {
            return 0;
        }

        return DB::transaction(function () use ($business, $day) {
            $business = self::lock($business);

            // The books may have been closed, or the other one was first.
            if (! DailySettings::isOpen($business, $day)) {
                return 0;
            }

            $failed = 0;

            foreach (self::changes($business, $day) as [$row, $wanted]) {
                try {
                    DB::transaction(fn () => $wanted === null ? self::drop($business, $row) : self::put($business, $day, $row, $wanted));
                } catch (Throwable $e) {
                    $failed++;
                    Log::warning('daily_deposits.day failed', ['business_id' => (string) $business->getKey(), 'day' => $day, 'asset_id' => $wanted['asset_id'] ?? $row?->asset_id, 'error' => $e->getMessage()]);
                }
            }

            return $failed;
        });
    }

    /** The vehicle stood that day: nothing is due. @throws DailyException */
    public static function stood(Business $business, DailyDay $row, string $reason, ?string $note, ?string $userId, ?string $late = null): DailyDay
    {
        return self::byHand($business, $row, 'stood', $late, $userId, function (Business $business, DailyDay $row) use ($reason, $note, $userId) {
            // Money of a variable target is income of that day already.
            if ($row->mode === DailyDay::VARIABLE && self::hasMoney($row)) {
                throw new DailyException('stood_has_money', [], 'reason');
            }

            self::takeBack($row, __('daily_deposits.auto.stood', ['reason' => __('daily_deposits.stood_reasons.'.$reason, [], 'bn')], 'bn'), $userId);
            $row->forceFill(['state' => DailyDay::STOOD, 'by_hand' => true, 'reason' => $reason, 'note' => $note, 'changed_by' => $userId])->save();
            self::log($business, $row, 'stood', ['reason' => $reason]);
        });
    }

    /** Another amount for this one day (half a day, a long trip). @throws DailyException */
    public static function change(Business $business, DailyDay $row, int $amount, ?string $note, ?string $userId, ?string $late = null): DailyDay
    {
        return self::byHand($business, $row, 'changed', $late, $userId, function (Business $business, DailyDay $row) use ($amount, $note, $userId) {
            if ($row->mode === DailyDay::VARIABLE) {
                throw new DailyException('variable_amount', [], 'amount');
            }

            if ($amount <= 0) {
                throw new DailyException('amount', [], 'amount');
            }

            $old = $row->due();

            if ($old !== $amount) {
                self::takeBack($row, __('daily_deposits.auto.changed', [], 'bn'), $userId);
                self::post($business, $row, $amount, $userId);
            }

            $row->forceFill(['state' => DailyDay::RAN, 'by_hand' => true, 'reason' => null, 'note' => $note, 'changed_by' => $userId])->save();
            self::log($business, $row, 'changed', ['old' => Money::toTaka($old), 'new' => Money::toTaka($amount)]);
        });
    }

    /** Back to what the duty and the target say. @throws DailyException */
    public static function again(Business $business, DailyDay $row, ?string $userId, ?string $late = null): DailyDay
    {
        return self::byHand($business, $row, 'again', $late, $userId, function (Business $business, DailyDay $row) use ($userId) {
            $wanted = self::wanted((string) $business->getKey(), $row->day->toDateString())[$row->asset_id.'|'.$row->shift] ?? null;

            // The duty is gone but the row is needed (money came in): the target it had.
            $wanted ??= array_intersect_key($row->getAttributes(), array_flip(['asset_id', 'shift', 'party_id', 'driver_id', 'duty_id', 'schedule_id', 'mode'])) + ['target_paisa' => $row->target_paisa];

            // Somebody else has the vehicle by now, and the one on the row handed money in.
            if ($wanted['party_id'] !== (string) $row->party_id && self::hasMoney($row)) {
                throw new DailyException('other_driver', [], 'day');
            }

            self::put($business, $row->day->toDateString(), $row, $wanted, force: true, userId: $userId);
            self::log($business, $row, 'again', []);
        });
    }

    /** The row of the business, locked: the first lock of everything that writes here. */
    public static function lock(Business $business): Business
    {
        return Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * The morning job: today, and days before it that can still be written
     * (the server was off, a duty was corrected). One business that fails
     * does not hold up the others.
     *
     * @return array{businesses: int, failed: int}
     */
    public static function run(): array
    {
        $done = ['businesses' => 0, 'failed' => 0];

        Business::query()->whereNotIn('status', ['suspended', 'closed'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'businesses.id')->where('module', 'M38')->where('enabled', true))
            ->orderBy('id')->chunkById(100, function ($businesses) use (&$done) {
                foreach ($businesses as $business) {
                    try {
                        for ($day = DailySettings::firstOpenDay($business); $day <= DailySettings::today(); $day = CarbonImmutable::parse($day)->addDay()->toDateString()) {
                            $done['failed'] += self::open($business, $day);
                        }

                        $done['businesses']++;
                    } catch (Throwable $e) {
                        report($e);
                        $done['failed']++;
                    }
                }
            });

        return $done;
    }

    // ------------------------------------------------------------- comparing

    /**
     * What the duties and the targets say about a day: "asset|shift" => values of the row.
     *
     * @return array<string, array{asset_id: string, shift: string, party_id: string, driver_id: string, duty_id: string, schedule_id: ?string, mode: string, target_paisa: ?int}>
     */
    private static function wanted(string $businessId, string $day): array
    {
        $duties = Roster::on($businessId, $day);

        if ($duties->isEmpty()) {
            return [];
        }

        $targets = Targets::on($businessId, $day);
        $out = [];

        // A substitute counts before the one he replaces, should both be there.
        foreach ($duties->sortByDesc(fn ($d) => (int) $d->is_substitute) as $duty) {
            $key = $duty->asset_id.'|'.$duty->shift;
            $partyId = (string) $duty->driver->party_id;
            $of = $targets->filter(fn (Schedule $t) => (string) $t->asset_id === (string) $duty->asset_id && Targets::shift($t) === $duty->shift);
            // His own target; who drives in place of another owes what the other would have.
            $target = $of->firstWhere('party_id', $partyId) ?? ($duty->is_substitute ? ($of->firstWhere('party_id', $duty->replaces?->driver?->party_id) ?? $of->first()) : null);
            $mode = match (true) {
                $target === null => DailyDay::NONE,
                ! Targets::countsOn($target, $day) => DailyDay::FREE,
                default => Targets::mode($target),
            };

            $out[$key] ??= ['asset_id' => (string) $duty->asset_id, 'shift' => (string) $duty->shift, 'party_id' => $partyId, 'driver_id' => (string) $duty->driver_id, 'duty_id' => (string) $duty->getKey(),
                'schedule_id' => $target === null ? null : (string) $target->getKey(), 'mode' => $mode, 'target_paisa' => in_array($mode, [DailyDay::FIXED, DailyDay::VARIABLE], true) ? $target->amount_paisa : null];
        }

        return $out;
    }

    /** Rows of the day that are not as they should be. @return list<array{0: ?DailyDay, 1: ?array<string, mixed>}> the row (null = make it) and its values (null = take it away) */
    private static function changes(Business $business, string $day): array
    {
        $id = (string) $business->getKey();
        $wanted = self::wanted($id, $day);
        $rows = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $id)->where('day', $day)->with(['dueVoucher', 'deposits.voucher', 'letOffs.voucher'])->get()->keyBy(fn (DailyDay $r) => $r->asset_id.'|'.$r->shift);
        $out = [];
        $kept = [];

        foreach ($rows as $key => $row) {
            if (! isset($wanted[$key]) && $row->state !== DailyDay::DROPPED) {
                if (self::hasMoney($row) || $row->letOff() > 0) {
                    // Money came in, so it ran; another shift of the same hours is not due on top of it.
                    $kept[(string) $row->asset_id][] = $row->shift;
                } else {
                    $out[] = [$row, null];
                }
            }
        }

        foreach ($wanted as $key => $values) {
            $row = $rows->get($key);
            $clash = array_filter($kept[$values['asset_id']] ?? [], fn (string $shift) => $shift === 'full' || $values['shift'] === 'full');

            if ($clash !== [] && ($row === null || $row->state === DailyDay::DROPPED)) {
                continue;
            }

            if ($row === null || self::differs($row, $values)) {
                $out[] = [$row, $values];
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    private static function differs(DailyDay $row, array $values): bool
    {
        if ($row->state === DailyDay::DROPPED) {
            return true;
        }

        if ($row->letOff() > 0) {
            return false;
        }

        $other = (string) $row->party_id !== $values['party_id'];

        if (self::hasMoney($row)) {
            // Whose money it is and which account it went to stand; only his own due may still change.
            $kind = $values['mode'] === DailyDay::VARIABLE ? DailyDeposit::INCOME : DailyDeposit::DUE;

            return ! $other && ! $row->by_hand && $kind === $row->depositKind() && ($row->mode !== $values['mode'] || $row->target_paisa !== $values['target_paisa']);
        }

        return $other || (! $row->by_hand && ($row->mode !== $values['mode'] || $row->target_paisa !== $values['target_paisa'] || (string) $row->schedule_id !== (string) $values['schedule_id']));
    }

    // --------------------------------------------------------------- writing

    /** @param array<string, mixed> $values */
    private static function put(Business $business, string $day, ?DailyDay $row, array $values, bool $force = false, ?string $userId = null): void
    {
        $new = $row === null || $row->state === DailyDay::DROPPED;
        $row ??= new DailyDay;

        if ($new) {
            $row->forceFill(['business_id' => $business->getKey(), 'day' => $day, 'state' => DailyDay::RAN, 'by_hand' => false, 'reason' => null, 'note' => null, 'hand_at' => null, 'late_days' => 0, 'late_reason' => null] + $values)->save();
            self::post($business, $row, self::dueOf($values), $userId);
            self::mark($row);

            return;
        }

        $other = (string) $row->party_id !== $values['party_id'];
        $oldTarget = $row->schedule_id === null ? null : (string) $row->schedule_id;
        $due = $row->due();

        // Another driver on a day decided by hand: he takes over what was decided.
        if ($row->by_hand && ! $force) {
            $want = $due;
            $values = array_diff_key($values, array_flip(['mode', 'target_paisa']));
        } else {
            $want = self::dueOf($values);
            $row->forceFill(['state' => DailyDay::RAN, 'by_hand' => false, 'reason' => null, 'note' => null]);
            $force && $row->changed_by = $userId;
        }

        if ($other || $want !== $due) {
            self::takeBack($row, __('daily_deposits.auto.'.($other ? 'other_driver' : 'target'), [], 'bn'), $userId);
            $row->forceFill($values)->save();
            self::post($business, $row, $want, $userId);
        } else {
            $row->forceFill($values)->save();
        }

        if ($oldTarget !== null && $oldTarget !== (string) $row->schedule_id) {
            self::reopen($oldTarget, $day);
        }

        self::mark($row);
    }

    private static function drop(Business $business, DailyDay $row): void
    {
        self::takeBack($row, __('daily_deposits.auto.no_duty', [], 'bn'), null);
        $row->forceFill(['state' => DailyDay::DROPPED, 'by_hand' => false, 'reason' => null])->save();
        $row->schedule_id === null || self::reopen((string) $row->schedule_id, $row->day->toDateString());
    }

    /** @param array<string, mixed> $values */
    private static function dueOf(array $values): int
    {
        return $values['mode'] === DailyDay::FIXED ? (int) $values['target_paisa'] : 0;
    }

    private static function post(Business $business, DailyDay $row, int $amount, ?string $userId): void
    {
        if ($amount <= 0) {
            return;
        }

        $voucher = Vouchers::create($business, 'daily_due', [
            'voucher_date' => $row->day->toDateString(), 'party_id' => $row->party_id, 'asset_id' => $row->asset_id,
            'notes' => mb_substr((string) $row->party?->name.', '.Roster::label($row->asset), 0, 200),
            'meta' => ['daily_day_id' => (string) $row->getKey(), 'shift' => $row->shift],
        ], [
            ['line_kind' => 'account', 'account_id' => (string) SystemAccounts::ensure($business, DailySettings::INCOME_ACCOUNT)->getKey(), 'amount_paisa' => $amount],
        ], $userId, $userId === null ? 'system' : 'web');

        $row->forceFill(['due_voucher_id' => $voucher->getKey()])->save();
        $row->setRelation('dueVoucher', $voucher);
    }

    /** The due that stands is reversed (or was already, on the page of the voucher). */
    private static function takeBack(DailyDay $row, string $why, ?string $userId): void
    {
        $voucher = $row->due_voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->find($row->due_voucher_id);

        if ($voucher?->isPosted()) {
            Vouchers::reverse($voucher, $why, $userId);
        }

        $row->forceFill(['due_voucher_id' => null])->save();
        $row->unsetRelation('dueVoucher');
    }

    /** @param string $did stood, changed, again @param ?string $late why now, when the day is over (M38.05) @param Closure(Business, DailyDay): void $do */
    private static function byHand(Business $business, DailyDay $row, string $did, ?string $late, ?string $userId, Closure $do): DailyDay
    {
        return DB::transaction(function () use ($business, $row, $did, $late, $userId, $do) {
            $business = self::lock($business);
            $fresh = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($row->getKey())->with(['dueVoucher', 'deposits.voucher', 'party', 'asset'])->lockForUpdate()->firstOrFail();
            DailySettings::mustBeOpen($business, $fresh->day->toDateString());

            if ($fresh->state === DailyDay::DROPPED) {
                throw new DailyException('gone', [], 'day');
            }

            $late = Backdated::mark($business, $fresh->day->toDateString(), $late);
            $do($business, $fresh);
            $fresh->forceFill(['hand_at' => now(), 'changed_by' => $userId] + $late)->save();
            self::mark($fresh);
            $late['late_days'] > 0 && Backdated::log($business, $fresh, 'day', $did, $fresh->day->toDateString(), $late['late_reason']);

            return $fresh;
        });
    }

    private static function hasMoney(DailyDay $row): bool
    {
        return $row->deposits->contains(fn (DailyDeposit $d) => $d->counts());
    }

    /** The date of the schedule follows the day: done when it ran, skipped (with why) when it stood. */
    private static function mark(DailyDay $row): void
    {
        if ($row->schedule_id === null) {
            return;
        }

        $day = $row->day->toDateString();
        $stood = $row->stood();
        DB::table('schedule_occurrences')->insertOrIgnore(['id' => (string) Str::uuid(), 'business_id' => $row->business_id, 'schedule_id' => $row->schedule_id, 'due_on' => $day, 'status' => ScheduleOccurrence::PENDING, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('schedule_occurrences')->where('schedule_id', $row->schedule_id)->where('due_on', $day)->update([
            'status' => $stood ? ScheduleOccurrence::SKIPPED : ScheduleOccurrence::DONE, 'done_on' => $stood ? null : $day,
            'skip_reason' => $stood ? mb_substr(__('daily_deposits.stood_reasons.'.$row->reason, [], 'bn').($row->note ? ': '.$row->note : ''), 0, 250) : null, 'updated_at' => now(),
        ]);
    }

    private static function reopen(string $scheduleId, string $day): void
    {
        DB::table('schedule_occurrences')->where('schedule_id', $scheduleId)->where('due_on', $day)
            ->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'skip_reason' => null, 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $meta */
    private static function log(Business $business, DailyDay $row, string $what, array $meta): void
    {
        Audit::record('transport.collection.day.'.$what, $row,
            summary: __('daily_deposits.audit.'.$what, ['name' => $row->party?->name, 'vehicle' => Roster::label($row->asset), 'day' => $row->day->format('d-m-Y')], 'bn'), meta: $meta + ['day' => $row->day->toDateString()], business: $business);
    }
}
