<?php

namespace App\Modules\SchoolCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\EventCosts\Support\Costs as SupplierLists;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SchoolCosts\Requests\CostRequest;
use App\Modules\SchoolCosts\Support\Costs;
use App\Modules\SchoolCosts\Support\SchoolAccounts;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M73.05 The costs of a school or madrasa (/panel/school_costs): a month, the big buttons and their short form, taking back, and income and costs by month or fund. Added by hand (batch 43). */
class SchoolCostController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = self::business();
        $asked = is_string($request->query('month')) ? (string) BanglaInput::digits($request->query('month')) : '';
        $now = substr(CommunitySettings::today(), 0, 7);
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) && $asked <= $now ? $asked : $now;
        $first = CarbonImmutable::parse($month.'-01');

        return view('school_costs::index', [
            'month' => $first, 'isNow' => $month === $now, 'sums' => Costs::month($business, $month), 'names' => Funds::names($business), 'funded' => Funds::active($business)->isNotEmpty(),
            'costs' => Costs::list($business, $first->toDateString(), $first->endOfMonth()->toDateString())->paginate(50)->withQueryString(), 'may' => Access::allows('education.school.cost.record'), 'canOpen' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    /** ?kind=food&fund=… */
    public function create(Request $request): View
    {
        $business = self::business();
        $kind = old('kind', $request->query('kind'));
        $kind = is_string($kind) && isset(Costs::KINDS[$kind]) ? $kind : 'other';
        // Headings a school needs, offered in the ordinary expense form too from now on.
        array_map(fn (string $code) => SystemAccounts::ensure($business, $code), Costs::SYSTEM);
        $accounts = MoneyAccounts::options();
        $fund = $request->query('fund');

        return view('school_costs::form', [
            'kind' => $kind, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => $kind === 'other' ? Costs::headings($business) : [], 'suppliers' => SupplierLists::suppliers($business),
            'fund' => is_string($fund) && array_key_exists($fund, Funds::options($business)) ? $fund : null, 'today' => CommunitySettings::today(), 'key' => (string) old('form_key', Str::uuid()),
        ]);
    }

    public function store(CostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = Costs::write(self::business(), $request->details(), (string) $request->user()->getKey());
            $done = __('school_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa), 'number' => Display::digits((string) $voucher->number)]);

            return Access::allows('education.school.cost.view') ? redirect()->route('panel.school_costs.index', ['month' => $voucher->voucher_date->format('Y-m')])->with('success', $done) : back()->with('success', $done);
        }, ['voucher_date' => 'day']);
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);

        return $this->trying(function () use ($request, $voucher) {
            Costs::undo($voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return back()->with('success', __('school_costs.done.undone', ['number' => Display::digits((string) $voucher->number)]));
        }, ['reason' => 'why'], 'why');
    }

    /** Income and costs of the institution (?by=month|fund, ?export=pdf|xlsx|csv). */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $by = in_array($request->query('by'), SchoolAccounts::BY, true) ? (string) $request->query('by') : SchoolAccounts::BY[0];
        $sheet = SchoolAccounts::sheet(SchoolAccounts::rows($business, $period->from->toDateString(), $period->to->toDateString(), $by), $by);
        $entry = ReportRegistry::find(SchoolAccounts::REPORT);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return ReportExport::respond($business, $request->user(), $entry, $period, $sheet['columns'], $sheet['rows'], $sheet['totals'], $format, true);
        }

        return view('school_costs::report', ['entry' => $entry, 'period' => $period, 'by' => $by] + $sheet);
    }
}
