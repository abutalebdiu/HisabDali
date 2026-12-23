<?php

namespace App\Modules\FreeMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FreeMoney\Models\FreeRate;
use App\Modules\FreeMoney\Requests\RateRequest;
use App\Modules\FreeMoney\Support\Rates;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M47.03 Rates that were written down and used; typed only, never fetched. Added by hand (batch 29). */
class FreeRateController extends Controller
{
    use ForWallets;

    public function index(Request $request): View
    {
        $currencies = array_diff_key(Fx::options(), [Fx::TAKA => 0]);
        $currency = is_string($request->query('currency')) && isset($currencies[$request->query('currency')]) ? (string) $request->query('currency') : null;

        return view('free_money::rates', ['rows' => Rates::rows(self::business(), $currency), 'currency' => $currency, 'currencies' => $currencies, 'today' => FreeSettings::today()]);
    }

    public function store(RateRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            Rates::note(self::business(), (string) $request->validated('currency'), (string) $request->validated('day'), (string) $request->validated('rate'), $request->validated('source'), (string) $request->user()->getKey());

            return redirect()->route('panel.free_wallets.rates')->with('success', __('free_money.done.rate'));
        });
    }

    public function destroy(FreeRate $rate): RedirectResponse
    {
        Rates::forget($rate);

        return redirect()->route('panel.free_wallets.rates')->with('success', __('free_money.done.rate_removed'));
    }
}
