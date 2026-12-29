<?php

namespace App\Modules\FurnitureMakes\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\FurnitureGoods\Controllers\FurnitureRefuses;
use App\Modules\FurnitureGoods\Models\FurnitureGood;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureGoods\Support\FurnitureException;
use App\Modules\FurnitureGoods\Support\FurniturePapers;
use App\Modules\FurnitureGoods\Support\FurnitureSettings;
use App\Modules\FurnitureMakes\Models\FurnitureMake;
use App\Modules\FurnitureMakes\Requests\FurnitureMakeRequest;
use App\Modules\FurnitureMakes\Requests\MakeWorkersRequest;
use App\Modules\FurnitureMakes\Support\MakeFigures;
use App\Modules\FurnitureMakes\Support\Makes;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M71.02, M71.04 "কাঠ চেরাই ও বানানো": the list, the three forms, one entry, taking it back, once more, and the report. Makes does the work. Added by hand (batch 42). */
class FurnitureMakeController extends Controller
{
    use FurnitureRefuses;

    public function index(Request $request): View
    {
        $kind = in_array($request->query('kind'), FurnitureMake::KINDS, true) ? (string) $request->query('kind') : null;
        $rows = $this->query(CurrentBusiness::get())->when($kind, fn ($q) => $q->where('kind', $kind))->with(['voucher', 'operation', 'item.baseUnit'])->orderByDesc('day')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) FurnitureSettings::get('per_page'))->withQueryString();

        return view('furniture_makes::furniture_makes.index', ['rows' => $rows, 'kind' => $kind, 'figures' => MakeFigures::of($rows->items()), 'money' => FurnitureSettings::seesCost(), 'mayWrite' => Access::allows('commerce.furniture.make.record')]);
    }

    public function create(Request $request): View
    {
        $b = CurrentBusiness::get();
        $kind = in_array($k = old('kind', $request->query('kind')), FurnitureMake::KINDS, true) ? $k : FurnitureMake::SAW;
        $from = is_string($request->query('from')) && Str::isUuid($request->query('from')) ? $this->query($b)->where('kind', $kind)->find($request->query('from')) : null;
        $figures = $from === null ? null : MakeFigures::of([$from])[(string) $from->getKey()];
        $have = fn (string $side) => $figures === null ? [] : array_map(fn ($l) => ['item_id' => (string) $l->item_id, 'qty' => Display::quantity($l->qty)], $figures[$side]);
        $stores = Stores::options($b, false);
        $wood = FurnitureGood::TIMBER;

        return view('furniture_makes::furniture_makes.create', [
            'kind' => $kind, 'have' => ['out' => $have('out'), 'in' => $have('in')], 'made' => ['item_id' => $from?->item_id ?? (is_string($request->query('item')) ? $request->query('item') : null), 'qty' => $kind === FurnitureMake::SHOW ? ($have('in')[0]['qty'] ?? null) : null],
            'out' => FurnitureBook::options($b, $kind === FurnitureMake::SAW ? $wood : array_values(array_diff(FurnitureGood::KINDS, [FurnitureGood::LOG, FurnitureGood::MADE]))) + ($kind === FurnitureMake::SAW ? [] : FurnitureBook::options($b, [FurnitureGood::LOG, FurnitureGood::MADE])),
            'planks' => $kind === FurnitureMake::SAW ? FurnitureBook::options($b, [FurnitureGood::WOOD]) : [], 'leftovers' => $kind === FurnitureMake::SAW ? FurnitureBook::options($b, [FurnitureGood::OTHER, FurnitureGood::WOOD]) : [], 'goods' => $kind === FurnitureMake::SHOW ? FurnitureBook::options($b, [FurnitureGood::MADE]) : [],
            'orders' => $kind === FurnitureMake::USE ? Makes::orders($b) : [], 'order' => $from?->operation_id ?? (is_string($request->query('order')) ? $request->query('order') : null),
            'stores' => count($stores) > 1 ? $stores : [], 'mainStore' => (string) Stores::ensureDefault($b)->getKey(), 'today' => FurnitureSettings::today(), 'rows' => (int) FurnitureSettings::get('make_rows'), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FurnitureMakeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $make = Makes::write(CurrentBusiness::get(), (string) $request->validated('kind'), $request->validated(), (string) $request->user()->getKey());

            return $this->to($make)->with('success', __('furniture_makes.saved.'.$make->kind));
        });
    }

    public function show(string $make): View
    {
        $row = $this->row($make);

        return view('furniture_makes::furniture_makes.show', ['make' => $row, 'f' => MakeFigures::of([$row])[(string) $row->getKey()], 'money' => FurnitureSettings::seesCost(), 'mayWrite' => Access::allows('commerce.furniture.make.record'), 'mayManage' => Access::allows('commerce.furniture.make.manage'), 'formKey' => (string) Str::uuid(), 'voucher' => $row->voucher !== null && Route::has('panel.vouchers.show') && Access::allows('core.ledger.voucher.view') && VoucherAccess::canView($row->voucher->voucher_type)]);
    }

    /** The same furniture out of the same goods once more, today. */
    public function again(Request $request, string $make): RedirectResponse
    {
        $key = $request->validate(['form_key' => ['required', 'uuid']])['form_key'];

        return $this->doing(function () use ($request, $make, $key) {
            $row = $this->row($make);
            abort_unless($row->kind === FurnitureMake::SHOW, 404);
            $f = MakeFigures::of([$row])[(string) $row->getKey()];
            $new = Makes::write(CurrentBusiness::get(), FurnitureMake::SHOW, ['form_key' => $key, 'day' => FurnitureSettings::today(), 'item_id' => $row->item_id, 'qty' => $f['in'][0]->qty, 'out' => array_map(fn ($l) => ['item_id' => (string) $l->item_id, 'qty' => (string) $l->qty], $f['out'])], (string) $request->user()->getKey());

            return redirect()->route('panel.furniture_makes.show', $new)->with('success', __('furniture_makes.saved.show'));
        });
    }

    /** Who made the pieces for the showroom; a sum only from who may set wages. */
    public function who(MakeWorkersRequest $request, string $make): RedirectResponse
    {
        $row = $this->row($make);

        try {
            Makes::who($row, $request->people(), (string) $request->user()->getKey());
        } catch (WageException|FurnitureException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return redirect()->route('panel.furniture_makes.show', $row)->with('success', __('work_wages.makers.saved'));
    }

    public function undo(UndoTradeRequest $request, string $make): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $make) {
            $row = Makes::undo($this->row($make), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.furniture_makes.show', $row)->with('success', __('furniture_makes.undone_ok'));
        });
    }

    public function report(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');

        return view('furniture_makes::furniture_makes.report', ['r' => MakeFigures::report(CurrentBusiness::get(), $period), 'period' => $period, 'money' => FurnitureSettings::seesCost()]);
    }

    public function paper(Request $request): Response
    {
        return $this->file($request, false);
    }

    public function export(Request $request): Response
    {
        return $this->file($request, true);
    }

    // ------------------------------------------------------------------ steps

    private function query(Business $b): Builder
    {
        return FurnitureMake::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    private function row(string $id): FurnitureMake
    {
        return $this->query(CurrentBusiness::get())->with(['voucher', 'operation', 'item.baseUnit', 'creator'])->findOrFail($id);
    }

    /** Back to the order the goods went to, when he may see it; else to the entry. */
    private function to(FurnitureMake $make): RedirectResponse
    {
        return $make->kind === FurnitureMake::USE && Route::has('panel.furniture_orders.show') && Access::allows('commerce.furniture.order.view') ? redirect()->route('panel.furniture_orders.show', $make->operation_id) : redirect()->route('panel.furniture_makes.show', $make);
    }

    private function file(Request $request, bool $excel): Response
    {
        $b = CurrentBusiness::get();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $r = MakeFigures::report($b, $period);
        $money = FurnitureSettings::seesCost();
        $m = fn (int $v) => $excel ? Money::toTaka($v) : Money::show($v);
        $q = fn (int $v) => $v === 0 ? '' : ($excel ? Num::format($v, Num::QTY) : Display::quantity(Num::format($v, Num::QTY)));
        $c = fn (array $words, array $numbers) => [...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('furniture_makes.columns.'.$k)], $words), ...array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('furniture_makes.columns.'.$k), 'align' => 'right'], $numbers)];
        $table = fn (string $title, array $columns, array $rows, ?array $totals, string $file, ?string $note = null) => FurniturePapers::table($b, $request->user(), (string) __('furniture_makes.report.'.$title), 'panel.furniture_makes.report', $columns, $rows, $totals, $period, $excel, $file, $money, $note);
        $all = (string) __('furniture_makes.all');

        if ($request->query('what') === 'goods') {
            $rows = array_map(fn (array $x) => ['name' => $x['item']->name, 'unit' => $x['item']->unitSymbol(), 'show' => $q($x['show']), 'order' => $q($x['order'])] + ($money ? ['worth' => $m($x['paisa'])] : []), $r['goods']);

            return $table('goods', $c(['name', 'unit'], ['show', 'order', ...($money ? ['worth'] : [])]), $rows, $money ? ['name' => $all, 'worth' => $m($r['sums']['show'] + $r['sums']['use'])] : null, 'furniture_goods_used');
        }

        if ($request->query('what') === 'made') {
            $rows = array_map(fn (array $x) => ['name' => $x['item']->name, 'pieces' => $q($x['qty'])] + ($money ? ['worth' => $m($x['paisa'])] : []), $r['made']);

            return $table('made', $c(['name'], ['pieces', ...($money ? ['worth'] : [])]), $rows, $money ? ['name' => $all, 'worth' => $m($r['sums']['show'])] : null, 'furniture_made');
        }

        $keys = ['before', ...MakeFigures::MOVES, 'after'];
        $rows = array_map(fn (array $x) => ['species' => $x['species'] === '' ? (string) __('furniture_makes.report.no_species') : $x['species'], 'kind' => (string) __('furniture_goods.options.kind.'.$x['kind'])] + array_map(fn (string $k) => $q(abs($x[$k])), array_combine($keys, $keys)), $r['wood']);

        return $table('wood', $c(['species', 'kind'], $keys), $rows, null, 'furniture_wood', (string) __('furniture_makes.report.help'));
    }
}
