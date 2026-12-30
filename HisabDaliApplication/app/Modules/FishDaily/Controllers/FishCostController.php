<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Requests\PondCostRequest;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.03 Other costs of the ponds: writing one, the list, taking back. Written by hand (batch 47): an entry is an ordinary expense and has no table of its own. */
class FishCostController extends Controller
{
    use FishPages;

    public function index(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'this_month');

        return view('fish_daily::costs.index', ['costs' => PondCosts::list($this->business(), $period->from->toDateString(), $period->to->toDateString()), 'period' => $period, 'mayUndo' => Access::allows('agri.livestock.money.reverse'), 'least' => ((array) LivestockSettings::get('reason'))[0]]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $kind = $request->query('kind');
        $ponds = Ponds::all($business);
        $pond = $request->query('pond');

        return view('fish_daily::costs.create', $this->choicesFor($business) + ['kind' => is_string($kind) && isset(PondCosts::KINDS[$kind]) ? $kind : null, 'ponds' => $ponds, 'ticked' => is_string($pond) && $ponds->has($pond) ? [$pond] : ($ponds->count() === 1 ? $ponds->keys()->all() : []), 'cycles' => Ponds::endedOptions($ponds), 'today' => FishDailySettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(PondCostRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = $this->business();
            $v = $request->values();
            $voucher = PondCosts::write($business, $v, (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.costs')->with('success', __('fish_daily.costs.done', ['sum' => Money::show((int) $voucher->total_paisa)]).Ponds::overText($business, $v));
        });
    }

    public function undo(Request $request, string $cost): RedirectResponse
    {
        [$least, $most] = (array) LivestockSettings::get('reason');
        $v = $request->validate(['reason' => ['required', 'min:'.$least, ...FieldRules::shortText($most)]], attributes: (array) __('fish_daily.fields'));

        return $this->doing(function () use ($request, $cost, $v) {
            PondCosts::undo(PondCosts::find($this->business(), $cost), $v['reason'], (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.costs')->with('success', __('fish_daily.costs.undone'));
        });
    }
}
