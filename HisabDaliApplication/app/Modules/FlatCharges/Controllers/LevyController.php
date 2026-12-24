<?php

namespace App\Modules\FlatCharges\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatCharges\Requests\ChargeRequest;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Support\Funds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M50.02 Single dues: a repair, water, the community hall; who has paid it. Written by hand: agreements of RegularDues, no table of its own (batch 31). */
class LevyController extends Controller
{
    use ChargePages;

    public function index(): View
    {
        return view('flat_charges::levies', $this->page('levies') + ['levies' => Levies::all(self::business()), 'funds' => Funds::names(self::business())]);
    }

    /** ?title= and ?fund_id= fill in the form (big repairs, M50.04). */
    public function create(Request $request): View
    {
        $fund = $request->query('fund_id');

        return view('flat_charges::levy_form', $this->page('levies') + ['rows' => ChargeList::rows(self::business()), 'today' => FlatSettings::today(), 'key' => (string) Str::uuid(), 'title' => mb_substr(self::words($request, 'title'), 0, 100), 'fund' => is_string($fund) && Str::isUuid($fund) ? $fund : null]);
    }

    public function store(ChargeRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = self::business();
            $sums = self::sums($request, (string) $request->validated('way'));
            $flats = Flats::active($business)->filter(fn (Flat $f) => isset($sums[(string) $f->getKey()]));
            $id = Charges::extra($business, $flats, $sums, (string) $request->validated('day'), (string) $request->validated('title'), $request->validated('fund_id') ?: null, (string) $request->user()->getKey(), $request->key());

            return redirect()->route('panel.flat_charges.levy', $id)->with('success', __('flat_charges.done.levy'));
        }, route('panel.flat_charges.levies.create'));
    }

    public function show(string $levy): View
    {
        $business = self::business();
        $found = Levies::find($business, $levy) ?? abort(404);
        $flats = Flat::query()->whereIn('asset_id', $found->rows->pluck('flat_id'))->with('peopleNow.party')->get()->keyBy(fn (Flat $f) => (string) $f->getKey());

        return view('flat_charges::levy', $this->page('levies') + ['levy' => $found, 'flats' => $flats, 'order' => Flats::sorted($flats)->map(fn (Flat $f) => (string) $f->getKey())->flip(), 'fund' => $found->fund_id === null ? null : Funds::name($found->fund_id)]);
    }

    public function cancel(ChargeRequest $request, string $levy): RedirectResponse
    {
        return $this->doing(function () use ($request, $levy) {
            Levies::cancel(self::business(), $levy, $request->validated('flat') ?: null, (string) $request->validated('reason'));

            return redirect()->route('panel.flat_charges.levies')->with('success', __('flat_charges.done.levy_cancelled'));
        }, route('panel.flat_charges.levy', $levy));
    }
}
