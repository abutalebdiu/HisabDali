<?php

namespace App\Modules\DiagReagents\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReagents\Requests\HandReagentRequest;
use App\Modules\DiagReagents\Support\Reagents;
use App\Modules\DiagReagents\Support\ReagentSettings;
use App\Modules\DiagReagents\Support\TestSupplies;
use App\Modules\DiagReagents\Support\Uses;
use App\Modules\DiagReagents\Support\UseSums;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalonSupplies\Requests\ConfirmUseRequest;
use App\Modules\SalonSupplies\Requests\RecipeRequest;
use App\Modules\SalonSupplies\Requests\UndoUseRequest;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M77.04 Reagents used: what waits for a yes, what was used, what a test takes, and the sums. The way of SalonSupplies\Controllers\SupplyController, whose requests it takes. Added by hand (batch 45). */
class ReagentUseController extends Controller
{
    use ReagentPages;

    /** What waits (to confirm, or missing in the stock), then what was used lately. */
    public function index(Request $request): View
    {
        $b = self::business();
        $counts = Uses::of($b)->toBase()->whereIn('state', [ReagentUse::ASK, ReagentUse::SHORT])->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state');
        $show = in_array($request->query('show'), [ReagentUse::ASK, ReagentUse::SHORT, 'all'], true) ? (string) $request->query('show') : (($counts[ReagentUse::ASK] ?? 0) > 0 ? ReagentUse::ASK : (($counts[ReagentUse::SHORT] ?? 0) > 0 ? ReagentUse::SHORT : 'all'));
        $dir = $show === 'all' ? 'desc' : 'asc';

        return view('diag_reagents::uses.index', [
            'uses' => Uses::of($b)->when($show !== 'all', fn ($q) => $q->where('state', $show))->with(['lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit', 'lines.test:id,name', 'bill:id,number,business_id'])->orderBy('day', $dir)->orderBy('created_at', $dir)->orderBy('id')->paginate((int) ReagentSettings::get('per_page'))->withQueryString(),
            'show' => $show, 'counts' => $counts, 'mode' => ReagentSettings::mode($b), 'any' => TestSupplies::many($b)->isNotEmpty(),
        ]);
    }

    public function show(string $use): View
    {
        return view('diag_reagents::uses.show', ['use' => $this->one($use)->load(['lines.item.baseUnit', 'lines.item.packUnit', 'lines.unit', 'lines.test:id,name', 'lines.voucher:id,number', 'bill:id,number,business_id'])]);
    }

    public function create(): View
    {
        $items = $this->items();

        return view('diag_reagents::uses.create', ['items' => $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name])->all(), 'units' => Recipes::units(self::business(), $items), 'rows' => (int) ReagentSettings::get('hand_rows'), 'today' => Reagents::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(HandReagentRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $use = Uses::hand(self::business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.uses.show', $use)->with('success', __('diag_reagents.done.taken'));
        });
    }

    public function confirm(ConfirmUseRequest $request, string $use): RedirectResponse
    {
        return $this->doing(function () use ($request, $use) {
            $row = Uses::confirm($this->one($use), $request->qtys(), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.uses')->with($row->state === ReagentUse::SHORT ? 'error' : 'success', __('diag_reagents.done.'.($row->state === ReagentUse::SHORT ? 'short' : 'taken')));
        });
    }

    /** The usual quantities of all bills on the page, in one press. */
    public function confirmMany(Request $request): RedirectResponse
    {
        $ids = array_values(array_filter((array) $request->input('uses'), fn ($id) => is_string($id) && Str::isUuid($id)));

        return $this->doing(function () use ($request, $ids) {
            $n = Uses::confirmMany(self::business(), $ids, (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.uses')->with($n['short'] > 0 ? 'error' : 'success', __($n['short'] > 0 ? 'diag_reagents.done.many_short' : 'diag_reagents.done.many', ['n' => Display::number($n['done']), 'short' => Display::number($n['short'])]));
        });
    }

    public function skip(Request $request, string $use): RedirectResponse
    {
        return $this->doing(function () use ($request, $use) {
            Uses::skip($this->one($use), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.uses')->with('success', __('diag_reagents.done.skipped'));
        });
    }

    public function undo(UndoUseRequest $request, string $use): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $use) {
            Uses::undo($row = $this->one($use), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.uses.show', $row)->with('success', __('diag_reagents.done.undone'));
        });
    }

    /** What each test takes on average, and how many more the store is good for. */
    public function tests(): View
    {
        $b = self::business();

        return view('diag_reagents::tests.index', ['tests' => Tests::of($b), 'supplies' => TestSupplies::many($b), 'left' => TestSupplies::left($b), 'mode' => ReagentSettings::mode($b)]);
    }

    public function edit(string $test): View
    {
        $b = self::business();
        $row = $this->test($test);
        $have = TestSupplies::many($b, [$test])->get($test, collect());
        $items = $this->items()->merge($have->pluck('item')->filter())->unique('id')->values();

        return view('diag_reagents::tests.edit', ['test' => $row, 'have' => $have->values(), 'items' => $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name])->all(), 'units' => Recipes::units($b, $items),
            'rows' => min((int) ReagentSettings::get('recipe_max'), max((int) ReagentSettings::get('recipe_rows'), $have->count() + 2))]);
    }

    public function save(RecipeRequest $request, string $test): RedirectResponse
    {
        return $this->doing(function () use ($request, $test) {
            TestSupplies::save($row = $this->test($test), $request->rows(), (string) $request->user()->getKey());

            return redirect()->route('panel.diag_reagents.tests')->with('success', __('diag_reagents.done.recipe', ['name' => $row->name]));
        });
    }

    public function mode(Request $request): RedirectResponse
    {
        $data = $request->validate(['use' => ['required', 'string', 'in:'.implode(',', ReagentSettings::MODES)]], attributes: ['use' => __('diag_reagents.mode.label')]);
        ReagentSettings::save(self::business(), $data['use']);

        return redirect()->route('panel.diag_reagents.tests')->with('success', __('diag_reagents.done.mode'));
    }

    public function report(Request $request): View|Response
    {
        $b = self::business();
        $by = in_array($request->query('by'), UseSums::BY, true) ? (string) $request->query('by') : 'item';
        $period = ReportPeriod::fromRequest($request, $by === 'month' ? 'this_year' : 'this_month');
        $money = ReagentSettings::seesMoney();
        $table = UseSums::table($b, $by, $period->from->toDateString(), $period->to->toDateString());

        if (filled($format = $request->query('export')) && is_string($format)) {
            abort_unless(in_array($format, ['pdf', 'xlsx', 'csv'], true), 404);

            return UseSums::send($b, $request->user(), $period, $by, $table, $money, $format);
        }

        return view('diag_reagents::report', ['by' => $by, 'period' => $period, 'table' => $table, 'columns' => UseSums::columns($by, $money), 'money' => $money, 'formats' => $table['rows'] === [] ? [] : ReportAccess::exportFormats($b, $request->user(), ReportRegistry::find(UseSums::KEY))]);
    }

    private function one(string $id): ReagentUse
    {
        return Uses::of(self::business())->findOrFail($id);
    }

    private function test(string $id): DiagTest
    {
        return Tests::find(self::business(), $id) ?? abort(404);
    }

    /** Only what is on the list of reagents. @return Collection<int, Item> */
    private function items(): Collection
    {
        return Reagents::query(self::business())->limit((int) ReagentSettings::get('items_max'))->get()->map(fn (DiagReagent $r) => $r->item)->filter(fn (Item $i) => $i->track_stock)->values()->toBase();
    }
}
