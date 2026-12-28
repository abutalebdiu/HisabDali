<?php

namespace App\Modules\SchoolOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Purchases\Support\PurchaseSettings;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Requests\SchoolMoveRequest;
use App\Modules\SchoolOrders\Requests\SchoolOrderRequest;
use App\Modules\SchoolOrders\Support\BookLists;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\SchoolReport;
use App\Modules\SchoolOrders\Support\Schools;
use App\Modules\SchoolOrders\Support\SchoolSettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M66.03 Orders of schools: from the lists and the number of pupils to goods
 * on challans, bills on credit, what to buy, and the report. A process, so
 * written by hand (batch 39).
 */
class SchoolOrderController extends Controller
{
    use RefusesSchool;

    public function index(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), OrderBook::TABS, true) ? $request->query('tab') : OrderBook::DELIVER;
        $orders = fn () => SchoolOrders::query($b)->with(['school.party', 'quotation']);
        $sort = fn ($q) => $tab === OrderBook::DONE ? $q->orderByDesc('created_at') : $q->orderByRaw('needed_by asc nulls last')->orderBy('created_at');

        if (($format = $this->export($request)) !== '') {
            $rows = $sort(OrderBook::only($orders(), $tab))->limit(2000)->get();

            return SchoolReport::orders($b, $request->user(), $rows, OrderBook::figures($b, $rows), $tab, $format);
        }

        $page = $sort(OrderBook::only($orders(), $tab))->paginate((int) SchoolSettings::get('per_page'))->withQueryString();

        return view('school_orders::orders.index', ['orders' => $page, 'figures' => OrderBook::figures($b, collect($page->items())), 'tab' => $tab, 'counts' => [OrderBook::DELIVER => OrderBook::only(SchoolOrders::query($b), OrderBook::DELIVER)->count(), OrderBook::BILL => OrderBook::only(SchoolOrders::query($b), OrderBook::BILL)->count()],
            'any' => Schools::query($b)->exists(), 'mayManage' => $this->mayManage(), 'formats' => $page->isEmpty() ? [] : $this->formats(SchoolReport::ORDERS, $request)]);
    }

    /** First the school, its classes and how many pupils; then the goods with quantities and prices. */
    public function create(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $from = is_string($request->query('from')) && Str::isUuid($request->query('from')) ? SchoolOrders::find($b, $request->query('from')) : null;
        $id = $from !== null ? (string) $from->school_id : (is_string(old('school_id')) ? old('school_id') : $request->query('school'));
        $schools = Schools::options($b, $from === null ? null : $id);

        if ($schools === []) {
            return redirect()->route('panel.schools.create')->with('error', __('school_orders.lists.no_school'));
        }

        $school = is_string($id) && isset($schools[$id]) ? Schools::find($b, $id) : null;
        $lists = $school === null ? collect() : BookLists::of($school);
        $pupils = is_array($p = old('pupils', $request->query('pupils'))) ? array_filter(array_map(fn (mixed $n) => is_string($n) ? (int) BanglaInput::digits(trim($n)) : 0, $p), fn (int $n) => $n > 0 && $n <= (int) SchoolSettings::get('pupils_max')) : [];
        $step = $school !== null && ($from !== null || is_array(old('lines')) || $request->query('step') === '2');

        if (! $step) {
            return view('school_orders::orders.create', ['schools' => $schools, 'school' => $school, 'lists' => $lists, 'pupils' => $pupils, 'year' => SchoolSettings::year()]);
        }

        [$groups, $free] = $from !== null ? $this->again($from) : [$this->groups($lists, $pupils), []];
        $items = Goods::items($b, [...array_merge(...array_map(fn (array $g) => array_column($g['rows'], 'item_id'), $groups) ?: [[]]), ...array_column($free, 'item_id')]);
        $limit = DiscountLimits::limitFor($b, (string) $request->user()->getKey());

        return view('school_orders::orders.form', ['school' => $school, 'groups' => $groups, 'free' => $free, 'items' => $items, 'rates' => Goods::rates($b, $items, (string) $school->party_id), 'have' => Goods::onHand($b, $items->keys()->all()), 'names' => array_keys($all = Goods::names($b)), 'nameOf' => array_flip($all), 'freeRows' => max((int) SchoolSettings::get('free_rows'), count($free) + 3),
            'from' => $from, 'year' => $from?->year ?? SchoolSettings::year(), 'limit' => $limit, 'today' => SchoolSettings::today(), 'formKey' => (string) Str::uuid7()]);
    }

    public function store(SchoolOrderRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            $data = $request->serviceData();
            $order = SchoolOrders::make($b, Schools::find($b, $data['school_id']), $data, (string) $request->user()->getKey());

            return redirect()->route('panel.school_orders.show', $order->id)->with('success', __('school_orders.order.made', ['number' => $order->number()]));
        });
    }

    public function show(string $order): View
    {
        $b = CurrentBusiness::get();
        $row = SchoolOrders::find($b, $order);
        $lines = OrderBook::lines($b, collect([$row]))[$order];

        return view('school_orders::orders.show', ['order' => $row, 'school' => $row->school, 'of' => OrderBook::figures($b, collect([$row]))[$order], 'classes' => OrderBook::byClass($lines), 'have' => Goods::onHand($b, array_column($lines, 'item_id')), 'challans' => SchoolOrders::challans($row, all: true), 'advance' => Quotations::advancePaisa($row->quotation), 'today' => SchoolSettings::today(),
            'mayManage' => $this->mayManage(), 'mayDeliver' => $this->mayManage() && Access::allows('core.sales.challan.create'), 'mayBill' => $this->mayManage() && Access::allows('core.sales.sale.create')]);
    }

    public function update(Request $request, string $order): RedirectResponse
    {
        $request->merge(['year' => is_string($request->input('year')) ? BanglaInput::digits(trim($request->input('year'))) : $request->input('year'), 'needed_by' => is_string($request->input('needed_by')) ? (trim((string) BanglaInput::digits($request->input('needed_by'))) ?: null) : $request->input('needed_by')]);
        $v = $request->validate(['needed_by' => ['nullable', ...FieldRules::planDate()], 'year' => ['required', ...FieldRules::count(2000, 2100)]], [], ['needed_by' => __('school_orders.fields.needed_by'), 'year' => __('school_orders.fields.year')]);

        return $this->doing(function () use ($order, $v) {
            $b = CurrentBusiness::get();
            SchoolOrders::change($b, $row = SchoolOrders::find($b, $order), $v);

            return redirect()->route('panel.school_orders.show', $row->id)->with('success', __('ui.updated', ['item' => $row->number()]));
        });
    }

    public function cancel(Request $request, string $order): RedirectResponse
    {
        return $this->word($request, $order, fn ($b, SchoolOrder $row, string $word) => SchoolOrders::cancel($b, $row, $word, (string) $request->user()->getKey()), 'cancelled');
    }

    public function end(Request $request, string $order): RedirectResponse
    {
        return $this->word($request, $order, fn ($b, SchoolOrder $row, string $word) => SchoolOrders::end($b, $row, $word), 'ended');
    }

    public function resume(string $order): RedirectResponse
    {
        return $this->doing(function () use ($order) {
            $b = CurrentBusiness::get();
            SchoolOrders::resume($b, $row = SchoolOrders::find($b, $order));

            return redirect()->route('panel.school_orders.show', $row->id)->with('success', __('school_orders.order.resumed', ['number' => $row->number()]));
        });
    }

    /** Goods go out: what is left, of the whole order or of one class (?class=). */
    public function deliver(Request $request, string $order): View|RedirectResponse
    {
        return $this->form($request, $order, 'deliver', fn (array $l) => $l['ordered'] - $l['delivered']);
    }

    public function storeDeliver(SchoolMoveRequest $request, string $order): RedirectResponse
    {
        $bill = $request->boolean('bill');
        ! $bill || Access::allows('core.sales.sale.create') || abort(403);

        return $this->doing(function () use ($request, $order, $bill) {
            $b = CurrentBusiness::get();
            $move = SchoolOrders::deliver($b, $row = SchoolOrders::find($b, $order), $request->validated(), $bill, Access::allows('core.sales.challan.update'), (string) $request->user()->getKey());

            return redirect()->route('panel.school_orders.show', $row->id)->with('success', __('school_orders.deliver.'.($move->voucher_id === null ? 'done' : 'done_billed'), ['number' => $row->number()]));
        });
    }

    /** The bill: what was delivered and not billed, or with ?all=1 everything not billed. */
    public function bill(Request $request, string $order): View|RedirectResponse
    {
        $all = $request->query('all') === '1';

        return $this->form($request, $order, 'bill', fn (array $l) => ($all ? $l['ordered'] : min($l['ordered'], $l['delivered'])) - $l['billed'], ['all' => $all]);
    }

    public function storeBill(SchoolMoveRequest $request, string $order): RedirectResponse
    {
        return $this->doing(function () use ($request, $order) {
            $b = CurrentBusiness::get();
            SchoolOrders::bill($b, $row = SchoolOrders::find($b, $order), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.school_orders.show', $row->id)->with('success', __('school_orders.bill.done', ['number' => $row->number()]));
        });
    }

    /** What the shop is short of for these orders, by publisher. */
    public function toBuy(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $order = is_string($request->query('order')) && Str::isUuid($request->query('order')) ? SchoolOrders::find($b, $request->query('order')) : null;
        $list = OrderBook::toBuy($b, $order);

        if (($format = $this->export($request)) !== '') {
            return SchoolReport::toBuy($b, $request->user(), $list, array_filter([__('school_orders.order.one') => $order?->number()]), $format);
        }

        return view('school_orders::orders.to_buy', ['list' => $list, 'order' => $order, 'mayBuy' => Access::allows('core.purchase.purchase.create') && Route::has('panel.purchases.create'), 'formats' => $list['groups'] === [] ? [] : $this->formats(SchoolReport::TO_BUY, $request)]);
    }

    /** Those of one publisher on a common purchase, ready to check. */
    public function buy(Request $request): RedirectResponse
    {
        $b = CurrentBusiness::get();
        $order = is_string($request->input('order')) && Str::isUuid($request->input('order')) ? SchoolOrders::find($b, $request->input('order')) : null;
        $publisher = is_string($request->input('publisher')) ? trim($request->input('publisher')) : '';
        $rows = OrderBook::toBuy($b, $order)['groups'][$publisher] ?? [];

        return $rows === [] ? redirect()->route('panel.school_orders.to_buy')->with('error', __('school_orders.buy.none')) : redirect()->route('panel.purchases.create')->withInput(['lines' => array_map(fn (array $r) => ['item_id' => $r['item_id'], 'unit_id' => $r['unit_id'], 'qty' => $this->plain($r['short'])], array_slice($rows, 0, (int) PurchaseSettings::get('max_lines')))])->with('success', __('school_orders.buy.ready'));
    }

    /** Ordered and billed of some days, by school, class or publisher. */
    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request);
        $by = in_array($request->query('by'), ['school', 'class', 'publisher'], true) ? $request->query('by') : 'school';
        $sum = OrderBook::summary($b, $p->from->toDateString(), $p->to->toDateString(), $by);

        if (($format = $this->export($request)) !== '') {
            return SchoolReport::summary($b, $request->user(), $p, $sum, $by, $format);
        }

        return view('school_orders::orders.report', ['period' => $p, 'by' => $by, 'sum' => $sum, 'formats' => $sum['rows'] === [] ? [] : $this->formats(SchoolReport::SUMMARY, $request)]);
    }

    // ------------------------------------------------------------------ steps

    /** @param callable(array<string, mixed>): int $left */
    private function form(Request $request, string $id, string $what, callable $left, array $more = []): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $order = SchoolOrders::find($b, $id);
        $back = fn (string $why) => redirect()->route('panel.school_orders.show', $order->id)->with('error', __('school_orders.errors.'.$why, ['number' => $order->number()]));

        if ($order->isCancelled()) {
            return $back('cancelled');
        }
        if ($order->ended_on !== null && $what === 'deliver') {
            return $back('ended');
        }

        $classes = [];

        foreach (OrderBook::byClass(OrderBook::lines($b, collect([$order]))[$id]) as $c) {
            $c['lines'] = array_filter(array_map(fn (array $l) => $l + ['left' => max(0, $left($l))], $c['lines']), fn (array $l) => $l['left'] > 0);
            $c['lines'] === [] || $classes[] = $c;
        }

        if ($classes === []) {
            return $back($what === 'deliver' ? 'all_delivered' : (($more['all'] ?? false) ? 'all_billed' : 'none_to_bill'));
        }

        $at = is_string($request->query('class')) && isset($classes[(int) $request->query('class')]) && ctype_digit($request->query('class')) ? (int) $request->query('class') : null;
        $shown = $at === null ? $classes : [$classes[$at]];

        return view('school_orders::orders.'.$what, $more + ['order' => $order, 'classes' => $shown, 'tabs' => count($classes) > 1 ? array_column($classes, 'name') : [], 'at' => $at, 'have' => Goods::onHand($b, array_merge(...array_map(fn (array $c) => array_column($c['lines'], 'item_id'), $shown))), 'today' => SchoolSettings::today(), 'formKey' => (string) Str::uuid7(), 'mayBill' => Access::allows('core.sales.sale.create')]);
    }

    /** @param callable(Business, SchoolOrder, string): void $do */
    private function word(Request $request, string $order, callable $do, string $done): RedirectResponse
    {
        $word = $request->validate(['word' => ['required', 'string', 'min:3', 'max:200']], [], ['word' => __('school_orders.fields.word')])['word'];

        return $this->doing(function () use ($order, $do, $done, $word) {
            $b = CurrentBusiness::get();
            $do($b, $row = SchoolOrders::find($b, $order), trim($word));

            return redirect()->route('panel.school_orders.show', $row->id)->with('success', __('school_orders.order.'.$done, ['number' => $row->number()]));
        });
    }

    /** Goods of the chosen lists times the pupils. @param array<string, int> $pupils @return list<array<string, mixed>> */
    private function groups(Collection $lists, array $pupils): array
    {
        $chosen = $lists->filter(fn (BookList $l) => isset($pupils[(string) $l->id]))->load('lines');

        return $chosen->map(fn (BookList $l) => ['list' => (string) $l->id, 'name' => $l->nameWithYear(), 'pupils' => $n = $pupils[(string) $l->id], 'rows' => $l->lines->map(fn ($r) => ['item_id' => (string) $r->item_id, 'per' => Num::parse((string) $r->qty, Num::QTY), 'qty' => $this->plain(Num::parse((string) $r->qty, Num::QTY) * $n), 'rate' => null, 'percent' => null])->all()])->values()->all();
    }

    /** An order written anew: its goods, quantities and prices as they were. @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} */
    private function again(SchoolOrder $order): array
    {
        $lines = OrderBook::lines(CurrentBusiness::get(), collect([$order]))[(string) $order->getKey()];
        $lists = $order->lines()->pluck('book_list_id', 'quotation_line_id');
        $names = BookLists::query(CurrentBusiness::get())->whereIn('id', $lists->filter()->unique())->get()->keyBy(fn (BookList $l) => (string) $l->id);
        $groups = $free = [];

        foreach ($lines as $id => $l) {
            $row = ['item_id' => $l['item_id'], 'per' => null, 'qty' => $this->plain($l['ordered']), 'rate' => Goods::taka((int) $l['line']->rate_paisa), 'percent' => $l['line']->discount_type === 'percent' ? $l['line']->discount_value : null, 'class_key' => $l['class_key']];
            $list = $names->get((string) ($lists[$id] ?? ''));

            if ($list === null) {
                $free[] = $row;

                continue;
            }

            $groups[(string) $list->id] ??= ['list' => (string) $list->id, 'name' => $list->nameWithYear(), 'pupils' => $l['pupils'], 'rows' => []];
            $groups[(string) $list->id]['rows'][] = $row;
        }

        return [array_values($groups), $free];
    }

    private function plain(int $milli): string
    {
        return rtrim(rtrim(Num::format($milli, 3), '0'), '.');
    }
}
