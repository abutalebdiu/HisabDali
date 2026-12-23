<?php

namespace App\Modules\MarketPrices\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Imports\Support\ImportException;
use App\Modules\MarketPrices\Models\PriceFile;
use App\Modules\MarketPrices\Requests\PriceFileRequest;
use App\Modules\MarketPrices\Support\PriceException;
use App\Modules\MarketPrices\Support\PriceFiles;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M29.01 Prices from a CSV or Excel file: all rows right, or nothing is saved. Added by hand (batch 25). */
class PriceFileController extends Controller
{
    public function create(): View
    {
        return view('market_prices::admin.file', ['files' => PriceFile::query()->with('user')->latest()->limit(10)->get(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(PriceFileRequest $request): RedirectResponse
    {
        $file = $request->file('file');

        try {
            $found = PriceFiles::look($file->getRealPath(), $file->getClientOriginalExtension(), $request->boolean('far_ok'));
        } catch (PriceException|ImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if ($found['faults'] !== []) {
            return back()->with('price_faults', array_slice($found['faults'], 0, 100))->with('price_faults_count', count($found['faults']))->with('price_far', $found['far']);
        }

        if ($request->boolean('look')) {
            return back()->with('success', __('market_prices.done.file_fine', ['count' => Display::number(count($found['rows']))]));
        }

        try {
            $done = PriceFiles::save($found['rows'], $file->getClientOriginalName(), $request->user('admin'), $request->validated('form_key'));
        } catch (PriceException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('admin.market_prices.file')->with('success', __('market_prices.done.file', array_map(Display::number(...), $done)));
    }

    public function template(): Response
    {
        return response(PriceFiles::template(), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="hisabdali-market-prices.csv"']);
    }
}
