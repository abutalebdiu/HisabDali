<?php

namespace App\Modules\BakeDays\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\BakeDays\Requests\BakeDayRequest;
use App\Modules\BakeDays\Support\DayClose;
use App\Modules\BakeDays\Support\DayFigures;
use App\Modules\BakeDays\Support\DayReport;
use App\Modules\BakeDays\Support\Shelf;
use App\Modules\BakeGoods\Controllers\BakeRefuses;
use App\Modules\BakeGoods\Models\BakeGood;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeGoods\Support\BakeException;
use App\Modules\BakeGoods\Support\BakeSettings;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M67.02 "দিনের শেষে": what should be there, what is left, the list of waste and the report of made, sold and wasted. Added by hand (batch 40). */
class BakeDayController extends Controller
{
    use BakeRefuses;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $day = $this->day($request);
        $stores = Stores::options($b, false);
        $store = $this->storeId($b, $request);
        $goods = BakeBook::made($b);
        $figures = DayFigures::of($b, $goods->map(fn (BakeGood $g) => (string) $g->item_id)->all(), $day, $day, $store);
        // "ফেলে দিন" on the shelf: what is past its days stands filled in; nothing is written before he saves.
        $throw = $request->boolean('throw') && $day === BakeSettings::today() ? collect(Shelf::of($b, $store))->mapWithKeys(fn (array $r) => [(string) $r['good']->item_id => $r['past']])->filter()->all() : [];

        return view('bake_days::bake_days.index', ['day' => $day, 'today' => BakeSettings::today(), 'goods' => $goods, 'figures' => $figures, 'throw' => $throw, 'stores' => count($stores) > 1 ? $stores : [], 'store' => $store, 'formKey' => (string) Str::uuid(),
            'mayWrite' => Access::allows('commerce.bakery.batch.record') && in_array($day, DayClose::days(), true)]);
    }

    public function store(BakeDayRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $n = DayClose::write(CurrentBusiness::get(), (string) $request->validated('form_key'), (string) $request->validated('day'), $request->validated('store_id'), $request->rows(), (string) $request->user()->getKey());

            return redirect()->route('panel.bake_days.index', array_filter(['day' => $request->validated('day') === BakeSettings::today() ? null : $request->validated('day'), 'store' => $request->validated('store_id')]))->with('success', $n > 0 ? __('bake_days.saved', ['n' => Display::number($n)]) : __('bake_days.all_right'));
        });
    }

    public function waste(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);

        return view('bake_days::bake_days.waste', ['w' => DayReport::waste($b, $period), 'period' => $period, 'money' => BakeSettings::seesCost()]);
    }

    public function report(Request $request): View
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);

        return view('bake_days::bake_days.report', ['r' => DayReport::goods($b, $period, $this->item($request)), 'period' => $period]);
    }

    public function paper(Request $request, string $what): Response
    {
        return $this->file($request, $what, false);
    }

    public function export(Request $request, string $what): Response
    {
        return $this->file($request, $what, true);
    }

    // ------------------------------------------------------------------ steps

    private function file(Request $request, string $what, bool $excel): Response
    {
        $b = CurrentBusiness::get();
        $period = $this->period($request);

        return $what === 'waste' ? DayReport::wastePaper($b, $request->user(), $period, BakeSettings::seesCost(), $excel) : DayReport::goodsPaper($b, $request->user(), $period, $this->item($request), $excel);
    }

    /** ?item=, one of the made goods or none. */
    private function item(Request $request): ?BakeGood
    {
        $good = BakeBook::find(CurrentBusiness::get(), $request->query('item'));

        return $good?->isMade() ? $good : null;
    }

    /** ?store=, the main one when it is missing or strange. */
    private function storeId(Business $b, Request $request): string
    {
        try {
            return (string) DayClose::store($b, $request->query('store'))->getKey();
        } catch (BakeException) {
            return (string) Stores::ensureDefault($b)->getKey();
        }
    }
}
