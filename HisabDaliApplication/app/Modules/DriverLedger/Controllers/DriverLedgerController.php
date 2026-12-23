<?php

namespace App\Modules\DriverLedger\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DailyDeposits\Support\Arrears;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DayBook;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Support\DriverBook;
use App\Modules\DriverLedger\Support\DriverDues;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\DriverLedger\Support\LedgerReports;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Hr\Models\Employee;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M38.06 The dues of all drivers by age (/panel/driver_ledger) and the account of one, on the screen, on paper and as a file. Added by hand (batch 24). */
class DriverLedgerController extends Controller
{
    private const PAPERS = ['a4', 'thermal80'];

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $show = in_array($request->query('show'), DriverDues::FILTERS, true) ? (string) $request->query('show') : 'all';
        $words = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 60) : '';
        // The due of the day is there even when the job of the morning did not run.
        DayBook::open($business, DailySettings::today());
        $all = DriverDues::rows($business);
        $rows = DriverDues::only($all, $show, $words);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return LedgerReports::dues($business, $request->user(), $rows, $show, $words, $format);
        }

        return view('driver_ledger::panel.index', [
            'rows' => $rows, 'sums' => DriverDues::sums($rows), 'show' => $show, 'words' => $words, 'any' => $all !== [],
            'views' => DriverViews::states((string) $business->getKey(), array_column($rows, 'driver')),
            'notes' => DriverNote::query()->where('state', DriverNote::OPEN)->with('driver.party')->orderBy('created_at')->limit(20)->get(),
            'formats' => $rows === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(LedgerReports::DUES)),
        ]);
    }

    public function show(Request $request, Driver $driver): View|Response
    {
        $business = CurrentBusiness::get();
        $driver->load('party');
        DayBook::open($business, DailySettings::today());
        [$from, $to] = LedgerReports::span($request->query('from'), $request->query('to'));
        $book = DriverBook::statement($business, $driver->party, $from, $to);
        $format = $request->query('export');

        if (is_string($format) && $format !== '') {
            return LedgerReports::book($business, $request->user(), $driver, $book, $format);
        }

        if (in_array($request->query('print'), self::PAPERS, true)) {
            return $this->paper($business, $driver, $book, (string) $request->query('print'));
        }

        $id = (string) $business->getKey();
        $party = (string) $driver->party_id;

        return view('driver_ledger::panel.show', [
            'driver' => $driver, 'book' => $book, 'from' => $from, 'to' => $to, 'today' => DailySettings::today(), 'now' => DriverMoney::due($id, $party), 'parts' => Arrears::of($id, [$party])[$party] ?? [], 'papers' => self::PAPERS,
            'apart' => $this->apart($business, $party), 'access' => DriverViews::of($driver),
            'notes' => DriverNote::query()->where('driver_id', $driver->getKey())->with('answerer:id,name')->orderByRaw("CASE state WHEN 'open' THEN 0 WHEN 'answered' THEN 1 ELSE 2 END")->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(),
            'formats' => ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(LedgerReports::BOOK)),
        ]);
    }

    private function paper(Business $business, Driver $driver, array $book, string $paper): View
    {
        // Lines to sign are the page's own: driver and owner.
        $layout = ['show_signature' => false] + PrintLayout::for($business, 'receipt', null, $paper);

        return view('driver_ledger::panel.print', [
            'layout' => $layout, 'title' => __('driver_ledger.book', [], $layout['language']), 'docNumber' => '', 'docDate' => now('Asia/Dhaka')->format('d/m/Y'), 'driver' => $driver, 'book' => $book, 'paper' => $paper, 'papers' => self::PAPERS,
        ]);
    }

    /**
     * Advances and salary, when there are any and the person may see them:
     * of an employee only with the right to see pay.
     *
     * @return ?array{advance: int, wages: ?int, employee: ?Employee}
     */
    private function apart(Business $business, string $party): ?array
    {
        $employee = ModuleSwitch::on($business, 'hr') ? Employee::query()->where('party_id', $party)->first() : null;
        $pay = Access::allows('hr.salary.view');

        if ($employee !== null ? ! $pay : ! ($pay || Access::allows('core.ledger.staff.view'))) {
            return null;
        }

        $sums = DriverBook::apart((string) $business->getKey(), $party);

        return $sums['advance'] === 0 && $sums['wages'] === 0 && $employee === null ? null : ['advance' => $sums['advance'], 'wages' => $pay ? $sums['wages'] : null, 'employee' => $employee];
    }
}
