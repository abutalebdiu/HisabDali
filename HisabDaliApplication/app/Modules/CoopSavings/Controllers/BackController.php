<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Requests\SavingRequest;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M49.02 Savings paid back: the list, the yes of a second person, the slip, taking back. Added by hand (batch 30). */
class BackController extends Controller
{
    use SavingPages;

    public function index(): View
    {
        $backs = CoopSavingBack::query()->with(['party', 'account', 'voucher', 'asker', 'answerer'])->orderByRaw("state <> 'waiting'")->orderByDesc('day')->orderByDesc('created_at')->paginate((int) CoopSettings::get('per_page'));
        $open = $backs->getCollection()->where('state', CoopSavingBack::WAITING);

        return view('coop_savings::backs', $this->page('backs') + ['backs' => $backs, 'balances' => Savings::balances(self::business(), $open->pluck('party_id')->map(strval(...))->values()->all()), 'loans' => ! Access::allows('community.association.loan.view') ? [] : $open->mapWithKeys(fn (CoopSavingBack $b) => [(string) $b->getKey() => PayBacks::loan($b->party)])->all(),
            'me' => (string) auth()->id(), 'mayUndo' => self::mayUndo()]);
    }

    public function approve(Request $request, CoopSavingBack $back): RedirectResponse
    {
        return $this->doing(function () use ($request, $back) {
            PayBacks::approve($back, (string) $request->user()->getKey());

            return redirect()->route('panel.coop_savings.backs')->with('success', __('coop_savings.done.back_approved'));
        }, route('panel.coop_savings.backs'));
    }

    public function refuse(SavingRequest $request, CoopSavingBack $back): RedirectResponse
    {
        return $this->doing(function () use ($request, $back) {
            PayBacks::refuse($back, $request->validated('words'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_savings.backs')->with('success', __('coop_savings.done.back_refused'));
        }, route('panel.coop_savings.backs'));
    }

    public function slip(CoopSavingBack $back): View
    {
        abort_unless($back->state === CoopSavingBack::PAID, 404);
        $back->load(['party', 'account', 'voucher']);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('coop_savings::print.back', ['layout' => $layout, 'title' => __('coop_savings.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $back->voucher->number), 'docDate' => PrintLayout::date($layout, $back->day), 'back' => $back, 'balance' => Savings::balance($back->party)]);
    }

    public function undo(SavingRequest $request, CoopSavingBack $back): RedirectResponse
    {
        abort_unless($back->state === CoopSavingBack::PAID, 404);

        return $this->doing(function () use ($request, $back) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($back->voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_savings.backs')->with('success', __('coop_savings.done.undone'));
        }, route('panel.coop_savings.backs'));
    }
}
