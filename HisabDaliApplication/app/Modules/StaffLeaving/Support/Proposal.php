<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\HrLeave\Models\HrLeaveKind;
use App\Modules\HrLeave\Support\LeaveBalances;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\PayWork;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Modules\StaffFunds\Support\Gratuity;
use App\Modules\StaffFunds\Support\ProvidentFund;
use App\Modules\StaffFunds\Support\SalaryTax;
use App\Modules\StaffFunds\Support\ServiceTime;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffMoney\Support\StaffBook;
use Carbon\CarbonImmutable;

/**
 * M79.11 What a final settlement comes to, sum by sum, each with what it was
 * worked out from (how), so the page and the paper can say it. Whole paisa
 * only. Reads the salary sheets, leave, the funds and the ledger; writes
 * nothing. What it does not know it leaves empty and says so.
 *
 *  - wages: the days of a month that no approved salary sheet has. The
 *    last month is in, an earlier one only when somebody ticks it: the
 *    ordinary sheet may still come. Once approved here, the sheet of that
 *    month leaves the person out (Settlements::paidHere()).
 *  - leave: days left of the kinds the business chose.
 *  - notice: what is short of the days the law gives, owed by the side that
 *    ended the job. What the worker would owe is never in by itself.
 *  - compensation or gratuity, whichever is more; not both.
 *  - the provident fund as part E of the batch gives it, and what is out
 *    as an advance (1110).
 *
 * Added by hand (batch 26).
 */
final class Proposal
{
    /**
     * @return array{lines: array<string, array{key: string, paisa: ?int, in: bool, how: array<string, mixed>, sort: int}>, facts: array<string, mixed>}
     */
    public static function work(Business $business, StaffLeaving $row, Employee $employee): array
    {
        $last = $row->last_day->toDateString();
        // A last day that is only planned counts as if it were written already.
        $person = clone $employee;
        $person->isLeft() || $person->forceFill(['left_on' => $last]);
        $settings = LeavingSettings::of($business);
        $rule = LeavingRules::for($business, (string) $row->why);
        $pay = self::pay($business, $person, $last, (array) ($settings['wage_allowances'] ?? FundSettings::of($business)['gratuity_allowances']));
        // Service begins where this settlement says it does; time away in between is left out.
        $served = (clone $person)->forceFill(['joined_on' => $row->service_from->toDateString(), 'away' => array_values(array_filter((array) $person->away, fn ($gap) => $gap[0] >= $row->service_from->toDateString()))]);
        $service = ServiceTime::of($served, $last);
        $facts = ['service' => $service, 'wage_paisa' => $pay['wage'], 'gross_paisa' => $pay['gross'], 'warnings' => [], 'in_run' => []];
        $lines = [];

        self::wages($business, $person, $last, $lines, $facts);
        self::leave($business, $person, $last, $settings, $pay, $lines, $facts);
        self::notice($row, $rule, $pay, $lines, $facts);
        self::end($row, $served, $rule, $pay, $service['years'], $lines, $facts);
        self::fund($person, $last, $lines, $facts);

        $pay['wage'] === null && $facts['warnings'][] = ['key' => 'no_wage'];
        $pay['part'] && $facts['warnings'][] = ['key' => 'wage_part'];
        $out = StaffBook::outOf($employee);
        $out > 0 && $lines['advance'] = ['key' => 'advance', 'paisa' => $out, 'in' => true, 'how' => [], 'sort' => 90];
        // Neither tax nor a new contribution to the fund is kept here: for that the last month goes through its salary sheet.
        $facts['tax_kept'] = SalaryTax::keptThisYear($employee);
        $facts['keeps'] = FundSettings::isOn($business, 'tax') || FundSettings::isOn($business, 'pf');

        return ['lines' => $lines, 'facts' => $facts];
    }

    /** From when the service counts: the first day; after an earlier settlement the day somebody came back. */
    public static function serviceFrom(Employee $employee): string
    {
        $settled = StaffLeaving::query()->withoutGlobalScope('business')->where('employee_id', $employee->getKey())->where('state', StaffLeaving::APPROVED)->max('last_day');
        $next = $settled === null ? null : CarbonImmutable::parse($settled)->addDay()->toDateString();

        foreach ((array) $employee->away as [$gone, $until]) {
            if ($gone === $next) {
                return CarbonImmutable::parse($until)->addDay()->toDateString();
            }
        }

        return $employee->joined_on->toDateString();
    }

    /**
     * Thirty days of the last pay: "wage" for compensation and notice (basic
     * and the allowances the business ticked), "gross" with every allowance.
     *
     * @param  list<string>  $counted
     * @return array{wage: ?int, gross: ?int, part: bool} part = pieces or commission come on top and are not in it
     */
    private static function pay(Business $business, Employee $employee, string $day, array $counted): array
    {
        $terms = Structures::on($employee, $day)?->terms();

        if ($terms === null) {
            return ['wage' => null, 'gross' => null, 'part' => false];
        }

        $days = (int) LeavingSettings::get('month_days');
        $basic = match ($terms['kind']) {
            'daily' => $days * (int) $terms['basic_paisa'],
            'hourly' => $days * (int) $terms['basic_paisa'] * (int) PayrollSettings::of($business)['day_hours'],
            default => (int) $terms['basic_paisa'],
        };
        $sum = fn (array $list) => array_sum(array_map(fn ($a) => PayMath::allowance($a, $basic), $list));

        return [
            'wage' => $basic + $sum(array_filter((array) $terms['allowances'], fn ($a) => in_array((string) $a['key'], $counted, true))), 'gross' => $basic + $sum((array) $terms['allowances']),
            'part' => in_array($terms['kind'], ['piece', 'commission'], true),
        ];
    }

    /** The months nobody has paid yet. */
    private static function wages(Business $business, Employee $employee, string $last, array &$lines, array &$facts): void
    {
        $lastMonth = substr($last, 0, 7);
        $first = CarbonImmutable::parse($lastMonth.'-01')->subMonths((int) LeavingSettings::get('months_back'))->format('Y-m');
        $paid = PayLine::query()->withoutGlobalScope('business')->where('pay_lines.employee_id', $employee->getKey())->join('pay_runs', 'pay_runs.id', '=', 'pay_lines.pay_run_id')
            ->where('pay_runs.kind', 'salary')->where('pay_runs.state', PayRun::APPROVED)->where('pay_runs.month', '>=', $first)->pluck('pay_runs.month')->all();
        $here = Settlements::monthsPaid($employee);

        for ($month = $lastMonth, $sort = 12; $month >= $first; $month = CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m'), $sort--) {
            // Before an approved month everything counts as settled.
            if (in_array($month, $paid, true)) {
                $facts['in_run'][] = $month;

                break;
            }

            if (in_array($month, $here, true) || $employee->joined_on->toDateString() > AttendanceBook::span($month)[1]) {
                break;
            }

            $line = PayWork::ofOne($business, $employee, $month);

            if ($month !== $lastMonth && $line['gross'] === 0) {
                continue;
            }

            // Instalments are not taken here: all that is out comes off at the end.
            $items = array_values(array_map(fn ($i) => array_intersect_key($i, array_flip(['key', 'side', 'amount', 'ref', 'name', 'count', 'unit'])), array_filter($line['items'], fn ($i) => in_array($i['side'], ['earn', 'cut'], true))));
            $warnings = array_values(array_filter($line['warnings'], fn ($w) => ! in_array($w['key'], ['advance_short', 'zero'], true)));
            $lines['wages:'.$month] = ['key' => 'wages', 'paisa' => $line['gross'] - $line['cut'], 'in' => $month === $lastMonth, 'how' => ['month' => $month, 'items' => $items, 'warnings' => $warnings], 'sort' => $sort];
        }
    }

    /** @param array<string, mixed> $settings @param array<string, mixed> $pay */
    private static function leave(Business $business, Employee $employee, string $last, array $settings, array $pay, array &$lines, array &$facts): void
    {
        $kinds = HrLeaveKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey((array) $settings['leave_kinds'])->orderBy('name')->get();

        if ($kinds->isEmpty()) {
            $facts['warnings'][] = ['key' => 'no_leave_kinds'];

            return;
        }

        $left = LeaveBalances::of($business, collect([$employee]), $kinds, (int) substr($last, 0, 4))[(string) $employee->getKey()] ?? [];
        $list = [];

        foreach ($kinds as $kind) {
            $halves = (int) ($left[(string) $kind->getKey()]['left'] ?? 0);
            $halves > 0 && $list[] = ['id' => (string) $kind->getKey(), 'name' => (string) $kind->name, 'halves' => $halves];
        }

        if ($list !== []) {
            $by = $settings['leave_by'] === 'wage' ? 'wage' : 'gross';
            $halves = array_sum(array_column($list, 'halves'));
            $lines['leave'] = ['key' => 'leave', 'paisa' => $pay[$by] === null ? null : PayMath::share($pay[$by], $halves, 2 * (int) LeavingSettings::get('month_days')), 'in' => $pay[$by] !== null, 'how' => ['kinds' => $list, 'halves' => $halves, 'by' => $by, 'of' => $pay[$by]], 'sort' => 20];
        }
    }

    /** @param array<string, mixed> $rule @param array<string, mixed> $pay */
    private static function notice(StaffLeaving $row, array $rule, array $pay, array &$lines, array &$facts): void
    {
        if ($rule['notice_from'] === null) {
            return;
        }

        $need = LeavingRules::noticeDays($rule, (string) $row->job_kind, (string) $row->employee->pay_kind === 'monthly');

        if ($need === null) {
            $facts['warnings'][] = ['key' => 'notice_unknown'];

            return;
        }

        $given = $row->notice_on === null ? 0 : (int) $row->notice_on->diffInDays($row->last_day);
        $short = max(0, $need - $given);

        if ($short > 0) {
            $key = $rule['notice_from'] === 'worker' ? 'notice_owed' : 'notice_pay';
            $lines[$key] = ['key' => $key, 'paisa' => $pay['wage'] === null ? null : PayMath::share($pay['wage'], $short, (int) LeavingSettings::get('month_days')),
                // Taking money from somebody is never done by itself.
                'in' => $key === 'notice_pay' && $pay['wage'] !== null, 'how' => ['need' => $need, 'given' => $given, 'short' => $short, 'of' => $pay['wage'], 'section' => $rule['section'], 'own' => $rule['own'], 'no_day' => $row->notice_on === null], 'sort' => $key === 'notice_pay' ? 50 : 70];
        }
    }

    /** Compensation by the law's days, or gratuity: whichever is more. @param array<string, mixed> $rule @param array<string, mixed> $pay */
    private static function end(StaffLeaving $row, Employee $employee, array $rule, array $pay, int $years, array &$lines, array &$facts): void
    {
        $days = LeavingRules::daysPerYear($rule, (string) $row->job_kind, $years);
        $gratuity = Gratuity::due($employee, $row->last_day->toDateString());
        $facts['set_aside'] = max(0, (int) $gratuity['set_aside']);
        $give = $rule['gratuity'] && $gratuity['on'] ? (int) $gratuity['paisa'] : 0;
        $sum = $days === null || $pay['wage'] === null ? null : PayMath::share($pay['wage'], $days * $years, (int) LeavingSettings::get('month_days'));

        if ($years >= 1 && $days !== 0) {
            $lines['compensation'] = ['key' => 'compensation', 'paisa' => $sum, 'in' => (int) $sum > 0 && $sum > $give, 'how' => ['years' => $years, 'days' => $days, 'of' => $pay['wage'], 'section' => $rule['section'], 'own' => $rule['own'], 'other' => $give > 0], 'sort' => 55];
            $days === null && $facts['warnings'][] = ['key' => 'days_unknown'];
        }

        if ($give > 0) {
            $lines['gratuity'] = ['key' => 'gratuity', 'paisa' => $give, 'in' => $give >= (int) $sum, 'how' => ['years' => (int) $gratuity['years'], 'days' => (int) $gratuity['days'], 'of' => (int) $gratuity['wage_paisa'], 'other' => (int) $sum > 0], 'sort' => 56];
        }
    }

    private static function fund(Employee $employee, string $last, array &$lines, array &$facts): void
    {
        $bank = array_sum(ProvidentFund::inFund($employee));
        // Money in the fund's own bank is not the business's to pay: the page only says that it is there.
        $bank > 0 && $facts['warnings'][] = ['key' => 'fund_bank', 'paisa' => $bank];
        $has = ProvidentFund::balance($employee);
        $all = (int) $has['own'] + (int) $has['business'];

        if ($all <= 0) {
            return;
        }

        $why = [];
        $here = app()->getLocale();

        // Kept in both languages: the same sheet is read and printed in either.
        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $gets = ProvidentFund::leave($employee, $last);
            $why[$locale] = (string) $gets['why'];
        }

        app()->setLocale($here);
        $business = min((int) $has['business'], (int) $gets['business']);
        $lines['fund'] = ['key' => 'fund', 'paisa' => (int) $has['own'] + $business, 'in' => true, 'how' => ['own' => (int) $has['own'], 'business' => $business, 'has' => (int) $has['business'], 'why' => $why], 'sort' => 60];
    }
}
