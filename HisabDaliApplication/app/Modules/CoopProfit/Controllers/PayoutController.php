<?php

namespace App\Modules\CoopProfit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopProfit\Requests\ProfitRequest;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitSettings;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.05 Giving shared profit: who has not got it yet, the sheet to sign on, what was given with its receipts, and the cooperative development fund. Added by hand (batch 31). */
class PayoutController extends Controller
{
    use CoopPages;

    /** ?party=… for one member, from the member's page. */
    public function index(Request $request): View
    {
        $business = self::business();
        $words = self::words($request);
        $one = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;
        $all = Payouts::waiting($business, $words)->when($one !== null, fn ($c) => $c->filter(fn (object $r) => (string) $r->party->getKey() === $one)->values());
        $page = new LengthAwarePaginator($all->forPage($at = max(1, (int) $request->query('page', 1)), $per = (int) ProfitSettings::get('per_page'))->values(), $all->count(), $per, $at, ['path' => route('panel.coop_profit.pay'), 'query' => array_filter(['q' => $words, 'party' => $one])]);
        $accounts = MoneyAccounts::options();

        return view('coop_profit::pay', ['rows' => $page, 'total' => (int) $all->sum('paisa'), 'words' => $words, 'one' => $one, 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => CoopSettings::today(), 'formKey' => (string) Str::uuid(), 'fundKey' => (string) Str::uuid(), 'fund' => Payouts::fund($business), 'may' => self::may()]);
    }

    public function store(ProfitRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $made = Payouts::pay(self::business(), $request->sums(), $request->paying(), (string) $request->user()->getKey());

            return redirect()->to(count($made) === 1 ? route('panel.coop_profit.receipt', $made[0]) : route('panel.coop_profit.given'))->with('success', __('coop_profit.done.paid', ['n' => Display::number(count($made))]));
        }, $this->back($request));
    }

    /** What the law sends to the cooperative development fund. */
    public function fund(ProfitRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            Payouts::payFund(self::business(), Money::toPaisa((string) $request->validated('sum')), $request->paying(), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.given')->with('success', __('coop_profit.done.fund'));
        }, route('panel.coop_profit.pay').'#fund');
    }

    /** The sheet to sign on: who has still to get how much. */
    public function paper(): View
    {
        $layout = PrintLayout::for(self::business(), 'invoice', null, 'a4');

        return view('coop_profit::print.sign', ['layout' => $layout, 'title' => __('coop_profit.sign.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, CoopSettings::today()), 'rows' => Payouts::waiting(self::business())]);
    }

    public function given(): View
    {
        return view('coop_profit::given', ['rows' => Payouts::given(self::business())->paginate((int) CoopSettings::get('per_page')), 'mayUndo' => self::may() && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse())]);
    }

    public function receipt(Request $request, string $voucher): View
    {
        $voucher = $this->find($voucher);
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('coop_profit::print.receipt', ['layout' => $layout, 'title' => __('coop_profit.receipt.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $voucher->number), 'docDate' => PrintLayout::date($layout, $voucher->voucher_date), 'voucher' => $voucher, 'paper' => $paper,
            'number' => $voucher->party === null ? null : Members::number($voucher->party), 'left' => $voucher->party === null ? Payouts::fund(self::business()) : Payouts::of($voucher->party)]);
    }

    public function undo(ProfitRequest $request, string $voucher): RedirectResponse
    {
        $voucher = $this->find($voucher);

        return $this->trying(function () use ($request, $voucher) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_profit.given')->with('success', __('coop_profit.done.given_undone'));
        }, route('panel.coop_profit.given'));
    }

    // ------------------------------------------------------------------ steps

    /** A payment of the open business, else 404. */
    private function find(string $id): Voucher
    {
        return Payouts::given(self::business())->whereKey($id)->first() ?? abort(404);
    }

    private function back(Request $request): string
    {
        $one = is_string($request->input('one')) && Str::isUuid($request->input('one')) ? $request->input('one') : null;

        return route('panel.coop_profit.pay', array_filter(['party' => $one, 'page' => max(1, (int) $request->input('page', 1)) > 1 ? (int) $request->input('page') : null]));
    }

    private static function may(): bool
    {
        return Access::allows('community.association.profit.manage');
    }
}
