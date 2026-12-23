<?php

namespace App\Modules\StaffFunds\Support;

use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;

/**
 * M79.10 The provident fund for the final settlement (M79.11). What the
 * business still holds of a member stands on 2175 with the party. balance()
 * is that sum split into the person's own part and the business's part;
 * leave() is what the person gets of it by the vesting rule. Post Dr 2175
 * (party) balance own + business / Cr what is paid (leave own + business)
 * and Cr 5986 the part of the business that goes back to it. Call settled()
 * in the same transaction and unsettled() when the settlement is taken back,
 * so the register stays equal to 2175. What stands in the fund's own bank is
 * no money of the business: leave()['why'] names it, PfBook::paidByFund
 * writes it down. Added by hand (batch 26).
 */
final class ProvidentFund
{
    /** What the business holds of the member now, in paisa. @return array{own: int, business: int} */
    public static function balance(Employee $employee): array
    {
        return array_map(fn (int $v) => max(0, $v), PfBook::balance($employee, StaffPfRow::BOOKS));
    }

    /** What stands in the fund's own bank for the member. @return array{own: int, business: int} */
    public static function inFund(Employee $employee): array
    {
        return array_map(fn (int $v) => max(0, $v), PfBook::balance($employee, StaffPfRow::FUND));
    }

    /** What the person gets when the last day is $day; "why" says it in the language of the page. @return array{own: int, business: int, why: string} */
    public static function leave(Employee $employee, string $day): array
    {
        $have = self::balance($employee);
        $fund = array_sum(self::inFund($employee));
        $years = ServiceTime::years($employee, $day);
        $percent = FundSettings::vested(FundSettings::of($employee->business()->firstOrFail()), $years);
        $why = $have['own'] + $have['business'] === 0 ? '' : (string) __('staff_funds.leave_why', ['years' => Display::number($years), 'percent' => Display::number($percent)]);

        if ($fund > 0) {
            $why = trim($why.' '.__('staff_funds.leave_fund', ['amount' => Money::show($fund)]));
        }

        return ['own' => $have['own'], 'business' => intdiv($have['business'] * $percent, 100), 'why' => $why];
    }

    /** The whole balance() went out of 2175 with the entry of $source (a final settlement). */
    public static function settled(Employee $employee, string $day, Model $source, string $userId): void
    {
        $have = self::balance($employee);

        if ($have['own'] + $have['business'] > 0) {
            PfBook::write($employee->business()->firstOrFail(), (string) $employee->getKey(), (string) $employee->party_id, [
                'kind' => 'paid', 'day' => $day, 'own_paisa' => -$have['own'], 'business_paisa' => -$have['business'], 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'batch' => (string) $source->getKey(),
            ], $userId);
        }
    }

    /** The entry of $source was taken back. */
    public static function unsettled(Model $source): void
    {
        StaffPfRow::query()->withoutGlobalScope('business')->standing()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())->update(['undone_at' => now()]);
    }
}
