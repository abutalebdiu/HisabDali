<?php

namespace App\Modules\BakeSupplies\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BakeOrders\Controllers\RefusesBake;
use App\Modules\BakeOrders\Support\Wares;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Requests\SupplyRequest;
use App\Modules\BakeSupplies\Requests\TakingsRequest;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakeSupplies\Support\Supplies;
use App\Modules\BakeSupplies\Support\SupplyBook;
use App\Modules\BakeSupplies\Support\SupplyException;
use App\Modules\BakeSupplies\Support\SupplyReport;
use App\Modules\BakeSupplies\Support\SupplySettings;
use App\Modules\BakeSupplies\Support\Takings;
use App\Modules\Items\Models\Item;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\SchoolOrders\Support\Goods;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M67.04 The morning round, outlet by outlet, one stop, money of many shops at once, and the report. A process, written by hand (batch 40). */
class BakeSupplyController extends Controller
{
    use RefusesBake;

    /** One day: all outlets with what they got, and the form of one of them (the first that is not done yet). */
    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $day = $this->day($request->query('day'));
        $outlets = Outlets::round($b);
        $supplies = Supplies::query($b)->where('day', $day)->whereNull('undone_at')->with(['outlet.party', 'outlet.store'])->orderBy('created_at')->get();
        $done = $supplies->pluck('bake_outlet_id')->map(strval(...))->unique();
        $may = Access::allows('commerce.bakery.supply.record') && $day >= SupplySettings::firstDay();
        $want = is_string(old('outlet')) ? old('outlet') : $request->query('outlet');
        $at = $may ? ((is_string($want) ? $outlets->get($want) : null) ?? $outlets->first(fn (BakeOutlet $o) => ! $done->contains((string) $o->getKey()))) : null;
        $of = SupplyBook::of($b, $supplies);
        $names = Goods::items($b, array_merge(...array_values(array_map(array_keys(...), $of)) ?: [[]]));
        $today = CarbonImmutable::parse($day);

        return view('bake_supplies::index', ['day' => $day, 'before' => $today->subDay()->toDateString(), 'after' => $day < SupplySettings::today() ? $today->addDay()->toDateString() : null, 'outlets' => $outlets, 'supplies' => $supplies->groupBy(fn (BakeSupply $s) => (string) $s->bake_outlet_id), 'of' => $of, 'names' => $names, 'at' => $at, 'may' => $may,
            'form' => $at === null ? null : $this->form($b, $at, $day), 'formKey' => (string) Str::uuid7(), 'sees' => Access::allows('commerce.bakery.supply.view'), 'mayManage' => $this->mayManage(), 'any' => $outlets->isNotEmpty() || Outlets::query($b)->exists()]);
    }

    public function store(SupplyRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = CurrentBusiness::get();
            $data = $request->serviceData();
            $outlet = Outlets::find($b, $data['outlet']);

            try {
                Supplies::save($b, $outlet, $data, (string) $request->user()->getKey());
            } catch (SalesException $e) {
                // What a shop owes is not for who only records.
                throw $e->langFile === 'parties' && ! Access::allows('commerce.bakery.supply.view') ? new SupplyException('limit', ['name' => $outlet->label()], 'override_reason') : $e;
            }

            return redirect()->route('panel.bake_supplies.index', ['day' => $data['day']])->with('success', __('bake_supplies.done.saved', ['name' => $outlet->label()]));
        });
    }

    public function show(string $supply): View
    {
        $b = CurrentBusiness::get();
        $row = Supplies::find($b, $supply);
        $goods = SupplyBook::of($b, collect([$row]))[$supply];

        return view('bake_supplies::show', ['supply' => $row, 'goods' => $goods, 'items' => Goods::items($b, array_map(strval(...), array_keys($goods))), 'sees' => Access::allows('commerce.bakery.supply.view'), 'mayUndo' => $this->mayManage()]);
    }

    public function undo(Request $request, string $supply): RedirectResponse
    {
        $word = $request->validate(['word' => ['required', 'string', 'min:3', 'max:150']], [], ['word' => __('bake_supplies.fields.word')])['word'];

        return $this->doing(function () use ($request, $supply, $word) {
            $b = CurrentBusiness::get();
            Supplies::undo($b, $row = Supplies::find($b, $supply), $word, (string) $request->user()->getKey());

            return redirect()->route('panel.bake_supplies.show', $row->id)->with('success', __('bake_supplies.done.undone', ['name' => $row->outlet->label()]));
        });
    }

    /** What I got today: one field for each shop that owes. */
    public function money(): View
    {
        $b = CurrentBusiness::get();
        $shops = Outlets::round($b, false)->filter(fn (BakeOutlet $o) => $o->isShop());
        $dues = SupplyBook::dues($b, $shops);

        return view('bake_supplies::money', ['shops' => $shops->filter(fn (BakeOutlet $o) => $dues[(string) $o->getKey()]['ask'] > 0), 'dues' => $dues, 'today' => SupplySettings::today(), 'accounts' => SalesBook::paymentAccounts($b), 'cash' => SalesBook::cashAccountId($b), 'formKey' => (string) Str::uuid7()]);
    }

    public function storeMoney(TakingsRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = Takings::save(CurrentBusiness::get(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.bake_supplies.money')->with('success', $n === 0 ? __('bake_supplies.done.taken_before') : __('bake_supplies.done.taken', ['n' => Display::number($n)]));
        });
    }

    public function report(Request $request): View|Response
    {
        $b = CurrentBusiness::get();
        $p = ReportPeriod::fromRequest($request);
        $by = $request->query('by') === 'good' ? 'good' : 'outlet';
        $rows = SupplyBook::summary($b, $p->from->toDateString(), $p->to->toDateString(), $by);

        if (($format = $this->export($request)) !== '') {
            return SupplyReport::summary($b, $request->user(), $p, $rows, $by, $format);
        }

        return view('bake_supplies::report', ['period' => $p, 'by' => $by, 'rows' => $rows, 'formats' => $rows === [] ? [] : $this->formats(SupplyReport::SUMMARY, $request)]);
    }

    // ------------------------------------------------------------------ steps

    private function mayManage(): bool
    {
        return Access::allows('commerce.bakery.supply.view') && Access::allows('commerce.bakery.supply.manage');
    }

    /**
     * The goods of one outlet: what it usually takes and what it got last time.
     *
     * @return array{rows: array<string, array{item: Item, given: int, back: int, have: int}>, last: ?BakeSupply, others: array<string, string>}
     */
    private function form(Business $b, BakeOutlet $at, string $day): array
    {
        $id = (string) $at->getKey();
        $wares = Wares::all($b);
        $last = SupplyBook::last($b, [$id], $day)[$id] ?? null;
        $was = $last === null ? [] : SupplyBook::of($b, collect([$last]))[(string) $last->getKey()];
        $usual = array_filter(Outlets::terms($b, [$id], $day)[$id], fn (array $t) => $t['usual']);
        // Nothing said yet: all goods of the shop stand there.
        $shown = $usual === [] && $was === [] ? $wares : $wares->filter(fn ($i, string $k) => isset($usual[$k]) || isset($was[$k]));
        $have = Goods::onHand($b, $shown->keys()->all());

        return ['rows' => $shown->map(fn ($i, string $k) => ['item' => $i, 'given' => $was[$k]['given'] ?? 0, 'back' => $was[$k]['back'] ?? 0, 'have' => $have[$k] ?? 0])->all(), 'last' => $last, 'others' => Wares::names($wares->diffKeys($shown))];
    }

    private function day(mixed $day): string
    {
        $today = SupplySettings::today();
        $day = is_string($day) ? (string) BanglaInput::digits($day) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today && $day >= '2000-01-01' ? $day : $today;
    }
}
