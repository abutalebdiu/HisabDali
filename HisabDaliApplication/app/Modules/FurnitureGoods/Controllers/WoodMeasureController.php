<?php

namespace App\Modules\FurnitureGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\FurnitureGoods\Models\FurnitureTally;
use App\Modules\FurnitureGoods\Requests\WoodMeasureRequest;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use App\Modules\FurnitureGoods\Support\FurnitureException;
use App\Modules\FurnitureGoods\Support\FurniturePapers;
use App\Modules\FurnitureGoods\Support\FurnitureSettings;
use App\Modules\FurnitureGoods\Support\Tallies;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M71.02 "কাঠ মাপা": rows of logs or planks to cubic feet, kept as a paper that can be printed and fills a purchase. Added by hand (batch 42). */
class WoodMeasureController extends Controller
{
    use FurnitureRefuses;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $kind = old('kind', $request->query('kind'));
        $kind = $kind === FurnitureTally::PLANK ? FurnitureTally::PLANK : FurnitureTally::LOG;

        return view('furniture_goods::furniture_goods.measure', [
            'kind' => $kind, 'reckoned' => $this->reckoned($kind), 'today' => FurnitureSettings::today(), 'items' => FurnitureBook::options($b, Tallies::goodKinds($kind)), 'suppliers' => Costs::suppliers($b), 'mayWrite' => Access::allows('commerce.furniture.make.record'), 'formKey' => (string) Str::uuid(),
            'count' => max((int) FurnitureSettings::get('tally_rows'), min((int) FurnitureSettings::get('tally_max'), is_array(old('rows')) ? count(old('rows')) + 1 : 0)),
            'papers' => Tallies::query($b)->with(['item', 'party'])->orderByDesc('day')->orderByDesc('created_at')->paginate((int) FurnitureSettings::get('per_page'))->withQueryString(),
        ]);
    }

    /** With "look" only the figures: nothing is kept. */
    public function store(WoodMeasureRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            if ($request->validated('look')) {
                Tallies::reckon((string) $request->validated('kind'), (array) $request->validated('rows', []));

                return redirect()->to(route('panel.furniture_goods.measure', ['kind' => $request->validated('kind')]).'#total')->withInput();
            }

            $tally = Tallies::save(CurrentBusiness::get(), $request->validated() + ['rows' => []], (string) $request->user()->getKey());

            return redirect()->route('panel.furniture_goods.tally', $tally)->with('success', __('furniture_goods.measure.saved'));
        });
    }

    public function show(string $tally): View
    {
        $row = Tallies::find(CurrentBusiness::get(), $tally);

        return view('furniture_goods::furniture_goods.tally', ['tally' => $row, 'buy' => Route::has('panel.purchases.create') && Access::allows('core.purchase.purchase.create') ? route('panel.purchases.create', array_filter(['item' => $row->item_id, 'qty' => $row->item_id === null ? null : Num::format(Num::parse((string) $row->total_cft, Num::QTY), Num::QTY), 'party' => $row->party_id])) : null, 'mayWrite' => Access::allows('commerce.furniture.make.record')]);
    }

    public function paper(string $tally): View
    {
        $b = CurrentBusiness::get();
        $row = Tallies::find($b, $tally);

        return view('furniture_goods::print.tally', ['layout' => FurniturePapers::layout($b), 'title' => __('furniture_goods.measure.paper.'.$row->kind), 'docNumber' => '', 'docDate' => Display::date($row->day), 'tally' => $row]);
    }

    public function destroy(string $tally): RedirectResponse
    {
        Tallies::remove(Tallies::find(CurrentBusiness::get(), $tally));

        return redirect()->route('panel.furniture_goods.measure')->with('success', __('furniture_goods.measure.removed'));
    }

    /** What the rows on the form are, when they can be read. @return array{rows: array<int|string, array<string, mixed>>, pieces: int, cft: int}|null */
    private function reckoned(string $kind): ?array
    {
        if (! is_array(old('rows'))) {
            return null;
        }

        try {
            return Tallies::reckon($kind, old('rows'));
        } catch (FurnitureException) {
            return null;
        }
    }
}
