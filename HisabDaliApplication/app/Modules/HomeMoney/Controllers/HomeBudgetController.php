<?php

namespace App\Modules\HomeMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budgets\Requests\BudgetRequest;
use App\Modules\Budgets\Support\BudgetException;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Budgets\Support\Months;
use App\Modules\HomeMoney\Support\BudgetWords;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M52.02 A first budget in two minutes: a few headings with a round proposal, one press. Saved by the module Budgets like any other. Written by hand (batch 32). */
class HomeBudgetController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $business = CurrentBusiness::get();
        $month = Months::now();

        // There is one already: its own page changes it.
        if (Budgets::lines((string) $business->getKey(), $month) !== []) {
            return redirect()->route('panel.budgets.edit', ['month' => $month]);
        }

        return view('home_money::first_budget', ['rows' => BudgetWords::first($business), 'month' => $month]);
    }

    public function store(BudgetRequest $request): RedirectResponse
    {
        $amounts = array_filter($request->amounts());

        if ($amounts === []) {
            return back()->withInput()->withErrors(['amounts' => __('home_money.first_budget.none')]);
        }

        try {
            Budgets::save(CurrentBusiness::get(), $request->month(), null, $amounts, null, (string) $request->user()->getKey());
        } catch (BudgetException $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return redirect()->route('panel.budgets.index', ['month' => $request->month()])->with('success', __('home_money.first_budget.done'));
    }
}
