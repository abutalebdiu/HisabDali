<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Modules\AssetCare\Support\Holders;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Hr\Support\Employees;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Models\StaffLeavingLine;
use App\Modules\StaffMoney\Models\StaffPayment;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Modules\StaffMoney\Support\StaffMoneyNotices;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M79.11 The only writer of staff_leavings and their lines.
 *
 *  - open(): a draft for somebody who leaves or has left. When the last day
 *    is not in the future the employee is marked as left with it (Hr);
 *  - terms(), work(), change(), add(), remove(): the draft; every change
 *    makes it a draft again. What a person decided stays when it is worked
 *    out again, beside what the software says now;
 *  - check(), then approve(): worked out once more, and when anything moved
 *    since it was looked at nothing is approved. Then the figures stay and
 *    the books are written (LeavingPosting);
 *  - reverse(): with a reason, only while nothing of it was paid.
 *
 * The money itself is paid by StaffPayments (2020), in one or more parts.
 * Locks in the order of StaffHold: business, party, employee, then the
 * settlement; a salary sheet holds the same employee when it is approved,
 * so a month is never paid twice. The change log says who did what, never
 * an amount. Added by hand (batch 26).
 */
final class Settlements
{
    /** Warnings that have to be ticked as seen before an approval, beside those of a salary sheet (PayRuns::LOOK). */
    public const LOOK = ['no_wage', 'wage_part', 'days_unknown', 'notice_unknown', 'things_out', 'fund_bank', 'short'];

    // ------------------------------------------------------------------ for Payroll and StaffMoney

    /** Whose salary of a month an approved settlement has paid (or decided). @return list<string> employee ids */
    public static function paidHere(Business $business, string $month): array
    {
        return DB::table('staff_leaving_lines as l')->join('staff_leavings as s', 's.id', '=', 'l.staff_leaving_id')->where('l.business_id', $business->getKey())->where('l.slot', 'wages:'.$month)->where('l.included', true)
            ->where('s.state', StaffLeaving::APPROVED)->pluck('s.employee_id')->map(fn ($id) => (string) $id)->all();
    }

    /** The months of one employee that approved settlements have paid. @return list<string> */
    public static function monthsPaid(Employee $employee): array
    {
        return DB::table('staff_leaving_lines as l')->join('staff_leavings as s', 's.id', '=', 'l.staff_leaving_id')->where('s.employee_id', $employee->getKey())->where('l.key', 'wages')->where('l.included', true)
            ->where('s.state', StaffLeaving::APPROVED)->pluck('l.slot')->map(fn ($slot) => substr((string) $slot, 6))->all();
    }

    /** "Final settlement FS-0001", or null. */
    public static function label(string $id): ?string
    {
        $number = DB::table('staff_leavings')->where('id', $id)->value('number');

        return $number === null ? null : (string) __('staff_leaving.label', ['number' => Display::digits((string) $number)]);
    }

    // ------------------------------------------------------------------ the draft

    /**
     * @param  array{why: string, last_day: ?string, notice_on: ?string, job_kind: string, note: ?string, key: string}  $data
     *
     * @throws LeavingException own, already, last_day_ahead, last_day_early, notice_late
     * @throws \App\Modules\Hr\Support\HrException from marking the employee as left
     */
    public static function open(Employee $employee, array $data, string $userId): StaffLeaving
    {
        try {
            return DB::transaction(function () use ($employee, $data, $userId) {
                $business = Business::query()->whereKey($employee->business_id)->lockForUpdate()->firstOrFail();
                $have = StaffLeaving::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['key'])->first();

                // The same press again.
                if ($have !== null) {
                    return $have;
                }

                $person = StaffHold::people($business, [(string) $employee->getKey()])->sole();
                self::notOwn($person, $userId);
                $last = $person->isLeft() ? $person->left_on->toDateString() : (string) $data['last_day'];
                self::mustFit($person, $last, $data['notice_on'], Proposal::serviceFrom($person));
                self::notTwice($person, $last);
                $row = new StaffLeaving;
                $row->forceFill([
                    'business_id' => $business->getKey(), 'employee_id' => $person->getKey(), 'party_id' => $person->party_id, 'number' => StaffHold::nextNumber($business, 'staff_leavings', (string) LeavingSettings::get('number_prefix')),
                    'why' => $data['why'], 'job_kind' => $data['job_kind'], 'service_from' => Proposal::serviceFrom($person), 'last_day' => $last, 'notice_on' => $data['notice_on'], 'note' => $data['note'],
                    'name' => mb_substr($person->displayName(), 0, 100), 'post' => $person->post?->name, 'form_key' => $data['key'], 'created_by' => $userId,
                ]);

                if (! $person->isLeft() && $last <= Employees::today()) {
                    self::markLeft($person, $row, $userId);
                }

                $row->save();
                $row->setRelation('employee', $person);
                self::workOut($business, $row);
                self::audit($row, 'opened');

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new LeavingException('already', ['name' => $employee->displayName(), 'number' => ''], 'employee_id');
        }
    }

    /**
     * Why, the days and the kind of job are put right.
     *
     * @param  array{why: string, last_day: ?string, notice_on: ?string, job_kind: string, service_from: string, note: ?string}  $data
     *
     * @throws LeavingException state, own, last_day_ahead, last_day_early, notice_late
     * @throws \App\Modules\Hr\Support\HrException
     */
    public static function terms(StaffLeaving $leaving, array $data, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row, Business $business) use ($data, $userId) {
            self::mustBeOpen($row);
            $person = $row->employee;
            self::notOwn($person, $userId);
            $last = $person->isLeft() ? $person->left_on->toDateString() : (string) $data['last_day'];
            self::mustFit($person, $last, $data['notice_on'], (string) $data['service_from']);
            $last === $row->last_day->toDateString() || self::notTwice($person, $last, $row);
            $row->forceFill(['why' => $data['why'], 'job_kind' => $data['job_kind'], 'service_from' => $data['service_from'], 'last_day' => $last, 'notice_on' => $data['notice_on'], 'note' => $data['note']]);
            $changed = array_values(array_intersect(['why', 'job_kind', 'service_from', 'last_day', 'notice_on'], array_keys($row->getDirty())));

            if (! $person->isLeft() && $last <= Employees::today()) {
                self::markLeft($person, $row, $userId);
            }

            self::toDraft($row);
            self::workOut($business, $row);
            self::audit($row, 'terms', ['parts' => $changed]);
        }, writes: true);
    }

    /** Work everything out again from what is written now. @throws LeavingException state */
    public static function work(StaffLeaving $leaving): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row, Business $business) {
            self::mustBeOpen($row);
            self::toDraft($row);
            self::workOut($business, $row);
        });
    }

    /**
     * A sum is changed, left out or taken in. The same as the software says
     * needs no reason.
     *
     * @throws LeavingException state, own, reason_needed, advance_most, fund_range, not_both, line_gone
     */
    public static function change(StaffLeaving $leaving, string $lineId, int $amount, bool $included, ?string $reason, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row, Business $business) use ($lineId, $amount, $included, $reason, $userId) {
            self::mustBeOpen($row);
            self::notOwn($row->employee, $userId);
            $line = $row->lines()->whereKey($lineId)->lockForUpdate()->first() ?? throw new LeavingException('line_gone');
            // The names of the form's fields are those of this one line.
            [$amountField, $reasonField] = ['amount', 'reason'];
            $same = ! $line->isOwn() && $line->proposed_paisa === $amount && $line->proposed_in === $included;

            if (! $same && blank($reason)) {
                throw new LeavingException('reason_needed', [], $reasonField);
            }

            if ($line->key === 'advance' && $amount > (int) $line->proposed_paisa) {
                throw new LeavingException('advance_most', ['most' => Money::show((int) $line->proposed_paisa)], $amountField);
            }

            if ($line->key === 'fund' && $included && ($amount < (int) $line->how['own'] || $amount > (int) $line->how['own'] + (int) $line->how['has'])) {
                throw new LeavingException('fund_range', ['least' => Money::show((int) $line->how['own']), 'most' => Money::show((int) $line->how['own'] + (int) $line->how['has'])], $amountField);
            }

            $other = ['compensation' => 'gratuity', 'gratuity' => 'compensation'][$line->key] ?? null;

            if ($included && $other !== null && $row->lines()->where('key', $other)->where('included', true)->exists()) {
                throw new LeavingException('not_both', [], 'included');
            }

            $line->forceFill(['amount_paisa' => $amount, 'included' => $included, 'by_hand' => ! $same, 'reason' => $same ? null : $reason, 'changed_by' => $userId])->save();
            self::toDraft($row);
            self::sums($row);
            self::audit($row, 'changed', array_filter(['line' => $line->key, 'reason' => $line->reason]));
        });
    }

    /** One more sum by hand, with what it is for. @throws LeavingException state, own, too_many */
    public static function add(StaffLeaving $leaving, string $key, int $amount, string $name, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row) use ($key, $amount, $name, $userId) {
            self::mustBeOpen($row);
            self::notOwn($row->employee, $userId);

            if ($row->lines()->where('slot', 'like', 'hand:%')->count() >= (int) LeavingSettings::get('hand_max')) {
                throw new LeavingException('too_many', ['most' => Display::number((int) LeavingSettings::get('hand_max'))], 'new_amount');
            }

            $sort = ['overtime' => 30, 'commission' => 31, 'bonus' => 32, 'more' => 65, 'thing' => 75, 'less' => 76][$key];
            (new StaffLeavingLine)->forceFill(['business_id' => $row->business_id, 'staff_leaving_id' => $row->getKey(), 'key' => $key, 'slot' => 'hand:'.Str::uuid7(), 'side' => StaffLeavingLine::KEYS[$key], 'name' => $name, 'amount_paisa' => $amount, 'by_hand' => true, 'changed_by' => $userId, 'sort' => $sort])->save();
            self::toDraft($row);
            self::sums($row);
            self::audit($row, 'added', ['line' => $key, 'reason' => $name]);
        });
    }

    /** @throws LeavingException state, own, line_gone */
    public static function remove(StaffLeaving $leaving, string $lineId, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row) use ($lineId, $userId) {
            self::mustBeOpen($row);
            self::notOwn($row->employee, $userId);
            $line = $row->lines()->whereKey($lineId)->where('slot', 'like', 'hand:%')->first() ?? throw new LeavingException('line_gone');
            $line->delete();
            self::toDraft($row);
            self::sums($row);
            self::audit($row, 'removed', ['line' => $line->key, 'reason' => $line->name]);
        });
    }

    /** Somebody has gone through it. @throws LeavingException state, seen_other */
    public static function check(StaffLeaving $leaving, int $version, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row) use ($version, $userId) {
            $row->state === StaffLeaving::DRAFT || throw new LeavingException('state', ['state' => self::stateWord($row)]);
            self::sameAsSeen($row, $version);
            $row->forceFill(['state' => StaffLeaving::CHECKED, 'checked_by' => $userId, 'checked_at' => now()])->save();
            self::audit($row, 'checked');
        });
    }

    /** A draft that is not wanted goes; nothing of it was in the books. The last day stays written on the employee. @throws LeavingException state */
    public static function drop(StaffLeaving $leaving): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row) {
            self::mustBeOpen($row);
            $row->forceFill(['state' => StaffLeaving::DROPPED])->save();
            self::audit($row, 'dropped');
        });
    }

    // ------------------------------------------------------------------ approval

    /** The same person may approve what they checked only when nobody else could (or the business said so). */
    public static function needsOther(Business $business, StaffLeaving $row, string $userId): bool
    {
        if (! LeavingSettings::of($business)['two_people'] || (string) $row->checked_by !== $userId) {
            return false;
        }

        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('user_id')->where('user_id', '<>', $userId)->with('role')->get()
            ->contains(fn (Membership $m) => $m->role?->key === Role::OWNER || in_array('hr.leaving.approve', $m->role?->permissionKeys() ?? [], true));
    }

    /**
     * @param  string  $day  the day it stands on in the books, from the last day to today
     *
     * @throws LeavingException state, seen_other, other_person, own, not_left, moved, look_first, entry_day
     * @throws \App\Modules\Ledger\Support\PostingException
     */
    public static function approve(StaffLeaving $leaving, int $version, bool $looked, string $day, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row, Business $business) use ($version, $looked, $day, $userId) {
            $row->state === StaffLeaving::CHECKED || throw new LeavingException('state', ['state' => self::stateWord($row)]);
            self::sameAsSeen($row, $version);
            self::notOwn($row->employee, $userId);

            if (self::needsOther($business, $row, $userId)) {
                throw new LeavingException('other_person');
            }

            if (! $row->employee->isLeft() || $row->employee->left_on->toDateString() !== $row->last_day->toDateString()) {
                throw new LeavingException('not_left', ['name' => $row->employee->displayName(), 'day' => Display::date($row->last_day)]);
            }

            if ($day < $row->last_day->toDateString() || $day > Employees::today()) {
                throw new LeavingException('entry_day', ['from' => Display::date($row->last_day)], 'day');
            }

            $lines = $row->lines()->get();

            $now = Proposal::work($business, $row, $row->employee);

            if (! self::isSame($lines, $now['lines'])) {
                throw new LeavingException('moved');
            }

            if (! $looked && self::look($row, $lines) !== []) {
                throw new LeavingException('look_first', [], 'looked');
            }

            $row->owed_before_paisa = StaffBook::owedTo($row->employee);
            // Set aside since the draft was made: it changes no sum, only which account it comes from.
            $row->facts = array_replace($row->facts, ['set_aside' => $now['facts']['set_aside']]);
            LeavingPosting::post($business, $row, $lines->where('included', true)->values(), $day, $userId);
            $row->forceFill(['state' => StaffLeaving::APPROVED, 'approved_by' => $userId, 'approved_at' => now(), 'entry_date' => $day, 'name' => mb_substr($row->employee->displayName(), 0, 100), 'post' => $row->employee->post?->name])->save();
            self::audit($row, 'approved', ['looked' => $looked, 'checked_by' => (string) $row->checked_by]);
        });
    }

    /**
     * Only while nothing of it was paid: then the books, the advances and the
     * fund are as before, and a new one can be made.
     *
     * @throws LeavingException state, own, paid
     * @throws \App\Modules\Ledger\Support\PostingException
     */
    public static function reverse(StaffLeaving $leaving, string $reason, string $userId): StaffLeaving
    {
        return self::under($leaving, function (StaffLeaving $row, Business $business) use ($reason, $userId) {
            $row->isApproved() || throw new LeavingException('state', ['state' => self::stateWord($row)]);
            self::notOwn($row->employee, $userId);

            // Less on the books than this one gave (or took) means that money has moved since.
            if (self::paid([$row])[(string) $row->getKey()] > 0 || StaffBook::owedTo($row->employee) < min($row->net_paisa, $row->net_paisa + $row->owed_before_paisa) || ($row->short_paisa > 0 && StaffBook::outOf($row->employee) < $row->short_paisa)) {
                throw new LeavingException('paid', ['name' => $row->employee->displayName()], 'reason');
            }

            LeavingPosting::reverse($business, $row, $reason, $userId);
            $row->forceFill(['state' => StaffLeaving::REVERSED, 'reversed_by' => $userId, 'reversed_at' => now(), 'reverse_reason' => $reason])->save();
            self::audit($row, 'reversed', ['reason' => $reason]);
        });
    }

    // ------------------------------------------------------------------ reading

    /**
     * What was paid of approved settlements. Payments since the approval
     * count for older salary first, then for the settlement; when nothing is
     * owed any more all of it was paid.
     *
     * @param  iterable<StaffLeaving>  $rows
     * @return array<string, int> settlement id => paisa
     */
    public static function paid(iterable $rows): array
    {
        $rows = collect($rows)->values();
        $out = $rows->mapWithKeys(fn (StaffLeaving $r) => [(string) $r->getKey() => 0])->all();
        $rows = $rows->filter(fn (StaffLeaving $r) => $r->isApproved());

        if ($rows->isEmpty()) {
            return $out;
        }

        $owed = StaffBook::owed((string) $rows->first()->business_id, $rows->map(fn (StaffLeaving $r) => (string) $r->party_id)->unique()->values()->all());
        $payments = StaffPayment::query()->withoutGlobalScope('business')->whereIn('employee_id', $rows->pluck('employee_id')->unique()->all())->where('state', StaffPayment::DONE)->get(['employee_id', 'amount_paisa', 'created_at'])->groupBy(fn (StaffPayment $p) => (string) $p->employee_id);

        foreach ($rows as $row) {
            $due = self::toPay($row);
            $given = (int) ($payments[(string) $row->employee_id] ?? collect())->filter(fn (StaffPayment $p) => $p->created_at->gte($row->approved_at))->sum('amount_paisa');
            $out[(string) $row->getKey()] = ($owed[(string) $row->party_id] ?? 0) <= 0 ? $due : max(0, min($due, $given - max(0, $row->owed_before_paisa)));
        }

        return $out;
    }

    /** What is to be paid of it: less when too much salary had been paid before. */
    public static function toPay(StaffLeaving $row): int
    {
        return max(0, $row->net_paisa + min(0, $row->owed_before_paisa));
    }

    /** What still has to be looked at. @param Collection<int, StaffLeavingLine>|null $lines @return list<array<string, mixed>> */
    public static function look(StaffLeaving $row, ?Collection $lines = null): array
    {
        return array_values(array_filter(self::warnings($row, $lines ?? $row->lines), fn (array $w) => in_array($w['key'], [...self::LOOK, ...PayRuns::LOOK], true)));
    }

    /** Everything worth saying about a draft. @param Collection<int, StaffLeavingLine> $lines @return list<array<string, mixed>> */
    public static function warnings(StaffLeaving $row, Collection $lines): array
    {
        $out = (array) ($row->facts['warnings'] ?? []);

        foreach ($lines->where('key', 'wages')->where('included', true) as $line) {
            array_push($out, ...array_map(fn (array $w) => $w + ['month' => $line->how['month']], (array) ($line->how['warnings'] ?? [])));
        }

        $things = self::things($row)->count();
        $things > 0 && $out[] = ['key' => 'things_out', 'count' => $things];
        $row->short_paisa > 0 && $out[] = ['key' => 'short', 'paisa' => $row->short_paisa];

        return $out;
    }

    /** What of the business is still with the person (M33.04). @return Collection<int, \App\Modules\AssetCare\Models\AssetAssignment> */
    public static function things(StaffLeaving $row): Collection
    {
        return Holders::heldBy((string) $row->business_id, (string) $row->party_id, $row->employee?->membership_id === null ? null : (string) $row->employee->membership_id);
    }

    /** The last day for paying: so many working days after the last day of work. */
    public static function payBy(Business $business, string $lastDay): string
    {
        $day = Carbon::parse($lastDay);
        $off = AttendanceBook::daysOff($business, $lastDay, $day->copy()->addDays(200)->toDateString());

        for ($n = (int) LeavingSettings::get('pay_within_days'), $i = 0; $n > 0 && $i < 200; $i++) {
            array_key_exists($day->addDay()->toDateString(), $off) || $n--;
        }

        return $day->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** The lines and sums as they are now; what a person decided stays. */
    private static function workOut(Business $business, StaffLeaving $row): void
    {
        $now = Proposal::work($business, $row, $row->employee);
        $have = $row->lines()->get()->keyBy('slot');

        foreach ($now['lines'] as $slot => $one) {
            $line = $have[$slot] ?? (new StaffLeavingLine)->forceFill(['business_id' => $business->getKey(), 'staff_leaving_id' => $row->getKey(), 'slot' => $slot, 'key' => $one['key'], 'side' => StaffLeavingLine::KEYS[$one['key']]]);
            $line->forceFill(['proposed_paisa' => $one['paisa'], 'proposed_in' => $one['in'], 'how' => $one['how'], 'sort' => $one['sort']]);
            // Never more than is out; the fund as it is now.
            $stale = $line->by_hand && (($one['key'] === 'advance' && $line->amount_paisa > (int) $one['paisa']) || ($one['key'] === 'fund' && ($line->amount_paisa < $one['how']['own'] || $line->amount_paisa > $one['how']['own'] + $one['how']['has'])));

            if (! $line->by_hand || $stale) {
                $line->forceFill(['amount_paisa' => (int) $one['paisa'], 'included' => $one['in'], 'by_hand' => false, 'reason' => null]);
            }

            $line->save();
        }

        $have->reject(fn (StaffLeavingLine $l) => $l->isOwn() || isset($now['lines'][$l->slot]))->each->delete();

        // One was chosen by hand: the other does not come in by itself.
        $pair = $row->lines()->whereIn('key', ['compensation', 'gratuity'])->where('included', true)->get();
        $pair->count() === 2 && $pair->firstWhere('by_hand', false)?->forceFill(['included' => false])->save();
        $row->forceFill(['facts' => $now['facts'], 'pay_by' => self::payBy($business, $row->last_day->toDateString())]);
        self::sums($row);
    }

    private static function sums(StaffLeaving $row): void
    {
        $lines = $row->lines()->where('included', true)->get();
        $sum = fn (string $side) => (int) $lines->where('side', $side)->sum('amount_paisa');
        $rest = $sum('earn') - $sum('cut');
        $advance = max(0, min($sum('advance'), $rest));
        $row->forceFill(['earn_paisa' => $sum('earn'), 'cut_paisa' => $sum('cut'), 'advance_paisa' => $advance, 'net_paisa' => max(0, $rest - $advance), 'short_paisa' => max(0, -$rest)])->save();
        $row->unsetRelation('lines');
    }

    /** Are the kept proposals what would be worked out now? @param Collection<int, StaffLeavingLine> $lines @param array<string, array<string, mixed>> $now */
    private static function isSame(Collection $lines, array $now): bool
    {
        $kept = $lines->reject(fn (StaffLeavingLine $l) => $l->isOwn())->mapWithKeys(fn (StaffLeavingLine $l) => [$l->slot => [$l->proposed_paisa, $l->proposed_in, $l->how]])->all();
        // Through JSON, as the database gave them back.
        $plain = fn (array $list) => PayMath::plain(json_decode((string) json_encode($list), true));

        return $plain($kept) === $plain(array_map(fn (array $one) => [$one['paisa'], $one['in'], $one['how']], $now));
    }

    /** The day and a word on the employee; why the job ended is not written there, more people read it. */
    private static function markLeft(Employee $person, StaffLeaving $row, string $userId): void
    {
        Employees::move($person, 'left', $row->last_day->toDateString(), (string) __('staff_leaving.left_note', ['number' => $row->number], 'bn'), $userId);
    }

    /** @throws LeavingException last_day_early, last_day_ahead, notice_late, service_from */
    private static function mustFit(Employee $person, string $last, ?string $noticeOn, string $serviceFrom): void
    {
        if ($last < $person->joined_on->toDateString()) {
            throw new LeavingException('last_day_early', ['day' => Display::date($person->joined_on)], 'last_day');
        }

        if ($last > Carbon::parse(Employees::today())->addDays((int) LeavingSettings::get('ahead_days'))->toDateString()) {
            throw new LeavingException('last_day_ahead', ['days' => Display::number((int) LeavingSettings::get('ahead_days'))], 'last_day');
        }

        if ($noticeOn !== null && $noticeOn > $last) {
            throw new LeavingException('notice_late', [], 'notice_on');
        }

        if ($serviceFrom > $last || $serviceFrom < $person->joined_on->toDateString()) {
            throw new LeavingException('service_from', ['day' => Display::date($person->joined_on)], 'service_from');
        }
    }

    /** @throws LeavingException already */
    private static function notTwice(Employee $person, string $last, ?StaffLeaving $except = null): void
    {
        $have = StaffLeaving::query()->withoutGlobalScope('business')->where('employee_id', $person->getKey())->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->where(fn ($q) => $q->whereIn('state', StaffLeaving::OPEN)->orWhere(fn ($w) => $w->where('state', StaffLeaving::APPROVED)->where('last_day', $last)))->first();

        if ($have !== null) {
            throw new LeavingException('already', ['name' => $person->displayName(), 'number' => Display::digits($have->number)], $except === null ? 'employee_id' : 'last_day');
        }
    }

    /** Nobody makes or decides their own unless they are the owner. @throws LeavingException own */
    public static function notOwn(Employee $employee, string $userId): void
    {
        if (StaffMoneyNotices::loginOf($employee) === $userId && (string) $employee->business->owner_id !== $userId) {
            throw new LeavingException('own');
        }
    }

    /** @throws LeavingException state */
    private static function mustBeOpen(StaffLeaving $row): void
    {
        $row->isOpen() || throw new LeavingException('state', ['state' => self::stateWord($row)]);
    }

    /** @throws LeavingException seen_other */
    private static function sameAsSeen(StaffLeaving $row, int $version): void
    {
        $row->version === $version || throw new LeavingException('seen_other');
    }

    private static function stateWord(StaffLeaving $row): string
    {
        return (string) __('staff_leaving.states.'.$row->state);
    }

    private static function toDraft(StaffLeaving $row): void
    {
        $row->forceFill(['state' => StaffLeaving::DRAFT, 'checked_by' => null, 'checked_at' => null, 'version' => $row->version + 1])->save();
    }

    /** Run on the held rows; the caller's model gets the new values. @param bool $writes the employee may be marked as left, which holds the business alone */
    private static function under(StaffLeaving $leaving, Closure $do, bool $writes = false): StaffLeaving
    {
        return DB::transaction(function () use ($leaving, $do, $writes) {
            $business = Business::query()->whereKey($leaving->business_id)->when($writes, fn ($q) => $q->lockForUpdate(), fn ($q) => $q->lock(\App\Modules\Ledger\Support\BooksLock::MODE))->firstOrFail();
            $person = StaffHold::people($business, [(string) $leaving->employee_id])->sole();
            $row = StaffLeaving::query()->withoutGlobalScope('business')->whereKey($leaving->getKey())->lockForUpdate()->firstOrFail();
            $row->setRelation('employee', $person);
            $do($row, $business);

            return $leaving->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());
        });
    }

    /** Whose and which, never how much and never why the job ended. @param array<string, mixed> $more */
    private static function audit(StaffLeaving $row, string $key, array $more = []): void
    {
        Audit::record('hr.leaving.'.$key, $row, summary: __('staff_leaving.audit.'.$key, ['number' => $row->number, 'name' => $row->employee->auditLabel()], 'bn'), meta: $more, business: (string) $row->business_id);
    }
}
