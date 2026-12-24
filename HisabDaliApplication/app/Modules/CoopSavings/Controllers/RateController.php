<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Requests\SavingRequest;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\DuesSms;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.02 What the society sets: how much everybody saves, holidays, savings from before HisabDali, fines and paying back. Added by hand (batch 30). */
class RateController extends Controller
{
    use SavingPages;

    /** Everybody with what is agreed; who has nothing yet comes first and is ticked. */
    public function index(): View
    {
        $business = self::business();
        $set = CoopSettings::of($business);

        return view('coop_savings::rates', $this->page('rates') + ['rows' => SheetList::rows($business, Members::active($business), CoopSettings::today())->sortBy(fn (object $r) => [($r->state['now'] ?? null) === null ? 0 : 1, $r->number ?? PHP_INT_MAX])->values(),
            'usual' => $set['saving_usual_paisa'], 'freq' => $set['saving_freq'], 'today' => CoopSettings::today()]);
    }

    public function store(SavingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $sum = (int) $request->paisa('sum');
            $n = Rates::many(self::business(), array_map(strtolower(...), $v['pick']), $sum, $v['freq'], $v['from'], (string) $request->user()->getKey());
            $request->boolean('usual') && CoopSettings::save(self::business(), ['saving_usual_paisa' => $sum, 'saving_freq' => $v['freq']]);

            return redirect()->route('panel.coop_savings.rates')->with('success', $n > 0 ? __('coop_savings.done.rates', ['n' => Display::number($n)]) : __('coop_savings.done.rates_same'));
        }, route('panel.coop_savings.rates'));
    }

    public function holiday(): View
    {
        return view('coop_savings::holiday', $this->page('rates') + ['today' => CoopSettings::today()]);
    }

    public function storeHoliday(SavingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $n = Rates::letOffAll(self::business(), $v['from'], $v['until'], $request->boolean('back') ? null : (string) $v['why'], $v['group'] ?? null);

            return redirect()->route('panel.coop_savings.holiday')->with('success', __('coop_savings.done.'.($request->boolean('back') ? 'holiday_back' : 'holiday'), ['n' => Display::number($n)]));
        }, route('panel.coop_savings.holiday'));
    }

    /** What members had saved before HisabDali; who has it already is not on the page. */
    public function old(Request $request): View
    {
        $business = self::business();
        [$group, $words] = $this->filter($request);
        $have = CoopSavingRow::query()->where('way', CoopSavingRow::OLD)->standing()->select('party_id');

        return view('coop_savings::old', $this->page('rates') + ['people' => SheetList::query($business, $group, $words)->whereNotIn('parties.id', $have)->paginate(SheetList::PAGE)->withQueryString(), 'written' => (clone $have)->distinct()->count('party_id'), 'group' => $group, 'words' => $words, 'today' => CoopSettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function storeOld(SavingRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $sheet = Collect::old(self::business(), $request->rows(), ['day' => $request->validated('day'), 'key' => $request->key()], (string) $request->user()->getKey());

            return redirect()->route('panel.coop_savings.sheet', $sheet)->with('success', __('coop_savings.done.old'));
        }, route('panel.coop_savings.old'));
    }

    public function settings(): View
    {
        $business = self::business();

        return view('coop_savings::settings', $this->page('rates') + ['set' => CoopSettings::of($business), 'sms' => ['text' => $text = DuesSms::sms($business, 200_00), 'parts' => SmsText::segments($text), 'balance' => SmsWallet::balance($business)]]);
    }

    public function updateSettings(SavingRequest $request): RedirectResponse
    {
        $kind = $request->validated('fine_kind') ?: null;
        CoopSettings::save(self::business(), ['fine_kind' => $kind, 'fine_paisa' => $kind === null ? null : $request->paisa('fine_paisa'), 'fine_after' => (int) $request->validated('fine_after'), 'fine_most_paisa' => $kind === null ? null : $request->paisa('fine_most_paisa'), 'fine_reason' => $request->boolean('fine_reason'),
            'back_approve_paisa' => $request->paisa('back_approve_paisa'), 'remind_sms' => $request->boolean('remind_sms')]);

        return redirect()->route('panel.coop_savings.settings')->with('success', __('coop_savings.done.settings'));
    }
}
