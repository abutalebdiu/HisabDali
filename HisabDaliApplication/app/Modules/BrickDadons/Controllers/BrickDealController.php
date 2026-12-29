<?php

namespace App\Modules\BrickDadons\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BrickDadons\Models\BrickDeal;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickDadons\Requests\DadonRequest;
use App\Modules\BrickDadons\Support\DadonBook;
use App\Modules\BrickDadons\Support\Deals;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\PrintTemplates\Support\PrintLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M72.03 What was agreed with a sardar for a season, and the paper both sign. Added by hand (batch 42). */
class BrickDealController extends Controller
{
    use DadonPages;

    /** ?sardar=…&season=… */
    public function create(Request $request): View
    {
        $business = self::business();
        $asked = is_string($request->query('sardar')) && Str::isUuid($request->query('sardar')) ? (string) $request->query('sardar') : null;
        $sardars = Sardars::query($business)->where('is_active', true)->with('party')->get()->sortBy(fn (BrickSardar $s) => $s->party?->name);

        return view('brick_dadons::deals.form', ['deal' => new BrickDeal, 'sardars' => $sardars->mapWithKeys(fn (BrickSardar $s) => [(string) $s->getKey() => (string) $s->party?->name])->all(), 'sardar' => $sardars->first(fn (BrickSardar $s) => (string) $s->getKey() === $asked), 'seasons' => Seasons::options($business), 'season' => Seasons::open($business)?->operation_id, 'setsRate' => DadonRequest::setsRate(), 'today' => DadonBook::today()]);
    }

    public function store(DadonRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $deal = Deals::save(self::business(), null, $request->deal(), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_sardars.show', $deal->sardar_id)->with('success', __('brick_dadons.done.deal'));
        });
    }

    public function edit(BrickDeal $brickDeal): View
    {
        self::own($brickDeal);

        return view('brick_dadons::deals.form', ['deal' => $brickDeal->load(['sardar.party', 'season']), 'sardars' => [], 'sardar' => $brickDeal->sardar, 'seasons' => [], 'season' => null, 'setsRate' => DadonRequest::setsRate(), 'today' => DadonBook::today()]);
    }

    public function update(DadonRequest $request, BrickDeal $brickDeal): RedirectResponse
    {
        self::own($brickDeal);

        return $this->doing(function () use ($request, $brickDeal) {
            Deals::save(self::business(), $brickDeal, $request->deal(), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_sardars.show', $brickDeal->sardar_id)->with('success', __('brick_dadons.done.deal'));
        });
    }

    public function destroy(BrickDeal $brickDeal): RedirectResponse
    {
        self::own($brickDeal);
        // It takes a rate of the wages away.
        abort_unless($brickDeal->rate_paisa === null || DadonRequest::setsRate(), 403);

        return $this->doing(function () use ($brickDeal) {
            Deals::delete($brickDeal);

            return redirect()->route('panel.brick_sardars.show', $brickDeal->sardar_id)->with('success', __('brick_dadons.done.deal_deleted'));
        });
    }

    /** What was agreed for a season and what was given ahead for it, for both to sign. Never a mobile number. */
    public function paper(BrickSardar $brickSardar, string $operation): View
    {
        self::own($brickSardar);
        $business = self::business();
        $season = Seasons::ofOperation($business, $operation) ?? abort(404);
        $layout = PrintLayout::for($business, 'receipt', null, 'a4');

        return view('brick_dadons::deals.paper', ['layout' => $layout, 'title' => __('brick_dadons.paper.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, DadonBook::today()), 'sardar' => $brickSardar->load('party'), 'season' => $season,
            'deals' => Deals::of($business, (string) $season->operation_id, $brickSardar), 'rows' => DadonBook::rows($business, (string) $season->operation_id, (string) $brickSardar->party_id), 'wages' => self::seesWages()]);
    }
}
