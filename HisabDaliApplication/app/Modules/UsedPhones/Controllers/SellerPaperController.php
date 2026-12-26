<?php

namespace App\Modules\UsedPhones\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Models\UsedPhonePaper;
use App\Modules\UsedPhones\Support\SellerPapers;
use App\Modules\UsedPhones\Support\UsedSettings;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Page;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M63.04 The proof of who sold a used phone, behind commerce.phone_shop.used_paper.view: last four, the whole number once on a press, the picture, deleted for good; and whether the shop keeps such papers. Written by hand: one secret page (batch 38). */
class SellerPaperController extends Controller
{
    use PhoneShopPages;

    public function show(UsedPhone $usedPhone): Page
    {
        return self::page($usedPhone, false);
    }

    /** The whole number, written in the log. */
    public function number(UsedPhone $usedPhone): Page
    {
        $paper = self::paper($usedPhone);
        abort_if(blank($paper->nid_last4), 404);
        SellerPapers::seen($paper, 'nid');

        return self::page($usedPhone, true);
    }

    public function photo(UsedPhone $usedPhone): Response
    {
        return SellerPapers::show(self::paper($usedPhone));
    }

    /** For good; the form asks for a yes. */
    public function clear(Request $request, UsedPhone $usedPhone): RedirectResponse
    {
        $paper = self::paper($usedPhone);

        if (! $request->boolean('yes')) {
            return redirect()->route('panel.used_phones.papers', $usedPhone)->withErrors(['yes' => __('used_papers.errors.yes')]);
        }

        SellerPapers::clear($paper, 'asked');

        return redirect()->route('panel.used_phones.show', $usedPhone)->with('success', __('used_papers.done.removed'));
    }

    public function settings(): View
    {
        return view('used_phones::settings', ['set' => UsedSettings::of(self::business()), 'range' => UsedSettings::get('paper_months_range')]);
    }

    public function save(Request $request): RedirectResponse
    {
        $request->merge(['paper_months' => BanglaInput::digits($request->input('paper_months'))]);
        [$least, $most] = UsedSettings::get('paper_months_range');
        $v = $request->validate(['ask_paper' => ['required', 'boolean'], 'paper_months' => ['nullable', 'integer', 'min:'.$least, 'max:'.$most]], [], (array) __('used_papers.fields'));
        UsedSettings::save(self::business(), ['ask_paper' => (bool) $v['ask_paper']] + (filled($v['paper_months'] ?? null) ? ['paper_months' => (int) $v['paper_months']] : []));

        return ($request->boolean('back') ? back() : redirect()->route('panel.used_phones.settings'))->with('success', __('used_papers.done.settings'));
    }

    private static function paper(UsedPhone $phone): UsedPhonePaper
    {
        return $phone->paper()->first() ?? abort(404);
    }

    private static function page(UsedPhone $phone, bool $whole): Page
    {
        $paper = self::paper($phone);

        return response()->view('used_phones::seller_paper', ['phone' => $phone->load(['party', 'unit']), 'paper' => $paper, 'whole' => $whole, 'goes' => SellerPapers::goesOn(self::business(), $paper)])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
