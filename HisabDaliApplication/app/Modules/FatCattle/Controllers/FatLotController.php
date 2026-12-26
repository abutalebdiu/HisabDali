<?php

namespace App\Modules\FatCattle\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Requests\FatLotRequest;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M59.01 Lots of animals: list, search, add, view, edit and delete. Generated with hisab:crud, changed by hand (batch 36). */
class FatLotController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? $request->query('q') : '';
        $fatLots = FatLot::query()->search($search)->withCount('animals')->orderBy('starts_on', 'desc')->orderBy('name')->paginate(config('hisabdali.lists.per_page'))->withQueryString();

        return view('fat_cattle::fat_lots.index', ['fatLots' => $fatLots, 'search' => $search]);
    }

    public function create(): View
    {
        return view('fat_cattle::fat_lots.create', ['fatLot' => new FatLot]);
    }

    public function store(FatLotRequest $request): RedirectResponse
    {
        FatLot::create($request->validated());

        return redirect()->route('panel.fat_lots.index')->with('success', __('ui.saved', ['item' => __('fat_lots.singular')]));
    }

    public function show(FatLot $fatLot): View
    {
        return view('fat_cattle::fat_lots.show', ['fatLot' => $fatLot->loadCount('animals')]);
    }

    public function edit(FatLot $fatLot): View
    {
        return view('fat_cattle::fat_lots.edit', ['fatLot' => $fatLot]);
    }

    public function update(FatLotRequest $request, FatLot $fatLot): RedirectResponse
    {
        $fatLot->update($request->validated());

        return redirect()->route('panel.fat_lots.show', $fatLot)->with('success', __('ui.updated', ['item' => __('fat_lots.singular')]));
    }

    public function destroy(FatLot $fatLot): RedirectResponse
    {
        try {
            // In a transaction of its own, so that a refusal of the database leaves the request usable.
            $fatLot->getConnection()->transaction(fn () => $fatLot->delete());
        } catch (QueryException $e) {
            if ($e->getCode() === '23503') {
                return back()->with('error', __('fat_lots.in_use'));
            }

            throw $e;
        }

        return redirect()->route('panel.fat_lots.index')->with('success', __('ui.deleted', ['item' => __('fat_lots.singular')]));
    }
}
