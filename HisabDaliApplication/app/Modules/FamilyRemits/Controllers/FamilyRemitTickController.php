<?php

namespace App\Modules\FamilyRemits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Controllers\FamilyPages;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyMonth;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyRemits\Support\RemitBook;
use App\Modules\FamilyRemits\Support\RemitUses;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M53.04 "Paid from this money": many entries of a month ticked at once, and one tick taken off. Added by hand (batch 33). */
class FamilyRemitTickController extends Controller
{
    use FamilyPages;

    public function index(Request $request): View
    {
        self::sees();
        $now = substr(Family::today(), 0, 7);
        $said = is_string($request->query('month')) ? $request->query('month') : '';
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $said) === 1 && $said <= $now ? $said : $now;
        [$from, $until] = FamilyMonth::days($month);
        $first = collect(RemitBook::all(self::business()))->where('left', '>', 0)->min('day');
        // Before the first money with something left there is nothing to tick.
        $rows = $first === null || $first > $until ? [] : RemitBook::outgoing(self::business(), max($from, $first), $until);

        return view('family_remits::ticks', ['month' => $month, 'rows' => $rows, 'first' => $first, 'left' => RemitBook::left(self::business())] + FamilyMonth::around($month));
    }

    public function store(Request $request): RedirectResponse
    {
        self::sees();
        $data = $request->validate(['vouchers' => ['required', 'array', 'max:300'], 'vouchers.*' => ['uuid']], ['vouchers.required' => __('family_remits.errors.none_ticked')]);
        $done = RemitUses::tickMany(self::business(), $data['vouchers'], (string) $request->user()->getKey());
        $said = __('family_remits.done.ticked', ['n' => Display::number($done['ticked'])]).($done['left_out'] > 0 ? ' '.__('family_remits.done.left_out', ['n' => Display::number($done['left_out'])]) : '');

        return redirect()->route('panel.family_remits.ticks', array_filter(['month' => is_string($request->input('month')) ? $request->input('month') : null]))->with($done['ticked'] > 0 ? 'success' : 'error', $said);
    }

    public function untick(Request $request): RedirectResponse
    {
        self::sees();
        RemitUses::untick(self::business(), (string) $request->validate(['voucher' => ['required', 'uuid']])['voucher']);

        return back()->with('success', __('family_remits.done.unticked'));
    }

    private static function sees(): void
    {
        abort_unless(FamilyRights::mine()->seesAll(), 403);
    }
}
