<?php

namespace App\Modules\SalonCommission\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Budgets\Support\Months as MonthDays;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\SalonCommission\Models\CommissionChange;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M42.04 The only writer of salon_commission_months, _sheets, _lines and
 * _changes.
 *
 *  - change(): more or less by hand with why, while the month is open;
 *  - close(): the figures of the month are kept as they are. Months are
 *    closed one after the other; a month before that has nothing in it is
 *    closed along. Who is not paid through Payroll gets a voucher
 *    (salon_commission: Dr 5140 / Cr 2020 by person) on the last day of the
 *    month; for the others nothing is posted here, Payroll reads the figure;
 *  - open(): the last closed month again, only while nothing of it was paid.
 *
 * Added by hand (batch 26).
 */
final class Months
{
    private const LOOK_BACK = 24;

    public static function lastClosed(Business $business): ?string
    {
        return self::closed($business)->max('month');
    }

    public static function firstClosed(Business $business): ?string
    {
        return self::closed($business)->min('month');
    }

    /** From the last day of a month on. */
    public static function mayClose(string $month): bool
    {
        return MonthDays::today()->toDateString() >= MonthDays::last($month);
    }

    /**
     * @param  int  $seen  the sum of all as it stood on the page, so that nobody closes figures they have not seen
     *
     * @throws CommissionException too_early, closed, earlier_open, moved
     */
    public static function close(Business $business, string $month, int $seen, string $userId): CommissionMonth
    {
        if (! self::mayClose($month)) {
            throw new CommissionException('too_early', ['day' => Display::date(Carbon::parse(MonthDays::last($month)))]);
        }

        return DB::transaction(function () use ($business, $month, $seen, $userId) {
            Commission::lock($business);
            $last = self::lastClosed($business);

            if ($last !== null && $month <= $last) {
                throw new CommissionException('closed', ['month' => MonthDays::label($month)]);
            }

            $begin = $last !== null ? MonthDays::add($last, 1) : substr((string) (Rules::all($business)->min('starts_on') ?? MonthDays::first($month)), 0, 7);

            for ($before = max($begin, MonthDays::add($month, -self::LOOK_BACK)); $before < $month; $before = MonthDays::add($before, 1)) {
                $sheets = Reckon::month($business, $before);

                if (array_filter($sheets, fn (array $s) => $s['total'] !== 0 || $s['changes'] !== 0 || $s['back'] !== 0 || $s['services'] + $s['goods'] !== 0) !== []) {
                    throw new CommissionException('earlier_open', ['month' => MonthDays::label($before)]);
                }

                // Nothing in it: closed along, so that the next one is the month after the last closed.
                $last === null || self::keep($business, $before, $sheets, $userId);
            }

            $sheets = Reckon::month($business, $month);

            if (array_sum(array_column($sheets, 'total')) !== $seen) {
                throw new CommissionException('moved');
            }

            return self::keep($business, $month, $sheets, $userId);
        });
    }

    /** The last closed month is open again: vouchers taken back, figures worked out anew. @throws CommissionException not_last, paid, in_salary */
    public static function open(CommissionMonth $month, string $reason, string $userId): void
    {
        DB::transaction(function () use ($month, $reason, $userId) {
            $business = Business::query()->findOrFail($month->business_id);
            Commission::lock($business);
            $row = CommissionMonth::query()->withoutGlobalScope('business')->whereKey($month->getKey())->lockForUpdate()->firstOrFail();

            if ($row->state !== CommissionMonth::CLOSED || $row->month !== self::lastClosed($business)) {
                throw new CommissionException('not_last', [], 'reason');
            }

            $sheets = $row->sheets()->with(['voucher', 'staff'])->get();
            $open = Payments::open($business, $sheets->pluck('staff_id')->map(fn ($id) => (string) $id)->all());

            foreach ($sheets as $sheet) {
                if ($sheet->by === CommissionSheet::SALARY && $sheet->employee_id !== null && Commission::inSalary((string) $sheet->employee_id, (string) $sheet->month) !== null) {
                    throw new CommissionException('in_salary', ['name' => $sheet->name], 'reason');
                }
                if ($sheet->by === CommissionSheet::HERE && $sheet->total_paisa > 0 && ($open[(string) $sheet->staff_id] ?? 0) < $sheet->total_paisa) {
                    throw new CommissionException('paid', ['name' => $sheet->name], 'reason');
                }
            }

            // First the mark: CommissionKeeper lets the vouchers go only of a month that is open.
            $row->forceFill(['state' => CommissionMonth::OPENED, 'opened_by' => $userId, 'opened_at' => now(), 'open_reason' => mb_substr($reason, 0, 250)])->save();

            foreach ($sheets as $sheet) {
                if ($sheet->voucher !== null && $sheet->voucher->status === Voucher::POSTED) {
                    Vouchers::reverse($sheet->voucher, $reason, $userId);
                }
                $sheet->delete();
            }

            Audit::record('service.salon.commission.month_opened', $row, summary: __('salon_commission.audit.month_opened', ['month' => $row->month], 'bn'), meta: ['reason' => $reason], business: $business);
            $month->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** @throws CommissionException closed, own */
    public static function change(Business $business, SalonStaff $staff, string $month, int $paisa, string $reason, string $key, string $userId): CommissionChange
    {
        return DB::transaction(function () use ($business, $staff, $month, $paisa, $reason, $key, $userId) {
            Commission::lock($business);
            $have = CommissionChange::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first();

            if ($have !== null) {
                return $have;
            }

            Commission::notOwn($business, $staff, $userId, 'amount');
            self::mustBeOpen($business, $month, 'amount');
            $row = new CommissionChange;
            $row->forceFill(['business_id' => $business->getKey(), 'month' => $month, 'staff_id' => $staff->getKey(), 'amount_paisa' => $paisa, 'reason' => $reason, 'form_key' => $key, 'created_by' => $userId])->save();
            $row->setRelation('staff', $staff);
            Audit::record('service.salon.commission.changed', $row, summary: __('salon_commission.audit.changed', ['name' => $staff->name, 'month' => $month], 'bn'), meta: ['reason' => $reason], business: $business);

            return $row;
        });
    }

    /** @throws CommissionException closed, own */
    public static function unchange(CommissionChange $change, string $userId): void
    {
        DB::transaction(function () use ($change, $userId) {
            $business = Business::query()->findOrFail($change->business_id);
            Commission::lock($business);
            $row = CommissionChange::query()->withoutGlobalScope('business')->whereKey($change->getKey())->lockForUpdate()->firstOrFail();

            if ($row->removed_at !== null) {
                return;
            }

            Commission::notOwn($business, $row->staff, $userId, 'amount');
            self::mustBeOpen($business, (string) $row->month, 'amount');
            $row->forceFill(['removed_at' => now(), 'removed_by' => $userId])->save();
            Audit::record('service.salon.commission.change_removed', $row, summary: __('salon_commission.audit.change_removed', ['name' => $row->staff->name, 'month' => $row->month], 'bn'), business: $business);
        });
    }

    // ------------------------------------------------------------------ steps

    private static function mustBeOpen(Business $business, string $month, string $field): void
    {
        $last = self::lastClosed($business);

        if ($last !== null && $month <= $last) {
            throw new CommissionException('closed', ['month' => MonthDays::label($month)], $field);
        }
    }

    /** @param array<string, array<string, mixed>> $sheets as Reckon::month() */
    private static function keep(Business $business, string $month, array $sheets, string $userId): CommissionMonth
    {
        $row = new CommissionMonth;
        $row->forceFill(['business_id' => $business->getKey(), 'month' => $month, 'state' => CommissionMonth::CLOSED, 'closed_by' => $userId])->save();
        $by = Commission::by($business, array_column($sheets, 'staff'), $month);

        foreach ($sheets as $id => $s) {
            $staff = $s['staff'];
            $sheet = new CommissionSheet;
            $sheet->forceFill([
                'business_id' => $business->getKey(), 'month_id' => $row->getKey(), 'month' => $month, 'staff_id' => $staff->getKey(), 'party_id' => $staff->party_id, 'employee_id' => $staff->employee_id, 'name' => mb_substr($staff->name, 0, 100), 'by' => $by[$id],
                'services_paisa' => $s['services'], 'goods_paisa' => $s['goods'], 'back_paisa' => $s['back'], 'changes_paisa' => $s['changes'], 'carried_paisa' => $s['carried'], 'total_paisa' => $s['total'],
            ])->save();

            foreach (array_chunk($s['lines'], 200) as $some) {
                DB::table('salon_commission_lines')->insert(array_map(fn (array $l) => [
                    'id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'sheet_id' => $sheet->getKey(), 'rules' => json_encode($l['rules'], JSON_UNESCAPED_UNICODE), 'created_at' => now(),
                ] + array_intersect_key($l, array_flip(['kind', 'salon_bill_id', 'salon_bill_line_id', 'day', 'bill_number', 'what', 'goods', 'qty', 'net_paisa', 'amount_paisa'])), $some));
            }

            if ($sheet->by === CommissionSheet::HERE && $sheet->total_paisa !== 0) {
                $sheet->forceFill(['voucher_id' => self::voucher($business, $sheet, $userId)->getKey()])->save();
            }
        }

        Audit::record('service.salon.commission.month_closed', $row, summary: __('salon_commission.audit.month_closed', ['month' => $month, 'count' => count($sheets)], 'bn'), business: $business);

        return $row;
    }

    private static function voucher(Business $business, CommissionSheet $sheet, string $userId): Voucher
    {
        return Vouchers::create($business, 'salon_commission', [
            'voucher_date' => MonthDays::last((string) $sheet->month), 'party_id' => (string) $sheet->party_id,
            // Below zero (a bill of an earlier month came back): the same accounts the other way round.
            'meta' => ['month' => $sheet->month, 'sheet_id' => (string) $sheet->getKey(), 'less' => $sheet->total_paisa < 0], 'notes' => __('salon_commission.voucher_note', ['month' => $sheet->month], 'bn'),
        ], [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, '5140')->getKey(), 'amount_paisa' => abs($sheet->total_paisa)]], $userId);
    }

    private static function closed(Business $business): Builder
    {
        return CommissionMonth::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->closed();
    }
}
