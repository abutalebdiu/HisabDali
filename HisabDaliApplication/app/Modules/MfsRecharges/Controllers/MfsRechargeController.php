<?php

namespace App\Modules\MfsRecharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\MfsCommissions\Controllers\AgentPages;
use App\Modules\MfsCommissions\Support\CommissionSettings;
use App\Modules\MfsDays\Support\Days;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsEntries\Support\Entries;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\MfsFloats\Support\Drawer;
use App\Modules\MfsFloats\Support\FloatBook;
use App\Modules\MfsFloats\Support\MfsSettings;
use App\Modules\MfsRecharges\Models\RechargeLoad;
use App\Modules\MfsRecharges\Requests\MfsRechargeRequest;
use App\Modules\MfsRecharges\Support\Loads;
use App\Modules\MfsRecharges\Support\RechargeReport;
use App\Modules\MfsRecharges\Support\Sales;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M65.04 Recharge at the counter, buying balance, and the report. What is sold is written by MfsEntries\Support\Entries. Written by hand (batch 39): a counter, no plain table. */
class MfsRechargeController extends Controller
{
    use AgentPages;

    /** ?company=…: the one that was used last stays chosen. ?total=1: the total of a day. */
    public function index(Request $request): View
    {
        $business = self::business();
        $today = LedgerReport::today();
        $floats = Sales::floats($business);
        $asked = self::asked($request, 'company');
        $sees = Access::allows('commerce.mfs_agent.float.view');
        $rows = $sees ? collect(FloatBook::rows($business))->keyBy('id') : collect();
        $user = (string) $request->user()->getKey();
        $manage = Access::allows('commerce.mfs_agent.entry.manage');
        $recent = MfsEntry::query()->with('float')->where('kind', MfsEntry::RECHARGE)->where('day', $today)->when(! $sees, fn ($q) => $q->where('created_by', $user))->orderByDesc('entered_at')->orderByDesc('id')->limit((int) MfsSettings::get('recent'))->get();
        $block = VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner();
        // Only his newest one can be his last one, so the others are not asked for.
        $last = $recent->first(fn (MfsEntry $e) => $e->stands() && (string) $e->created_by === $user);

        return view('mfs_recharges::index', [
            'floats' => $floats, 'company' => $asked !== null && isset($floats[$asked]) ? $asked : ($floats->count() === 1 ? $floats->keys()->first() : null), 'total' => $request->query('total') === '1', 'chips' => Sales::chips(), 'formKey' => (string) Str::uuid(), 'today' => $today,
            // Who may not see the floats sees no balance and only what he wrote himself.
            'balances' => $rows, 'report' => $sees ? RechargeReport::report($business, $today, $today, 'company') : ['rows' => [], 'sums' => null], 'closed' => Days::closedFrom($business, $today),
            'recent' => $recent, 'undo' => $block ? [] : $recent->filter(fn (MfsEntry $e) => $e->stands() && ($manage || ($e->is($last) && Entries::mayUndo($e, $user, false))))->modelKeys(), 'earns' => Access::allows('commerce.mfs_agent.commission.view'),
        ]);
    }

    public function store(MfsRechargeRequest $request): RedirectResponse
    {
        $back = array_filter(['company' => $request->input('float_id'), 'total' => $request->boolean('total') ? 1 : null]);

        return $this->doing(function () use ($request, $back) {
            $business = self::business();
            $float = Sales::floats($business)[strtolower((string) $request->validated('float_id'))] ?? throw Loads::refuse('company', 'float_id');
            $paisa = Money::toPaisa((string) $request->validated('amount'));

            if (! $request->boolean('sure') && ($below = FloatBook::below($business, $float, MfsEntry::RECHARGE, $paisa)) !== null) {
                return self::belowZero($below['account'], $below['balance']);
            }

            $entry = Entries::write($business, $float, MfsEntry::RECHARGE, $paisa, $request->boolean('total') ? (int) $request->validated('n') : 1, $request->options(), (string) $request->user()->getKey());

            return redirect()->route('panel.mfs_recharges.index', $back)->with('success', __('mfs_recharges.done.sold', ['name' => $float->name, 'sum' => Money::show($entry->amount_paisa)]));
        });
    }

    /** A wrong one: who may take entries back, or his own last one within some minutes. */
    public function undo(Request $request, string $entry): RedirectResponse
    {
        $row = MfsEntry::query()->where('kind', MfsEntry::RECHARGE)->findOrFail($entry);
        $user = (string) $request->user()->getKey();

        return $this->doing(function () use ($row, $user) {
            Entries::mayUndo($row, $user, Access::allows('commerce.mfs_agent.entry.manage')) || throw Loads::refuse('late');
            VoucherAccess::assertMayTakeBack();
            Entries::undo($row, (string) __('mfs_commissions.undo.reason', [], 'bn'), $user);

            return back()->with('success', __('mfs_commissions.done.undone'));
        });
    }

    /** Buying balance, and what was bought. */
    public function loads(Request $request): View
    {
        $floats = MfsFloat::query()->inUse()->where('kind', MfsFloat::RECHARGE)->get();
        $accounts = MoneyAccounts::options();

        return view('mfs_recharges::loads', [
            'floats' => $floats->mapWithKeys(fn (MfsFloat $f) => [(string) $f->getKey() => $f->name])->all(), 'float' => self::asked($request, 'company'),
            // A recharge balance is not what another one is paid with.
            'accounts' => array_diff_key($accounts, array_flip($floats->map(fn (MfsFloat $f) => (string) $f->account_id)->all())),
            'account' => (string) Drawer::of(self::business())->account_id, 'formKey' => (string) Str::uuid(), 'today' => LedgerReport::today(),
            'loads' => RechargeLoad::query()->when(! Access::allows('commerce.mfs_agent.float.view'), fn ($q) => $q->where('created_by', (string) $request->user()->getKey()))->with(['float', 'account', 'voucher'])->orderByDesc('day')->orderByDesc('created_at')->limit((int) CommissionSettings::get('per_page'))->get(), 'mayUndo' => self::mayUndo('commerce.mfs_agent.entry.manage'), 'earns' => Access::allows('commerce.mfs_agent.commission.view'),
        ]);
    }

    public function load(MfsRechargeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $form = $request->bought();
            $left = (FloatBook::balances((string) self::business()->getKey(), [$form['account_id']])[$form['account_id']] ?? 0) - $form['paid_paisa'];

            if ($left < 0 && ! $request->boolean('sure') && isset(MoneyAccounts::options()[$form['account_id']])) {
                return self::belowZero(MoneyAccounts::options()[$form['account_id']], $left);
            }

            $load = Loads::write(self::business(), $form, (string) $request->user()->getKey());

            return redirect()->route('panel.mfs_recharges.loads')->with('success', __('mfs_recharges.done.bought', ['name' => $load->float->name, 'sum' => Money::show($load->got_paisa)]));
        });
    }

    public function undoLoad(Request $request, RechargeLoad $rechargeLoad): RedirectResponse
    {
        self::own($rechargeLoad);

        return $this->doing(function () use ($request, $rechargeLoad) {
            VoucherAccess::assertMayTakeBack();
            Loads::undo($rechargeLoad, (string) __('mfs_commissions.undo.reason', [], 'bn'), (string) $request->user()->getKey());

            return back()->with('success', __('mfs_commissions.done.undone'));
        });
    }

    /** ?by=company|day, ?export=pdf|xlsx|csv */
    public function report(Request $request): View|Response
    {
        $business = self::business();
        $period = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), RechargeReport::BY, true) ? (string) $request->query('by') : RechargeReport::BY[0];
        $entry = ReportRegistry::find(RechargeReport::REPORT);
        $report = RechargeReport::report($business, $period->from->toDateString(), $period->to->toDateString(), $by);
        $money = Access::allows('commerce.mfs_agent.commission.view');
        $format = $request->query('export');

        if (is_string($format) && $format !== '' && $period->error === null) {
            return RechargeReport::respond($business, $request->user(), $entry, $period, $by, $report, $format, $money);
        }

        return view('mfs_recharges::report', ['entry' => $entry, 'period' => $period, 'by' => $by, 'columns' => RechargeReport::columns($by), 'rows' => array_map(RechargeReport::cells(...), $report['rows']), 'totals' => RechargeReport::totals($report), 'money' => $money]);
    }
}
