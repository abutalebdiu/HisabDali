<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\StaffFunds\Support\ProvidentFund;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Models\StaffLeavingLine;
use App\Modules\StaffMoney\Support\Advances;
use Illuminate\Support\Collection;

/**
 * M79.11 An approved settlement in the books, always through Posting, one
 * entry (rule staff_leaving.v1) with the settlement as its source, every
 * line with the person as the party:
 *
 *     Dr 5140 Salaries and wages       pay of the last days, leave, overtime, commission, bonus
 *     Dr 5988 Dues at the end of a job compensation, pay for notice, other sums
 *     Dr 2180 Gratuity set aside       all that stood there for the person
 *     Dr 5987 Gratuity                 what is given over that (Cr when more had been set aside than is given)
 *     Dr 2175 Provident fund           all that stood there; Cr 5986 the business's part that the person does not get
 *         Cr 5988                      pay for notice owed by the person, things, other sums taken off
 *         Cr 1110 Advance to staff     what is out, as far as the money reaches
 *         Cr 2020 Wages payable        the net, owed until it is paid (StaffMoney)
 *
 * What is taken off makes the cost smaller, as in a salary sheet: it is not
 * income. When more is taken off than there is, the rest is owed by the
 * person: Dr 1110. The accountant still has to confirm these accounts.
 * Added by hand (batch 26).
 */
final class LeavingPosting
{
    public const WAGES = ['wages', 'leave', 'overtime', 'commission', 'bonus'];

    /** Inside Settlements::approve(), which holds the person. @param Collection<int, StaffLeavingLine> $lines those that count */
    public static function post(Business $business, StaffLeaving $row, Collection $lines, string $day, string $userId): void
    {
        $employee = $row->employee;
        $accounts = (array) PayrollSettings::get('accounts');
        $sum = fn (array $keys) => (int) $lines->whereIn('key', $keys)->sum('amount_paisa');
        $aside = (int) ($row->facts['set_aside'] ?? 0);
        $gratuity = $sum(['gratuity']);
        $fund = $lines->firstWhere('key', 'fund');
        $all = $fund === null ? 0 : (int) $fund->how['own'] + (int) $fund->how['has'];
        $rows = [
            [$accounts['wages'], $sum(self::WAGES)],
            ['5988', $sum(['compensation', 'notice_pay', 'more'])],
            ['5988', -$sum(['notice_owed', 'thing', 'less'])],
            ['2180', $aside],
            ['5987', $gratuity - $aside],
            ['2175', $all],
            ['5986', -($all - (int) $fund?->amount_paisa)],
            [$accounts['advance'], $row->short_paisa - $row->advance_paisa],
            [$accounts['payable'], -$row->net_paisa],
        ];
        $rows = array_values(array_filter($rows, fn (array $r) => $r[1] !== 0));

        if ($rows !== []) {
            foreach (array_intersect(array_column($rows, 0), ['2175', '2180', '5986', '5987', '5988']) as $code) {
                SystemAccounts::ensure($business, $code);
            }

            Posting::post(
                business: $business, date: $day,
                lines: array_map(fn (array $r) => ['account' => $r[0], $r[1] > 0 ? 'debit' : 'credit' => abs($r[1]), 'party_id' => (string) $row->party_id], $rows),
                // No name and no reason: the ledger is read by more people than may see this.
                source: $row, memo: (string) __('staff_leaving.memo', ['number' => $row->number], 'bn'), event: 'approved', rule: 'staff_leaving.v1', userId: $userId,
            );
        }

        self::advances($business, $row);
        self::leave($row, $lines->firstWhere('key', 'leave'), -1, $userId);
        $all > 0 && ProvidentFund::settled($employee, $day, $row, $userId);
    }

    public static function reverse(Business $business, StaffLeaving $row, string $reason, string $userId): void
    {
        $entry = Posting::find($business, $row, 'approved');
        $entry === null || Posting::reverse($entry, $reason, userId: $userId);
        Advances::unrecovered($business, (string) $row->getKey());
        ProvidentFund::unsettled($row);
        self::leave($row, $row->lines()->where('key', 'leave')->where('included', true)->first(), 1, $userId);
    }

    /** Days that were paid are not left any more, should the person come back; undone they are again. */
    private static function leave(StaffLeaving $row, ?StaffLeavingLine $line, int $sign, string $userId): void
    {
        foreach ((array) ($line?->how['kinds'] ?? []) as $one) {
            $kind = HrLeaveKind::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->find($one['id']);
            $kind === null || LeaveBalances::adjust($row->employee, $kind, $row->last_day->year, $sign * (int) $one['halves'], (string) __('staff_leaving.label', ['number' => $row->number], 'bn'), $userId);
        }
    }

    /** What came back of each advance, the oldest first; what stands on 1110 without a plan needs no row. */
    private static function advances(Business $business, StaffLeaving $row): void
    {
        $rest = $row->advance_paisa;
        $taken = [];

        foreach (Advances::left(Advances::given($row->employee)) as $id => $left) {
            $take = min($rest, $left);
            $rest -= max(0, $take);
            $take > 0 && $taken[] = ['advance_id' => $id, 'amount_paisa' => $take];
        }

        $taken === [] || Advances::recovered($business, (string) $row->getKey(), $row->last_day->format('Y-m'), [(string) $row->employee_id => $taken], end: true);
    }
}
