<?php

namespace App\Modules\Hatchery\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Models\HatchCost;
use App\Modules\Hatchery\Models\HatchRun;
use App\Modules\Hatchery\Requests\HatchCostRequest;
use App\Modules\Hatchery\Support\Broods;
use App\Modules\Hatchery\Support\HatchCosts;
use App\Modules\Hatchery\Support\Rounds;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\LivestockBooks\Requests\UndoTradeRequest;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.05 What was used for a round or for the brood fish: out of the store, bought, or only in words. Added by hand (batch 47). */
class HatchCostController extends Controller
{
    use HatchPages;

    public function create(Request $request, string $on, string $of): View
    {
        $row = $this->of($on, $of);
        abort_if($row instanceof HatchRun && $row->state === HatchRun::CANCELLED, 404);
        $items = StockPick::items($this->business());
        $sources = HatchCostRequest::sources();
        $source = $request->query('source');
        $stores = $items === [] ? [] : Stores::options($this->business());

        return view('hatchery::costs.create', [
            'on' => $on, 'of' => $row, 'items' => $items, 'sources' => $items === [] ? array_values(array_diff($sources, [HatchCost::STOCK])) : $sources, 'source' => in_array($source, $sources, true) ? $source : null, 'stores' => count($stores) > 1 ? $stores : [], 'formKey' => (string) Str::uuid(),
        ] + $this->pays());
    }

    public function store(HatchCostRequest $request, string $on, string $of): RedirectResponse
    {
        return $this->doing(function () use ($request, $on, $of) {
            HatchCosts::write($row = $this->of($on, $of), $request->details(), (string) $request->user()->getKey());

            return $this->home($row)->with('success', __('hatchery.done.cost'));
        });
    }

    public function undo(UndoTradeRequest $request, string $cost): RedirectResponse
    {
        if (($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $cost) {
            HatchCosts::undo($row = HatchCosts::find($this->business(), $cost), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return $this->home($row->run ?? $row->brood)->with('success', __('hatchery.done.undone'));
        });
    }

    private function of(string $on, string $id): HatchRun|HatchBrood
    {
        return $on === 'round' ? Rounds::find($this->business(), $id) : Broods::find($this->business(), $id);
    }

    private function home(HatchRun|HatchBrood $of): RedirectResponse
    {
        return redirect()->route($of instanceof HatchRun ? 'panel.hatchery.rounds.show' : 'panel.hatchery.broods.show', $of);
    }
}
