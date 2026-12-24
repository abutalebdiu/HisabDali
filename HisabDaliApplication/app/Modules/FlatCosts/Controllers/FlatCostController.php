<?php

namespace App\Modules\FlatCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\FlatCosts\Requests\FlatCostRequest;
use App\Modules\FlatCosts\Support\BuildingCosts;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Controllers\SaysNo;
use App\Modules\Funds\Support\Funds;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M50.03 The costs of a building (/panel/flat_costs): a month beside the one before, the big buttons and their short form, taking back. Added by hand (batch 31). */
class FlatCostController extends Controller
{
    use SaysNo;

    public function index(Request $request): View
    {
        $business = self::business();
        $asked = BanglaInput::digits(is_string($request->query('month')) ? $request->query('month') : '');
        $now = substr(FlatSettings::today(), 0, 7);
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $asked) && $asked <= $now ? $asked : $now;
        $first = CarbonImmutable::parse($month.'-01');
        [$from, $until] = [$first->toDateString(), $first->endOfMonth()->toDateString()];
        $hasPay = BuildingCosts::hasPay($business);

        return view('flat_costs::index', [
            'month' => $first, 'isNow' => $month === $now, 'sums' => Costs::month($business, $month), 'names' => Funds::names($business), 'funded' => Funds::active($business)->isNotEmpty(), 'share' => BuildingCosts::share($business, $from, $until),
            'costs' => Costs::list($business, $from, $until)->paginate(50)->withQueryString(), 'bills' => self::bills(), 'hasPay' => $hasPay, 'pay' => $hasPay ? BuildingCosts::pay($business, $from, $until) : 0,
            'may' => Access::allows('community.building.cost.record'), 'manage' => Access::allows('community.building.cost.manage'), 'canOpen' => Access::allows('core.ledger.expense.view'),
        ]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $kind = old('kind', $request->query('kind'));
        $kind = is_string($kind) && array_key_exists($kind, BuildingCosts::KINDS) ? $kind : 'other';
        // Headings a building needs, offered in the ordinary expense form too from now on.
        array_map(fn (string $code) => SystemAccounts::ensure($business, $code), BuildingCosts::SYSTEM);
        $asked = $request->query('work');
        $work = is_string($asked) && Works::takes($business, Works::BUILDING, $asked) ? Works::query($business, Works::BUILDING)->find($asked) : null;
        $accounts = MoneyAccounts::options();

        return view('flat_costs::form', [
            'kind' => $kind, 'hasPay' => BuildingCosts::hasPay($business), 'work' => $work, 'works' => Works::options($business, Works::BUILDING, $work?->getKey() ?? old('work_id')), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'headings' => $kind === 'other' ? Costs::headings() : [],
            'suppliers' => Costs::suppliers($business), 'today' => FlatSettings::today(), 'key' => (string) old('form_key', Str::uuid()), 'fund' => $work?->fund_id,
        ]);
    }

    public function store(FlatCostRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = BuildingCosts::record(self::business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.flat_costs.index', ['month' => $voucher->voucher_date->format('Y-m')])->with('success', __('flat_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]));
        }, ['voucher_date' => 'day'], 'account_id');
    }

    public function undo(Request $request, Voucher $voucher): RedirectResponse
    {
        $request->merge(['why' => BanglaInput::text($request->input('why'))]);

        return $this->trying(function () use ($request, $voucher) {
            BuildingCosts::undo($voucher, (string) $request->input('why'), (string) $request->user()->getKey());

            return back()->with('success', __('flat_costs.done.undone', ['number' => $voucher->number]));
        }, ['reason' => 'why'], 'why');
    }

    /** Regular bills (M13.13) that are due or soon will be; nothing for who may not see them. @return Collection<int, RecurringBillRun> */
    private static function bills(): Collection
    {
        return Access::allows('core.ledger.bill.view') ? RecurringBillRun::query()->open()->where('remind_on', '<=', FlatSettings::today())->orderBy('last_date')->orderBy('name')->limit(20)->get() : collect();
    }
}
