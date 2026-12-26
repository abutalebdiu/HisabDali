<?php

namespace App\Modules\ColdRooms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdLots\Support\Farmers;
use App\Modules\ColdRooms\Requests\ColdSeasonRequest;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\ColdRooms\Support\SaysNo;
use App\Modules\ColdRooms\Support\Seasons;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M61.02, M61.03 The seasons of the storage with the rent of a sack, and its own rules. Written by hand: a season is one small page with its list of rates, not a table with forms. Added by hand (batch 37). */
class ColdSeasonController extends Controller
{
    use SaysNo;

    public function index(): View
    {
        $b = CurrentBusiness::get();
        $today = ColdLots::today();
        $next = (int) substr($today, 0, 4) + (substr($today, 5, 2) >= '11' ? 1 : 0);

        return view('cold_rooms::seasons.index', ['seasons' => Seasons::all($b), 'current' => Seasons::current($b)?->getKey(), 'today' => $today, 'settings' => ColdSettings::of($b), 'mayManage' => Access::allows('agri.rice_mill.storage.manage'), 'next' => $next]);
    }

    public function store(ColdSeasonRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $season = Seasons::save(CurrentBusiness::get(), null, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_seasons.show', $season)->with('success', __('cold_seasons.saved'));
        });
    }

    public function show(string $season): View
    {
        $b = CurrentBusiness::get();
        $row = Seasons::find($b, $season);

        return view('cold_rooms::seasons.show', ['season' => $row, 'farmers' => Access::allows('agri.rice_mill.storage.manage') ? Farmers::options() : [], 'mayManage' => Access::allows('agri.rice_mill.storage.manage'), 'ceilings' => $row->rates->mapWithKeys(fn ($r) => [(string) $r->getKey() => Seasons::ceiling($r->goods, $r->rent_paisa, $r->sack_kilos === null ? null : (float) $r->sack_kilos)])->filter()->all()]);
    }

    public function update(ColdSeasonRequest $request, string $season): RedirectResponse
    {
        return $this->doing(function () use ($request, $season) {
            $b = CurrentBusiness::get();
            Seasons::save($b, Seasons::find($b, $season), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_seasons.show', $season)->with('success', __('cold_seasons.saved'));
        });
    }

    public function destroy(string $season): RedirectResponse
    {
        return $this->doing(function () use ($season) {
            $b = CurrentBusiness::get();
            Seasons::remove($b, Seasons::find($b, $season));

            return redirect()->route('panel.cold_seasons.index')->with('success', __('cold_seasons.gone'));
        });
    }

    public function storeRate(ColdSeasonRequest $request, string $season): RedirectResponse
    {
        return $this->doing(function () use ($request, $season) {
            $b = CurrentBusiness::get();
            Seasons::rate($b, Seasons::find($b, $season), $request->rate(), (string) $request->user()->getKey());

            return redirect()->route('panel.cold_seasons.show', $season)->with('success', __('cold_seasons.rate_saved'));
        });
    }

    public function destroyRate(string $season, string $rate): RedirectResponse
    {
        $b = CurrentBusiness::get();
        Seasons::removeRate($b, Seasons::find($b, $season), $rate);

        return redirect()->route('panel.cold_seasons.show', $season)->with('success', __('cold_seasons.rate_gone'));
    }

    public function settings(ColdSeasonRequest $request): RedirectResponse
    {
        $b = CurrentBusiness::get();
        ColdSettings::save($b, array_map(intval(...), $request->validated()));
        Audit::record('agri.rice_mill.storage.settings', null, summary: (string) __('cold_seasons.audit.settings', [], 'bn'), meta: ColdSettings::of($b), business: $b);

        return redirect()->route('panel.cold_seasons.index')->with('success', __('cold_seasons.rules_saved'));
    }
}
