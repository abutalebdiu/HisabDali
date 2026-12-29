<?php

namespace App\Modules\BakeBatches\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakeBatches\Requests\BakeBatchRequest;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakeGoods\Controllers\BakeRefuses;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakePapers;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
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

/** M67.02 "আজ কী বানালেন": one page for the morning, what was really used, the list, one batch, taking back. Batches does the work. Added by hand (batch 40). */
class BakeBatchController extends Controller
{
    use BakeRefuses;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $day = $this->day($request);
        $before = CarbonImmutable::parse($day)->subDay()->toDateString();

        return view('bake_batches::bake_batches.index', [
            'day' => $day, 'today' => BakeSettings::today(), 'goods' => BakeBook::made($b), 'recipes' => Recipes::have($b), 'yesterday' => Batches::made($b, $before, $before), 'soFar' => Batches::made($b, $day, $day),
            'batches' => Batches::query($b)->where('day', $day)->with(['item.baseUnit', 'maker'])->orderByDesc('created_at')->orderBy('id')->limit(200)->get(), 'makers' => Batches::makers($b), 'formKey' => (string) Str::uuid(), 'mayWrite' => Access::allows('commerce.bakery.batch.record'),
        ]);
    }

    /** What was really used, good by good, before anything is written. */
    public function review(Request $request): View|RedirectResponse
    {
        $b = CurrentBusiness::get();
        $goods = BakeBook::made($b)->keyBy(fn (BakeGood $g) => (string) $g->item_id);
        $make = [];

        foreach (is_array($request->query('qty')) ? $request->query('qty') : [] as $id => $typed) {
            $n = is_string($typed) ? BanglaInput::number($typed) : null;
            isset($goods[$id]) && is_string($n) && preg_match('/^\d+(\.\d*)?$/D', $n) === 1 && $n > 0 && $n <= BakeSettings::get('qty_max') && $make[$id] = Num::parse((string) $n, Num::QTY);
        }

        if ($make === []) {
            return redirect()->route('panel.bake_batches.index')->with('error', __('bake_batches.review.none'));
        }

        $sees = Access::allows('commerce.bakery.recipe.view');
        $recipes = Recipes::currents($b, array_keys($make));
        $factors = Recipes::factors($b, $recipes);
        $materials = Recipes::materials($b);
        $need = Recipes::need($b, $make)['materials'];

        return view('bake_batches::bake_batches.review', [
            'day' => $this->day($request), 'make' => $make, 'goods' => $goods, 'recipes' => $recipes, 'sees' => $sees, 'lines' => $sees ? $recipes->map(fn ($r) => Recipes::scaled($b, $r, $make[(string) $r->item_id], $factors))->all() : [],
            'materials' => $materials, 'units' => Recipes::units($b, $materials), 'short' => $sees ? Batches::short($b, $need) : array_values(array_map(fn (array $n) => (string) $n['item']->name, array_filter($need, fn (array $n) => $n['base'] > $n['have']))),
            'mayShort' => StockSettings::allowsNegative($b), 'free' => (int) BakeSettings::get('free_rows'), 'makers' => Batches::makers($b), 'maker' => is_string($m = $request->query('maker')) ? $m : null, 'note' => is_string($n = $request->query('note')) ? mb_substr($n, 0, 200) : null, 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(BakeBatchRequest $request): RedirectResponse
    {
        $b = CurrentBusiness::get();
        $rows = $request->rows();

        // Asked for, or a good without a recipe: first the page that asks what went into it.
        if ($request->validated('look') || array_diff(array_keys(array_filter($rows, fn (array $r) => $r['lines'] === null)), Recipes::have($b)) !== []) {
            return redirect()->route('panel.bake_batches.review', $request->forReview());
        }

        return $this->doing(function () use ($request, $b, $rows) {
            $done = Batches::writeMany($b, $rows, $request->common(), (string) $request->user()->getKey());

            return redirect()->route('panel.bake_batches.index', array_filter(['day' => ($day = $request->validated('day')) === BakeSettings::today() ? null : $day]))->with('success', __('bake_batches.saved', ['n' => Display::number(count($done))]));
        });
    }

    public function list(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);

        return view('bake_batches::bake_batches.list', ['batches' => $this->rows($b, $period, true)->paginate((int) BakeSettings::get('per_page'))->withQueryString(), 'period' => $period, 'money' => BakeSettings::seesCost()]);
    }

    public function show(string $batch): View
    {
        $b = CurrentBusiness::get();
        $row = Batches::find($b, $batch);

        return view('bake_batches::bake_batches.show', ['batch' => $row, 'money' => BakeSettings::seesCost(), 'sees' => Access::allows('commerce.bakery.recipe.view'), 'mayUndo' => $row->isDone() && Access::allows('commerce.bakery.batch.manage')]);
    }

    public function undo(UndoTradeRequest $request, string $batch): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $batch) {
            $row = Batches::find(CurrentBusiness::get(), $batch);
            Batches::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.bake_batches.show', $row)->with('success', __('bake_batches.undone_ok'));
        });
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

    /** @return \Illuminate\Database\Eloquent\Builder<BakeBatch> */
    private function rows(Business $b, ReportPeriod $p, bool $undone): \Illuminate\Database\Eloquent\Builder
    {
        return Batches::query($b)->whereBetween('day', [$p->from->toDateString(), $p->to->toDateString()])->when(! $undone, fn ($q) => $q->where('state', BakeBatch::DONE))->with(['item.baseUnit', 'voucher', 'maker'])->orderByDesc('day')->orderByDesc('created_at')->orderBy('id');
    }

    private function file(Request $request, bool $excel): Response
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);
        $money = BakeSettings::seesCost();
        $m = fn (int $v) => $excel ? Money::toTaka($v) : Money::show($v);
        $batches = $this->rows($b, $period, false)->limit(5000)->get();
        $rows = $batches->map(fn (BakeBatch $r) => ['day' => Display::date($r->day), 'number' => (string) $r->voucher?->number, 'name' => (string) $r->item?->name, 'maker' => (string) $r->maker?->name, 'qty' => Display::quantity($r->qty).' '.$r->item?->unitSymbol()] + ($money ? ['worth' => $m((int) $r->voucher?->subtotal_paisa)] : []))->all();

        return BakePapers::table($b, $request->user(), (string) __('bake_batches.list_title'), 'panel.bake_batches.list', BakePapers::columns('bake_batches.columns', ['day', 'number', 'name', 'maker'], ['qty', ...($money ? ['worth'] : [])]), $rows, $money ? ['day' => (string) __('bake_batches.all'), 'worth' => $m((int) $batches->sum(fn (BakeBatch $r) => (int) $r->voucher?->subtotal_paisa))] : null, $period, $excel, 'made', $money);
    }
}
