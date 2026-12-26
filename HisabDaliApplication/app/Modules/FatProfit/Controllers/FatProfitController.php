<?php

namespace App\Modules\FatProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCosts\Support\FatFarm;
use App\Modules\FatProfit\Support\AnimalResult;
use App\Modules\FatProfit\Support\FatProfitReport;
use App\Modules\FatProfit\Support\FatProfitSettings;
use App\Modules\FatProfit\Support\FatResults;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.05 Cost and profit of fattening: every animal by lot, and one with "if you sold now". Added by hand (batch 36). */
class FatProfitController extends Controller
{
    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        $names = FatFarm::lots($business);
        $lot = $request->query('lot');
        $lot = is_string($lot) && isset($names[$lot]) ? $lot : null;
        $lots = FatResults::lots($business, $lot);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return FatProfitReport::respond($business, $request->user(), $lots, $format);
        }

        return view('fat_profit::index', [
            'names' => $names, 'lot' => $lot, 'lots' => $lots, 'sum' => AnimalResult::sum(array_column($lots, 'sum')), 'apart' => $lot === null ? FatResults::apart($business) : null,
            'formats' => $lots === [] ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(FatProfitReport::KEY)),
        ]);
    }

    public function show(Request $request, string $animal): View
    {
        $business = CurrentBusiness::get();
        $unit = FatCattle::find($business, $animal);
        $r = FatResults::of($business, collect([$unit]))->first();
        [$price, $perKilo, $kg] = [self::typed($request->query('price')), self::typed($request->query('per_kg')), self::typed($request->query('kg'))];
        $kg ??= ($r->weight['last'] ?? null) === null ? null : (string) $r->weight['last'];

        $id = (string) $unit->getKey();

        return view('fat_profit::show', [
            'estimates' => Weights::estimates(Weights::series($business, [$id])[$id]),
            'unit' => $unit, 'r' => $r, 'lotName' => $r->lot === null ? null : (FatFarm::lots($business)[$r->lot] ?? null), 'price' => $price, 'perKilo' => $perKilo, 'kg' => $kg, 'least' => FatResults::least($r->money),
            'if' => FatResults::ifSold($r->money, $price === null ? null : Money::toPaisa($price), $perKilo === null ? null : Money::toPaisa($perKilo), $kg === null ? null : (float) $kg),
            'lines' => UnitMoney::lines($business, $unit, null, null, FatProfitSettings::today(), (int) FatProfitSettings::get('last_lines')), 'mayCost' => Access::allows('core.ledger.expense.create'), 'maySell' => Access::allows('agri.livestock.money.create'),
        ]);
    }

    /** A number of the address, in either digits; null when it is none. */
    private static function typed(mixed $value): ?string
    {
        $value = is_string($value) ? str_replace([',', ' '], '', (string) BanglaInput::digits($value)) : '';

        return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value) === 1 && (float) $value > 0 ? $value : null;
    }
}
