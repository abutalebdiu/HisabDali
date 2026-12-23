<?php

namespace App\Modules\StaffLeaving\Support;

use App\Modules\Hr\Support\MonthClose;
use App\Modules\HrLeave\Support\LeaveBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Support\Payslips;
use App\Modules\StaffLeaving\Models\StaffLeavingLine;
use App\Support\Display;

/** M79.11 A sum of a final settlement in words, in the language of the page: what it is, and what it was worked out from. Added by hand (batch 26). */
final class Say
{
    public static function name(StaffLeavingLine $line): string
    {
        $what = (string) __('staff_leaving.keys.'.$line->key);

        return $line->isOwn() ? $what.': '.$line->getAttribute('name') : (isset($line->how['month']) ? $what.' ('.MonthClose::label((string) $line->how['month']).')' : $what);
    }

    /** One short line for each part. @return list<string> */
    public static function how(StaffLeavingLine $line): array
    {
        $how = (array) $line->how;
        $say = fn (string $key, array $values = []) => (string) __('staff_leaving.how.'.$key, $values);
        $law = fn () => $say($how['own'] ? 'own_rule' : 'law', ['section' => self::section((string) $how['section'])]);
        $money = fn (string $key) => $how[$key] === null ? '—' : Money::show((int) $how[$key]);
        $n = fn (string $key) => Display::number((int) $how[$key]);

        if ($line->isOwn()) {
            return [];
        }

        return match ($line->key) {
            'wages' => array_map(fn (array $i) => Payslips::itemName($i).(($note = Payslips::note($i)) === '' ? '' : ' ('.$note.')').': '.($i['side'] === 'cut' ? '−' : '').Money::show((int) $i['amount']), (array) $how['items']) ?: [$say('wages_none')],
            'leave' => [...array_map(fn (array $k) => $say('leave_kind', ['name' => $k['name'], 'days' => LeaveBook::show((int) $k['halves'])]), (array) $how['kinds']), $say('leave_'.$how['by'], ['of' => $money('of'), 'days' => LeaveBook::show((int) $how['halves'])])],
            'notice_pay', 'notice_owed' => [$say($how['no_day'] ? 'notice_no_day' : 'notice', ['need' => $n('need'), 'given' => $n('given'), 'short' => $n('short')]), $say('days_of', ['of' => $money('of'), 'days' => $n('short')]), $law()],
            'compensation' => [$how['days'] === null ? $say('years_unknown', ['years' => $n('years')]) : $say('years', ['years' => $n('years'), 'days' => $n('days'), 'of' => $money('of')]), $law(), ...($how['other'] ? [$say('one_of_two')] : [])],
            'gratuity' => [$say('years', ['years' => $n('years'), 'days' => $n('days'), 'of' => $money('of')]), $say('gratuity'), ...($how['other'] ? [$say('one_of_two')] : [])],
            'fund' => array_values(array_filter([$say('fund', ['own' => $money('own'), 'business' => $money('business')]), (string) ($how['why'][app()->getLocale()] ?? ''), (int) $how['has'] > (int) $how['business'] ? $say('fund_back', ['back' => Money::show((int) $how['has'] - (int) $how['business'])]) : ''])),
            'advance' => [$say('advance')],
            default => [],
        };
    }

    /** "5 years 3 months 2 days". @param array{years: int, months: int, days: int} $service */
    public static function service(array $service): string
    {
        $parts = [];

        foreach (['years', 'months', 'days'] as $part) {
            $service[$part] > 0 && $parts[] = (string) __('staff_leaving.service.'.$part, ['n' => Display::number($service[$part])]);
        }

        return $parts === [] ? (string) __('staff_leaving.service.days', ['n' => Display::number(0)]) : implode(' ', $parts);
    }

    /** @param array<string, mixed> $warning */
    public static function warning(array $warning): string
    {
        $values = ['count' => Display::number((int) ($warning['count'] ?? 0)), 'amount' => Money::show((int) ($warning['paisa'] ?? 0))];

        return isset($warning['month'])
            ? MonthClose::label((string) $warning['month']).': '.__('payroll.warnings.'.$warning['key'], $values)
            : (string) __('staff_leaving.warnings.'.$warning['key'], $values);
    }

    /** "২৭", "২(১০)". */
    public static function section(string $section): string
    {
        return Display::digits($section);
    }
}
