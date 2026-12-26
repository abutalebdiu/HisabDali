<?php

namespace App\Modules\PoultryProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\PoultryEggs\Controllers\RefusesPoultry;
use App\Modules\PoultryEggs\Support\EggSettings;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryProfit\Requests\CostShareRequest;
use App\Modules\PoultryProfit\Support\Apart;
use App\Modules\PoultryProfit\Support\CostShares;
use App\Modules\PoultryProfit\Support\FlockResult;
use App\Modules\PoultryProfit\Support\FlockWords;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M57.05 Cost and profit of flocks: side by side, one flock, and one bill shared over them. Added by hand (batch 35). */
class PoultryProfitController extends Controller
{
    use RefusesPoultry;

    public const KEY = 'agri.livestock.poultry_profit';

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $all = Flocks::all($business);
        $shown = $all->take((int) EggSettings::get('compared'));
        $results = $shown->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => (object) ['batch' => $b, 'name' => Flocks::name($b), 'result' => $r = FlockResult::of($business, $b), 'cells' => FlockWords::cells($r)]]);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return $this->table($business, $request, $results, $format);
        }

        $today = EggSettings::today();
        $flocks = UnitMoney::sum(array_filter(UnitMoney::of($business, null, $today), fn (string $k) => str_starts_with($k, 'b-'), ARRAY_FILTER_USE_KEY));

        return view('poultry_profit::index', [
            'results' => $results, 'older' => $all->slice($shown->count())->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Flocks::name($b)])->all(), 'flocks' => $flocks, 'apart' => Apart::of($business, null, $today),
            'formats' => $results->isEmpty() ? [] : $this->formats($request), 'mayShare' => Access::allows('core.ledger.expense.create'),
        ]);
    }

    public function show(Request $request, string $batch): View|Response
    {
        $business = CurrentBusiness::get();
        $flock = Flocks::find($business, $batch);
        $result = FlockResult::of($business, $flock);
        $cells = FlockWords::cells($result);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return $this->table($business, $request, collect([(string) $flock->getKey() => (object) ['batch' => $flock, 'name' => Flocks::name($flock), 'result' => $result, 'cells' => $cells]]), $format);
        }

        [$price, $weight] = [self::typed($request->query('price')), self::typed($request->query('weight'))];

        return view('poultry_profit::show', [
            'flock' => $flock, 'name' => Flocks::name($flock), 'r' => $result, 'cells' => $cells, 'missing' => FlockWords::missing($result), 'price' => $price, 'weight' => $weight ?? $result['now']['weight'],
            'if' => $price === null ? null : FlockResult::ifSold($result, Money::toPaisa($price), $weight === null ? null : (float) $weight), 'formats' => $this->formats($request),
            'mayCost' => Access::allows('core.ledger.expense.create'), 'maySell' => Access::allows('agri.livestock.money.create'),
        ]);
    }

    /** One bill over the flocks: first the shares are shown, then it is written. */
    public function share(Request $request): View
    {
        $business = CurrentBusiness::get();
        $today = EggSettings::today();
        $month = CarbonImmutable::parse($today)->subMonthNoOverflow();
        $values = CostShareRequest::read($request);

        return view('poultry_profit::share', [
            'today' => $today, 'from' => $values['from'] ?? $month->startOfMonth()->toDateString(), 'to' => $values['to'] ?? $month->endOfMonth()->toDateString(), 'values' => $values,
            'shares' => $values === null ? null : CostShares::of($business, $values['from'], $values['to'], $values['amount_paisa']),
            // Seed, fertiliser and the like are not for birds.
            'accounts' => array_filter(CategoryVouchers::categoryOptions('expense'), fn (string $name) => ! preg_match('/^(5100|5110|5120|5130|5160)\b/', $name)), 'payments' => $pays = MoneyAccounts::options(), 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function shareStore(CostShareRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $voucher = CostShares::write(CurrentBusiness::get(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.expenses.show', $voucher)->with('success', __('poultry_profit.share.done'));
        });
    }

    // ------------------------------------------------------------------ steps

    /** Flocks as the rows of a table, for paper, Excel and CSV. @param Collection<string, object> $results */
    private function table(Business $business, Request $request, Collection $results, string $format): Response
    {
        // Columns nobody has a number for are left out.
        $keys = array_values(array_filter(array_merge(...array_values(FlockWords::GROUPS)), fn (string $k) => $results->contains(fn (object $f) => $f->cells[$k] !== null)));
        $money = [...FlockWords::GROUPS['cost'], ...FlockWords::GROUPS['income'], ...FlockWords::GROUPS['left'], 'live_kg', 'egg_cost', 'avg_price'];
        $columns = [['key' => 'name', 'label' => __('poultry_profit.flock'), 'money' => false, 'align' => 'left'], ...array_map(fn (string $k) => ['key' => $k, 'label' => __('poultry_profit.cells.'.$k), 'money' => in_array($k, $money, true), 'align' => $k === 'use' ? 'left' : 'right'], $keys)];
        $to = EggSettings::today();
        $least = CarbonImmutable::parse($to)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();

        return ReportExport::respond($business, $request->user(), ReportRegistry::find(self::KEY), ReportPeriod::make('custom', max($least, (string) $results->min(fn (object $f) => $f->result['from'])), $to), $columns,
            $results->map(fn (object $f) => ['name' => $f->name.' ('.Fmt::date($f->result['from']).')'] + array_map(fn (?string $c) => $c ?? '', $f->cells))->values()->all(), null, $format, true);
    }

    /** @return list<string> */
    private function formats(Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find(self::KEY));
    }

    /** A number of the address, in either digits; null when it is none. */
    private static function typed(mixed $value): ?string
    {
        $value = is_string($value) ? str_replace([',', ' '], '', (string) BanglaInput::digits($value)) : '';

        return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value) === 1 && (float) $value > 0 ? $value : null;
    }
}
