<?php

namespace App\Modules\PressRates\Controllers;

use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\Rates;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.02 What the pages of papers, machines and work after the printing share; the list is self::LIST (Rates::LISTS). Added by hand (batch 28). */
trait KeepsList
{
    private function rows(Request $request): View
    {
        [$on, $off] = Rates::of(CurrentBusiness::get(), self::LIST, true)->partition(fn (Model $row) => $row->active);
        $showOff = $request->query('show') === 'off';

        return view('press_rates::lists.index', ['list' => self::LIST, 'rows' => ($showOff ? $off : $on)->values(), 'showOff' => $showOff, 'offCount' => $off->count()]);
    }

    private function form(Model $row): View
    {
        return view('press_rates::lists.form', ['list' => self::LIST, 'row' => $row, 'items' => self::LIST === 'papers' ? Rates::items(CurrentBusiness::get()) : []]);
    }

    /** @param array<string, mixed> $values */
    private function keep(?Model $given, array $values): RedirectResponse
    {
        try {
            $row = Rates::save(CurrentBusiness::get(), self::LIST, $given, $values);
        } catch (PressException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('panel.press_rates.index')->with('success', __($given === null ? 'ui.saved' : 'ui.updated', ['item' => $row->label()]));
    }

    private function turn(Model $given, bool $on): RedirectResponse
    {
        try {
            Rates::setActive($given, $on);
        } catch (PressException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.press_'.self::LIST.'.index')->with('success', __('press_rates.done.'.($on ? 'on' : 'off'), ['name' => $given->label()]));
    }
}
