<?php

namespace App\Modules\Livestock\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Livestock\Requests\DailySheetRequest;
use App\Modules\Livestock\Support\DailySheet;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Livestock\Support\Units;
use App\Modules\Stock\Support\Stores;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M30.02 The sheet of one day for all animals, batches and cycles. Added by hand (batch 25). */
class DailySheetController extends Controller
{
    use Refuses;

    public function create(): View
    {
        $business = $this->business();
        $holders = Units::holders($business);
        $most = (int) LivestockSettings::get('sheet_max');
        $shown = $holders->take($most);
        $items = StockPick::items($business);

        return view('livestock::daily.create', [
            'holders' => $shown, 'cut' => $holders->count() > $most ? $most : null, 'items' => $items, 'stores' => $items === [] ? [] : Stores::options($business, false), 'waiting' => Records::waitingMany($shown->map(fn ($h) => (string) $h->unit->getKey())->unique()->values()->all()),
            'today' => LivestockSettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(DailySheetRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();

            if ($v['rows'] === []) {
                return back()->with('error', __('livestock.daily_empty'));
            }

            $n = DailySheet::save($this->business(), (string) $v['form_key'], (string) $v['done_on'], ($v['stock_location_id'] ?? null) ?: null, $v['rows'], (string) $request->user()->getKey());

            return redirect()->route('panel.livestock.index')->with('success', __('livestock.daily_saved', ['n' => Display::number($n)]));
        });
    }
}
