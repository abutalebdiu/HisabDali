<?php

namespace App\Modules\FishProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishPonds\Controllers\FishPages;
use App\Modules\FishProfit\Requests\CountedRequest;
use App\Modules\FishProfit\Support\Counted;
use App\Modules\FishProfit\Support\FarmProfit;
use App\Modules\FishProfit\Support\FishProfitSettings;
use App\Modules\FishProfit\Support\HatchProfit;
use App\Modules\FishProfit\Support\ProfitPapers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M85.06 Cost and profit by cycle: side by side, one cycle with its ticks, and the rounds of the hatchery. Written by hand on the way of PoultryProfit: these pages only read. Added by hand (batch 48). */
class FishProfitController extends Controller
{
    use FishPages;

    public function index(Request $request): View|Response
    {
        $business = $this->business();
        $farm = FarmProfit::of($business);

        if (($format = self::format($request)) !== null) {
            return ProfitPapers::all($business, $request->user(), $farm->cycles, $format);
        }

        $shown = $request->query('all') === '1' ? $farm->cycles : array_slice($farm->cycles, 0, (int) FishProfitSettings::get('shown'), true);

        return view('fish_profit::index', ['cycles' => $shown, 'cells' => array_map(ProfitPapers::cells(...), $shown), 'more' => count($farm->cycles) - count($shown), 'books' => $farm->books, 'loose' => $farm->loose, 'empty' => $farm->empty, 'formats' => $farm->cycles === [] ? [] : $this->formats($request)]);
    }

    public function show(Request $request, string $cycle): View|Response
    {
        $business = $this->business();
        $id = (string) Cycles::find($business, $cycle)->getKey();
        // One opened by mistake counts nowhere.
        $c = FarmProfit::of($business)->cycles[$id] ?? abort(404);

        if (($format = self::format($request)) !== null) {
            return ProfitPapers::one($business, $request->user(), $c, $format);
        }

        $price = self::price($request->query('price'));

        return view('fish_profit::show', ['c' => $c, 'cells' => ProfitPapers::cells($c), 'costs' => ProfitPapers::costs($c), 'price' => $price, 'asked' => filled($request->query('price')), 'if' => $price === null ? null : FarmProfit::ifSold($c, Money::toPaisa($price)), 'mayCount' => Access::allows('agri.livestock.unit.manage'), 'formats' => $this->formats($request)]);
    }

    public function counted(CountedRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $batch = Cycles::find($this->business(), $cycle);
            abort_if($batch->operation->status === 'cancelled', 404);
            Counted::save($batch, $request->lines(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_profit.show', $batch)->with('success', __('fish_profit.counted.done'));
        });
    }

    public function hatchery(Request $request): View|Response
    {
        $business = $this->business();
        $rounds = HatchProfit::of($business);

        if (($format = self::format($request)) !== null) {
            return ProfitPapers::rounds($business, $request->user(), $rounds, $format);
        }

        return view('fish_profit::hatchery', ['rounds' => $rounds, 'formats' => $rounds === [] ? [] : $this->formats($request)]);
    }

    // ------------------------------------------------------------------ steps

    /** @return list<string> */
    private function formats(Request $request): array
    {
        return ReportAccess::exportFormats($this->business(), $request->user(), ReportRegistry::find(ProfitPapers::KEY));
    }

    private static function format(Request $request): ?string
    {
        return is_string($format = $request->query('export')) && $format !== '' ? $format : null;
    }

    /** A price of the address in either digits; null when it is none. */
    private static function price(mixed $value): ?string
    {
        $value = is_string($value) ? str_replace([',', ' '], '', (string) BanglaInput::digits($value)) : '';

        return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value) === 1 && (float) $value > 0 ? $value : null;
    }
}
