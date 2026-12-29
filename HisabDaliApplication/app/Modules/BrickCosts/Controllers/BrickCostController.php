<?php

namespace App\Modules\BrickCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BrickCosts\Requests\BrickCostRequest;
use App\Modules\BrickCosts\Support\CoalUses;
use App\Modules\BrickCosts\Support\CostPapers;
use App\Modules\BrickCosts\Support\Costs;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickSeasons\Controllers\KilnPages;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\BrickSettings;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EventCosts\Support\Uses;
use App\Modules\HomeMoney\Models\HomeReceipt;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M72.02 "কয়লা, মাটি ও খরচ": the costs of a season, a new one, coal out of the own stock, taking back, and the report with the cost of a thousand bricks. Written by hand (batch 42). */
class BrickCostController extends Controller
{
    use KilnPages;

    /** ?season=(operation id)&kind=…&lot=… */
    public function index(Request $request): View
    {
        $b = self::business();
        [$options, $season] = $this->seasons($b, $request->query('season'));
        $kind = is_string($request->query('kind')) && isset(Costs::KINDS[$request->query('kind')]) ? $request->query('kind') : null;
        $lots = $season === null ? [] : Costs::lots($season);
        $lot = is_string($request->query('lot')) && isset($lots[$request->query('lot')]) ? $request->query('lot') : null;
        $costs = $season === null ? null : Costs::list($b, $season, $kind, $lot)->paginate((int) BrickSettings::get('per_page'))->withQueryString();

        return view('brick_costs::index', [
            'options' => $options, 'season' => $season, 'kind' => $kind, 'lots' => $lots, 'lot' => $lot, 'costs' => $costs, 'f' => $season === null ? null : KilnCosts::season($b, $season), 'may' => Access::allows('commerce.brick.cost.record'),
            'photos' => $costs === null ? [] : HomeReceipt::query()->withoutGlobalScope('business')->whereIn('voucher_id', array_map(fn ($v) => (string) $v->getKey(), $costs->items()))->pluck('voucher_id')->map(strval(...))->flip()->all(),
        ]);
    }

    /** ?season=(operation id)&kind=…&lot=… */
    public function create(Request $request): View
    {
        $b = self::business();
        [$options, $season] = $this->seasons($b, old('season', $request->query('season')));
        $accounts = MoneyAccounts::options();
        $kind = old('kind', $request->query('kind'));

        return view('brick_costs::create', [
            'options' => $options, 'season' => $season, 'kind' => is_string($kind) && isset(Costs::KINDS[$kind]) ? $kind : null, 'lots' => $season === null ? [] : Costs::lots($season), 'lot' => is_string($request->query('lot')) ? $request->query('lot') : null,
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'suppliers' => Costs::suppliers($b), 'today' => Seasons::today(), 'key' => $this->key(),
        ]);
    }

    public function store(BrickCostRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = self::business();
            $season = Seasons::ofOperation($b, $request->validated('season')) ?? throw Costs::no('no_operation', 'season');
            $voucher = Costs::write($b, $season, $request->cost(), (string) $request->user()->getKey(), $request->photo());

            return $this->to($request, 'create', $season)->with('success', __('brick_costs.done.written', ['sum' => Money::show((int) $voucher->total_paisa)]));
        });
    }

    /** Coal that is kept in the stock: how much was burnt. */
    public function use(Request $request): View
    {
        $b = self::business();
        [$options, $season] = $this->seasons($b, old('season', $request->query('season')));

        return view('brick_costs::use', [
            'options' => $options, 'season' => $season, 'lots' => $season === null ? [] : Costs::lots($season), 'lot' => is_string($request->query('lot')) ? $request->query('lot') : null, 'goods' => self::goods($b), 'n' => (int) BrickSettings::get('use_rows'), 'today' => Seasons::today(), 'key' => $this->key(),
            'mayBuy' => Route::has('panel.purchases.create') && Access::allows('core.purchase.purchase.create'), 'mayAdd' => Route::has('panel.items.create') && Access::allows('core.inventory.item.create'),
        ]);
    }

    /** What the kiln keeps to burn or use, without its own bricks (batch 43: a class of bricks is an item too). @return array<string, mixed> */
    private static function goods(Business $b): array
    {
        $goods = Uses::goods($b);
        $bricks = DB::table('brick_goods')->where('business_id', $b->getKey())->pluck('item_id')->flip()->all();

        return ['items' => array_diff_key($goods['items'], $bricks)] + $goods;
    }

    public function storeUse(BrickCostRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = self::business();
            $season = Seasons::ofOperation($b, $request->validated('season')) ?? throw Costs::no('no_operation', 'season');
            CoalUses::take($b, $season, ['rows' => (array) $request->validated('goods')] + $request->safe()->only(['day', 'lot', 'words', 'form_key']), (string) $request->user()->getKey());

            return $this->to($request, 'use', $season)->with('success', __('brick_costs.done.used'));
        });
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(Costs::WHY)]], attributes: ['why' => __('brick_costs.fields.why')]);

        return $this->doing(function () use ($request, $cost, $data) {
            $voucher = Costs::find(self::business(), $cost);
            Costs::undo($voucher, $data['why'], (string) $request->user()->getKey());

            return redirect()->route(Access::allows('commerce.brick.cost.view') ? 'panel.brick_costs.index' : 'panel.brick_costs.create', ['season' => $voucher->operation_id])->with('success', __('brick_costs.done.undone'));
        });
    }

    public function photo(string $cost): Response
    {
        return Receipts::show(Costs::find(self::business(), $cost));
    }

    /** ?season=(operation id)&by=kind|month|lot */
    public function report(Request $request): View
    {
        $b = self::business();
        [$options, $season] = $this->seasons($b, $request->query('season'));
        $before = $season === null ? null : Seasons::before($season);
        $f = $season === null ? null : KilnCosts::season($b, $season);
        $g = $before === null ? null : KilnCosts::season($b, $before);
        $by = $this->by($request);

        return view('brick_costs::report', [
            'options' => $options, 'season' => $season, 'before' => $before, 'f' => $f, 'g' => $g, 'by' => $by, 'tabs' => CostPapers::BY,
            'columns' => $f === null ? [] : CostPapers::columns($by, $f, $before), 'rows' => $f === null ? [] : CostPapers::rows($by, $season, $f, $g), 'mayExport' => Access::allows('core.report.report.export'),
        ]);
    }

    public function paper(Request $request): Response|RedirectResponse
    {
        return $this->file($request, false);
    }

    public function export(Request $request): Response|RedirectResponse
    {
        return $this->file($request, true);
    }

    // ------------------------------------------------------------------ steps

    /** All seasons, and the one that is asked for or most likely meant: the running or planned one, else the last. @return array{0: array<string, string>, 1: ?BrickSeason} */
    private function seasons(Business $b, mixed $wanted): array
    {
        $options = Seasons::options($b, true);
        $id = is_string($wanted) && isset($options[$wanted]) ? $wanted : (Seasons::open($b)?->operation_id ?? array_key_first($options));

        return [$options, Seasons::ofOperation($b, $id === null ? null : (string) $id)];
    }

    private function by(Request $request): string
    {
        return in_array($request->query('by'), CostPapers::BY, true) ? (string) $request->query('by') : CostPapers::BY[0];
    }

    private function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }

    /** Back to the list, or to the form once more: when he asked for it, or may not see the list. */
    private function to(Request $request, string $form, BrickSeason $season): RedirectResponse
    {
        return redirect()->route($request->boolean('more') || ! Access::allows('commerce.brick.cost.view') ? 'panel.brick_costs.'.$form : 'panel.brick_costs.index', ['season' => $season->operation_id]);
    }

    private function file(Request $request, bool $excel): Response|RedirectResponse
    {
        $b = self::business();
        [, $season] = $this->seasons($b, $request->query('season'));

        return $season === null ? redirect()->route('panel.brick_costs.report')->with('error', __('brick_costs.none.season')) : CostPapers::respond($b, $request->user(), $season, $this->by($request), $excel);
    }
}
