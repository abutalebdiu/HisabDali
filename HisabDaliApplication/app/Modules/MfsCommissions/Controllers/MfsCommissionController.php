<?php

namespace App\Modules\MfsCommissions\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\MfsCommissions\Models\MfsCommission;
use App\Modules\MfsCommissions\Requests\MfsCommissionRequest;
use App\Modules\MfsCommissions\Support\CommissionReport;
use App\Modules\MfsCommissions\Support\RateBook;
use App\Modules\MfsCommissions\Support\Received;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M65.03 The commission of a month: what should have come, what came, what has not come; and writing down what came later. Written by hand (batch 39): a report and a money form, no plain table. */
class MfsCommissionController extends Controller
{
    use AgentPages;

    /** ?by=company|kind, ?export=pdf|xlsx|csv */
    public function index(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), CommissionReport::BY, true) ? (string) $request->query('by') : CommissionReport::BY[0];
        $entry = ReportRegistry::find(CommissionReport::REPORT);
        $report = CommissionReport::report($business, $period, $by);
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return CommissionReport::respond($business, $request->user(), $entry, $period, $by, $report, $format);
        }

        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $rules = RateBook::rules($business);
        $floats = MfsFloat::query()->inUse()->get();

        return view('mfs_commissions::index', [
            'entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => CommissionReport::columns($by), 'rows' => array_map(fn ($r) => CommissionReport::cells($r, $by), $report['rows']), 'totals' => CommissionReport::totals($report, $by),
            'unrated' => array_sum(array_column(array_filter($report['rows'], fn ($r) => ($r['way'] ?? null) !== 'none'), 'unrated')), 'booked' => CommissionReport::booked($business, $from, $to),
            // Companies nobody has said anything about yet.
            'unasked' => $floats->filter(fn (MfsFloat $f) => ($rules[(string) $f->getKey()] ?? null)?->way === null), 'none' => $floats->isEmpty(),
            'received' => MfsCommission::query()->with(['float', 'account', 'voucher'])->where(fn ($q) => $q->whereBetween('to_on', [$from, $to])->orWhereBetween('came_on', [$from, $to]))->orderByDesc('came_on')->orderByDesc('created_at')->limit((int) MfsSettings::get('per_page'))->get(),
            'manage' => Access::allows('commerce.mfs_agent.commission.manage'), 'mayUndo' => self::mayUndo('commerce.mfs_agent.commission.manage'), 'costs' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    /** ?float=… */
    public function create(Request $request): View
    {
        $today = CarbonImmutable::parse(RateBook::today());

        return view('mfs_commissions::create', [
            'floats' => MfsFloat::query()->inUse()->get()->mapWithKeys(fn (MfsFloat $f) => [(string) $f->getKey() => $f->name])->all(), 'float' => self::asked($request, 'float'), 'accounts' => MoneyAccounts::options(), 'formKey' => (string) Str::uuid(),
            // Mostly it is for the month before.
            'from' => $today->subMonthNoOverflow()->startOfMonth()->toDateString(), 'to' => $today->subMonthNoOverflow()->endOfMonth()->toDateString(), 'today' => $today->toDateString(),
        ]);
    }

    public function store(MfsCommissionRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $row = Received::write(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.mfs_commissions.index')->with('success', __('mfs_commissions.done.received', ['name' => $row->float->name]));
        });
    }

    public function undo(Request $request, MfsCommission $mfsCommission): RedirectResponse
    {
        self::own($mfsCommission);

        return $this->doing(function () use ($request, $mfsCommission) {
            VoucherAccess::assertMayTakeBack();
            Received::undo($mfsCommission, (string) __('mfs_commissions.undo.reason', [], 'bn'), (string) $request->user()->getKey());

            return back()->with('success', __('mfs_commissions.done.undone'));
        });
    }
}
