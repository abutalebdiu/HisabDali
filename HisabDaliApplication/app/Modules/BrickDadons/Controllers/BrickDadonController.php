<?php

namespace App\Modules\BrickDadons\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BrickDadons\Models\BrickDadon;
use App\Modules\BrickDadons\Models\BrickSettling;
use App\Modules\BrickDadons\Requests\DadonRequest;
use App\Modules\BrickDadons\Support\DadonBook;
use App\Modules\BrickDadons\Support\DadonException;
use App\Modules\BrickDadons\Support\DadonReport;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Labour\Support\WageBook as LabourBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M72.03 Money given ahead: the list by season and person, giving, the page of one person, settling with its paper, the report. Written by hand (batch 42): a process, no list of records. */
class BrickDadonController extends Controller
{
    use DadonPages;

    /** ?season=…&show=all */
    public function index(Request $request): View
    {
        $business = self::business();
        $seasons = Seasons::options($business, true);
        $season = self::asked($request, 'season', $seasons);
        $all = $season !== null || $request->query('show') === 'all';
        $people = DadonBook::people(DadonBook::rows($business, $season))->when(! $all, fn ($c) => $c->where('left', '>', 0));
        $now = Seasons::open($business);
        $wages = self::seesWages();

        return view('brick_dadons::index', ['people' => $people, 'total' => DadonBook::total($people), 'seasons' => $seasons, 'season' => $season, 'all' => $all, 'now' => $now, 'wages' => $wages, 'owed' => $wages && $people->isNotEmpty() ? WageBook::owed((string) $business->getKey(), Trades::BRICK, $people->keys()->map(strval(...))->all()) : [], 'manage' => self::mayManage(), 'hrOn' => People::hrOn($business), 'paysWages' => Access::allows('commerce.brick.wage.manage')]);
    }

    /** ?party=… */
    public function create(Request $request): View
    {
        $business = self::business();
        $people = Dadons::options($business);
        $accounts = MoneyAccounts::options();

        return view('brick_dadons::give', ['people' => $people, 'party' => self::asked($request, 'party', $people['sardars'] + $people['staff']), 'seasons' => Seasons::options($business), 'season' => Seasons::open($business)?->operation_id, 'accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts), 'today' => DadonBook::today(), 'formKey' => (string) Str::uuid(), 'hrOn' => People::hrOn($business), 'paysWages' => Access::allows('commerce.brick.wage.manage')]);
    }

    public function store(DadonRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Dadons::give(self::business(), $request->dadon(), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_dadons.person', $row->party_id)->with('success', __('brick_dadons.done.given', ['name' => $row->party->name, 'sum' => Money::show((int) $row->loan->principal_paisa)]));
        });
    }

    public function person(Party $party): View
    {
        $business = self::business();
        self::known($party);
        $rows = DadonBook::rows($business, null, (string) $party->getKey());
        $wages = self::seesWages();

        return view('brick_dadons::person', ['party' => $party, 'rows' => $rows, 'total' => DadonBook::total($rows), 'history' => DadonBook::history($business, $rows->map(fn (array $r) => (string) $r['dadon']->loan->operation_id)->all()), 'sardar' => Sardars::find($business, (string) $party->getKey()), 'wages' => $wages,
            'owed' => $wages ? WageBook::owedTo((string) $business->getKey(), Trades::BRICK, (string) $party->getKey()) : 0, 'settlings' => $wages ? Settling::query($business)->where('party_id', $party->getKey())->with('season')->orderByDesc('day')->orderByDesc('created_at')->limit(20)->get() : collect(), 'manage' => self::mayManage(), 'mayUndo' => self::mayUndo(),
            'mayGive' => self::mayManage() && isset(array_merge(...array_values(Dadons::options($business)))[(string) $party->getKey()])]);
    }

    public function undo(DadonRequest $request, BrickDadon $brickDadon): RedirectResponse
    {
        self::own($brickDadon);

        return $this->doing(function () use ($request, $brickDadon) {
            VoucherAccess::assertMayTakeBack();
            Dadons::undo($brickDadon, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_dadons.person', $brickDadon->party_id)->with('success', __('brick_dadons.done.undone'));
        });
    }

    /** ?season=… */
    public function settle(Request $request, Party $party): View|RedirectResponse
    {
        $business = self::business();
        self::known($party);
        $seasons = Seasons::options($business, true);

        if ($seasons === []) {
            return redirect()->route('panel.brick_dadons.index');
        }

        $season = Seasons::ofOperation($business, self::asked($request, 'season', $seasons) ?? self::seasonOf($business, $party, $seasons));
        $accounts = MoneyAccounts::options();

        return view('brick_dadons::settle', ['party' => $party, 'plan' => Settling::plan($business, (string) $party->getKey(), $season), 'season' => $season, 'seasons' => $seasons, 'accounts' => $accounts, 'account' => LabourBook::defaultPaymentAccount($accounts), 'today' => DadonBook::today(), 'formKey' => (string) Str::uuid(), 'pays' => Access::allows('commerce.brick.wage.manage'), 'hrOn' => People::hrOn($business)]);
    }

    public function storeSettle(DadonRequest $request, Party $party): RedirectResponse
    {
        self::known($party);

        return $this->doing(function () use ($request, $party) {
            $data = $request->settling();
            $data['pay_paisa'] === 0 || Access::allows('commerce.brick.wage.manage') || throw new DadonException('pay_right', [], 'pay');
            $season = Seasons::ofOperation(self::business(), (string) $request->validated('operation_id')) ?? throw new DadonException('season', [], 'operation_id');
            $settling = Settling::save(self::business(), $party, $season, $data, (string) $request->user()->getKey());

            return redirect()->route('panel.brick_dadons.settling', $settling)->with('success', __('brick_dadons.done.settled', ['left' => Money::show($settling->figure('left_after')), 'owed' => Money::show($settling->figure('owed_left'))]));
        });
    }

    public function settling(BrickSettling $settling): View
    {
        self::own($settling);

        return view('brick_dadons::settling', ['settling' => $settling->load(['party', 'season']), 'vouchers' => $settling->vouchers(), 'mayUndo' => self::mayUndo()]);
    }

    public function printSettling(BrickSettling $settling): View
    {
        self::own($settling);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('brick_dadons::slip', ['layout' => $layout, 'title' => __('brick_dadons.slip.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, $settling->day), 'settling' => $settling->load(['party', 'season'])]);
    }

    public function undoSettling(DadonRequest $request, BrickSettling $settling): RedirectResponse
    {
        self::own($settling);

        return $this->doing(function () use ($request, $settling) {
            VoucherAccess::assertMayTakeBack();
            Settling::undo($settling, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_dadons.person', $settling->party_id)->with('success', __('brick_dadons.done.settling_undone'));
        });
    }

    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), DadonReport::BY, true) ? (string) $request->query('by') : DadonReport::BY[0];
        $entry = ReportRegistry::find(DadonReport::REPORT);
        $report = DadonReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return DadonReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        return view('brick_dadons::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => DadonReport::columns($by), 'rows' => array_map(DadonReport::cells(...), $report['rows']), 'totals' => $report['sums'] === null ? null : DadonReport::cells(['name' => (string) __('reports.total')] + $report['sums'])]);
    }

    /** A sardar, one of the staff, or somebody who was given money ahead here; every other party of the business is not. */
    private static function known(Party $party): void
    {
        self::own($party);
        $id = (string) $party->getKey();
        abort_unless(Sardars::is(self::business(), $id) || Dadons::query(self::business())->where('party_id', $id)->exists() || isset(People::options(self::business(), Trades::BRICK)[$id]), 404);
    }

    /** The season that is open, else the last one he was given money for, else the last one. @param array<string, string> $seasons */
    private static function seasonOf(Business $business, Party $party, array $seasons): string
    {
        $open = Seasons::query($business)->where('state', BrickSeason::RUNNING)->value('operation_id');

        return (string) ($open ?? DadonBook::rows($business, null, (string) $party->getKey())->last()['dadon']->operation_id ?? array_key_first($seasons));
    }

    /** @param array<string, string> $among */
    private static function asked(Request $request, string $key, array $among): ?string
    {
        return is_string($request->query($key)) && isset($among[strtolower((string) $request->query($key))]) ? strtolower((string) $request->query($key)) : null;
    }
}
