<?php

namespace App\Modules\MarketPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MarketPrices\Models\MarketPrice;
use App\Modules\MarketPrices\Models\PriceMarket;
use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Requests\PriceSheetRequest;
use App\Modules\MarketPrices\Support\PriceBook;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\Prices;
use App\Modules\MarketPrices\Support\PriceUnits;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** M29.01 The quick sheet: one market, one day, one kind of price, everything sold there in one table with the day before beside it. Added by hand (batch 25). */
class PriceSheetController extends Controller
{
    public function edit(Request $request): View
    {
        $markets = PriceMarket::query()->active()->with('upazila')->get();
        $market = $markets->firstWhere('id', $request->query('market'));
        $today = PriceBook::today();
        $day = is_string($request->query('day')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('day')) === 1 && strtotime($request->query('day')) !== false ? min($request->query('day'), $today) : $today;
        $kind = in_array($request->query('kind'), MarketPrice::KINDS, true) ? $request->query('kind') : 'wholesale';

        return view('market_prices::admin.sheet', ['markets' => $markets, 'market' => $market, 'day' => $day, 'kind' => $kind,
            'subjects' => $market === null ? collect() : self::subjectsOf($market),
            'now' => $market === null ? collect() : Prices::latest($market, $kind, $day), 'before' => $market === null ? collect() : Prices::latest($market, $kind, $day, true)]);
    }

    public function update(PriceSheetRequest $request): RedirectResponse
    {
        $market = PriceMarket::query()->active()->findOrFail($request->validated('market'));
        ['day' => $day, 'kind' => $kind] = $request->validated();
        $subjects = self::subjectsOf($market)->keyBy('id');
        $rows = array_intersect_key($request->typed(), $subjects->all());
        $back = ['market' => $market->getKey(), 'day' => $day, 'kind' => $kind];

        if ($rows === []) {
            return back()->withInput()->with('error', __('market_prices.errors.sheet_empty'));
        }

        // What stands there already and was not touched stays as it was told, also when it was told in another unit.
        foreach (Prices::latest($market, $kind, $day) as $id => $row) {
            if (isset($rows[$id]) && $rows[$id] === [PriceUnits::toPaisa($row->low_milli, $subjects[$id]->unit), PriceUnits::toPaisa($row->high_milli, $subjects[$id]->unit)]) {
                unset($rows[$id]);
            }
        }

        // A slip of the finger (one 0 too many) is asked about before it is saved.
        if (! $request->boolean('far_ok')) {
            $usual = Prices::usual($market, array_keys($rows), $day);
            $wrong = [];

            foreach ($rows as $id => [$low, $high]) {
                $of = $usual[$id.'|'.$kind] ?? null;
                $unit = $subjects[$id]->unit;

                if ($of !== null && (Prices::isFar(PriceUnits::toMilli($low, $unit), $of) || Prices::isFar(PriceUnits::toMilli($high, $unit), $of))) {
                    $wrong["rows.{$id}.low"] = __('market_prices.errors.sheet_far', ['usual' => PriceUnits::range($of, $of, $unit)]);
                }
            }

            if ($wrong !== []) {
                throw ValidationException::withMessages($wrong + ['far_ok' => __('market_prices.errors.far_ok')]);
            }
        }

        try {
            $saved = DB::transaction(function () use ($rows, $subjects, $market, $kind, $day, $request) {
                $saved = 0;

                foreach ($rows as $id => [$low, $high]) {
                    try {
                        $saved += Prices::put($market, $subjects[$id], $kind, $day, $low, $high, null, 'admin', $request->user('admin'))->wasRecentlyCreated ? 1 : 0;
                    } catch (PriceException $e) {
                        throw ValidationException::withMessages(["rows.{$id}.low" => $e->getMessage()]);
                    }
                }

                if ($saved > 0) {
                    Audit::record('platform.market_price.sheet', $market, summary: __('market_prices.audit.sheet', ['market' => $market->name_bn, 'day' => $day, 'count' => Display::number($saved)], 'bn'), meta: ['day' => $day, 'kind' => $kind], business: false);
                }

                return $saved;
            });
        } catch (PriceException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.market_prices.sheet', $back)->with('success', __('market_prices.done.sheet', ['count' => Display::number($saved)]));
    }

    /** What is sold there, or everything. @return Collection<int, PriceSubject> */
    private static function subjectsOf(PriceMarket $market): Collection
    {
        $own = $market->subjects()->where('price_subjects.is_active', true)->orderBy('position')->orderBy('name_bn')->get();

        return $own->isNotEmpty() ? $own : PriceSubject::query()->active()->get();
    }
}
