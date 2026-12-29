<?php

namespace App\Modules\EduReports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\EduMessages\Controllers\HousePages;
use App\Modules\EduReports\Support\FeeReport;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\SchoolGifts\Support\GiftFigures;
use App\Support\Display;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M73.06 Income and dues by class, month, kind of fee and, for who may see
 * students and their fees, down to the students of one class
 * (?by=, ?group=, ?export=pdf|xlsx). Added by hand (batch 43).
 */
class EduReportController extends Controller
{
    use HousePages;

    public function __invoke(Request $request): View|Response
    {
        [$business, $house] = [self::business(), self::house()];
        $names = self::may('student.view') && self::may('fee.view');
        $ways = array_values(array_diff(FeeReport::BY, $names ? [] : ['student']));
        $by = in_array($request->query('by'), $ways, true) ? (string) $request->query('by') : 'class';
        $groups = $by === 'student' ? Groups::all($business, $house) : collect();
        $group = $by === 'student' ? ($groups->first(fn ($g) => (string) $g->getKey() === self::asked($request, 'group')) ?? $groups->first()) : null;
        $period = ReportPeriod::fromRequest($request, 'this_month');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $found = FeeReport::rows($business, $house, $from, $to, $by, $group);
        $total = FeeReport::total($found);
        $columns = self::columns($by, $house, $total);
        $rows = array_map(fn (array $r) => self::text($r), $found);
        $totals = $found === [] ? null : self::text(['label' => (string) __('reports.total')] + $total);
        $aside = self::aside($business, $house, $from, $to);
        $entry = ReportRegistry::find(Houses::key($house, 'fees'));
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return ReportExport::respond($business, $request->user(), $entry, $period, $columns, $rows, $totals, $format, true, array_filter([(string) __('edu_reports.show') => (string) __('edu_reports.by.'.$by.'.'.$house), (string) __('edu_reports.columns.class.'.$house) => $group?->label()]) + $aside);
        }

        return view('edu_reports::index', ['house' => $house, 'entry' => $entry, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'by' => $by, 'ways' => $ways, 'groups' => $groups, 'group' => $group, 'period' => $period, 'aside' => $aside,
            'links' => $by === 'class' && $names ? array_filter(array_map(fn (array $r) => $r['key'] === null ? null : Houses::route($house, 'report.index', ['by' => 'student', 'group' => $r['key']] + $period->query()), $found)) : []]);
    }

    /** Kinds of fees nobody paid in this time are left out. @param array<string, int> $total @return list<array<string, mixed>> */
    private static function columns(string $by, string $house, array $total): array
    {
        $money = ['asked', 'discount', 'let_off', ...($by === 'kind' ? [] : array_filter(FeeReport::KINDS, fn (string $k) => $total[$k] !== 0)), 'taken', ...($by === 'month' ? [] : ['owed', 'late'])];
        $words = fn (string $k) => (string) Houses::say($house, match (true) {
            $k === 'label' => 'edu_reports.columns.'.$by.($by === 'class' ? '.'.$house : ''),
            in_array($k, FeeReport::KINDS, true) => 'edu_reports.kinds.'.$k,
            default => 'edu_reports.columns.'.$k,
        });

        return [
            ['key' => 'label', 'label' => $words('label')],
            ...($by === 'class' ? [['key' => 'students', 'label' => $words('students'), 'align' => 'right', 'numeric' => true]] : []),
            ...array_map(fn (string $k) => ['key' => $k, 'label' => $words($k), 'money' => true, 'numeric' => true], array_values($money)),
            ['key' => 'percent', 'label' => $words('percent'), 'align' => 'right'],
        ];
    }

    /** Ready to show. @param array<string, int|string|null> $r @return array<string, string> */
    private static function text(array $r): array
    {
        $percent = FeeReport::percent($r);
        $out = ['label' => isset($r['roll']) ? __('edu_reports.roll', ['roll' => Display::number($r['roll']), 'name' => $r['label']]) : (string) $r['label'], 'students' => Display::number($r['students']), 'percent' => $percent === null ? '' : Display::number($percent).'%'];

        foreach (['asked', 'discount', 'let_off', ...FeeReport::KINDS, 'taken', 'owed', 'late'] as $k) {
            $out[$k] = Money::show((int) $r[$k]);
        }

        return $out;
    }

    /** Donations and costs of the whole institution beside it, for who may see them; never shared out over classes. @return array<string, string> words => sum */
    private static function aside(Business $business, string $house, string $from, string $to): array
    {
        if ($house !== Houses::SCHOOL) {
            return [];
        }

        return array_filter([
            (string) __('edu_reports.gifts') => self::may('gift.view') ? Money::show(GiftFigures::between($business, $from, $to)) : null,
            (string) __('edu_reports.costs') => self::may('cost.view') ? Money::show(CostFigures::between($business, $from, $to)) : null,
            (string) __('edu_reports.pay') => self::may('pay.view') ? Money::show(CostFigures::pay($business, $from, $to)) : null,
        ]);
    }
}
