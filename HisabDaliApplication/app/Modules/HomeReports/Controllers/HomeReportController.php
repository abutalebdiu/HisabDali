<?php

namespace App\Modules\HomeReports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Support\Months;
use App\Modules\HomeReports\Support\HomeFigures;
use App\Modules\HomeReports\Support\HomeReport;
use App\Modules\HomeReports\Support\Wealth;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M52.06 Reports of a home: the month, the year, and what there is and what is owed on a day. Reads only. Added by hand (batch 32). */
class HomeReportController extends Controller
{
    /** ?month=2026-12&export=pdf|xlsx|csv */
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $month = min(Months::parse($request->query('month')) ?? Months::now(), Months::now());
        $report = HomeReport::month($business, $month);

        if (($format = self::format($request)) !== null) {
            return $this->file($request, HomeReport::MONTH, $report['from'], $report['to'], HomeReport::monthSheet($report), $format, [(string) __('home_reports.month') => Months::label($month)]);
        }

        return view('home_reports::month', ['r' => $report, 'month' => $month, 'first' => HomeFigures::firstMonth($business), 'entry' => ReportRegistry::find(HomeReport::MONTH), 'business' => $business]);
    }

    /** ?year=2026&start=1|7 */
    public function year(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $start = (int) $request->query('start', '1') === 7 ? 7 : 1;
        $now = self::yearNow($start);
        $year = max(2000, min($now, (int) $request->query('year', (string) $now) ?: $now));
        $report = HomeReport::year($business, $year, $start);

        if (($format = self::format($request)) !== null) {
            return $this->file($request, HomeReport::YEAR, $report['from'], $report['until'], HomeReport::yearSheet($report), $format, [(string) __('home_reports.year') => $report['name']]);
        }

        return view('home_reports::year', ['r' => $report, 'year' => $year, 'start' => $start, 'last' => $now, 'first' => (int) substr(HomeFigures::firstMonth($business), 0, 4) - ($start === 7 ? 1 : 0), 'entry' => ReportRegistry::find(HomeReport::YEAR), 'business' => $business]);
    }

    /** ?day=2026-06-30 */
    public function wealth(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $today = Months::today()->toDateString();
        $day = ReportPeriod::date(is_string($request->query('day')) ? $request->query('day') : null) ?? $today;
        $day = min($day, $today);
        $wealth = Wealth::of($business, $day, Access::allows('home.personal.lending.view'), Access::allows('home.personal.saving.view'));

        if (($format = self::format($request)) !== null) {
            return $this->file($request, HomeReport::WEALTH, $day, $day, HomeReport::wealthSheet($wealth), $format);
        }

        return view('home_reports::wealth', ['w' => $wealth, 'day' => $day, 'today' => $today, 'entry' => ReportRegistry::find(HomeReport::WEALTH), 'business' => $business]);
    }

    /** Year that holds today, by the month it begins with. */
    private static function yearNow(int $start): int
    {
        $today = Months::today();

        return $today->month >= $start ? $today->year : $today->year - 1;
    }

    /** @param array{0: list<array<string, mixed>>, 1: list<array<string, string>>} $sheet @param array<string, string> $words */
    private function file(Request $request, string $key, string $from, string $to, array $sheet, string $format, array $words = []): Response
    {
        return ReportExport::respond(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key), ReportPeriod::make('custom', $from, $to), $sheet[0], $sheet[1], null, $format, true, $words);
    }

    private static function format(Request $request): ?string
    {
        $format = $request->query('export');

        return is_string($format) && $format !== '' ? $format : null;
    }
}
