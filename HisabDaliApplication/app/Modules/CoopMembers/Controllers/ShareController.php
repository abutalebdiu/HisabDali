<?php

namespace App\Modules\CoopMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Models\CoopShareMove;
use App\Modules\CoopMembers\Requests\ShareRequest;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\MemberList;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\ShareKeeper;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopMembers\Support\Types\CoopJoinType;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.01 Admission fee and shares of a member: take, hand over, give back, receipt, certificate and the register. Added by hand (batch 30). */
class ShareController extends Controller
{
    use CoopPages;

    public function take(Party $party): View
    {
        $business = self::business();
        $party = self::member($party);
        $accounts = MoneyAccounts::options();

        return view('coop_members::take', [
            'party' => $party, 'now' => Members::isActive($party), 'shares' => Shares::figures($party), 'feeLeft' => Shares::feeLeft($business, $party), 'price' => CoopSettings::sharePrice($business, CoopSettings::today()), 'settings' => CoopSettings::of($business),
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => CoopSettings::today(), 'key' => (string) Str::uuid(), 'oldKey' => (string) Str::uuid(), 'mayOld' => Access::allows('community.association.share.manage'),
        ]);
    }

    public function storeTake(ShareRequest $request, Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($request, $party) {
            $v = $request->validated();
            $business = self::business();
            $voucher = Shares::take($business, $party, ['day' => $v['day'], 'account_id' => $v['account_id'], 'key' => $v['form_key'], 'fee' => (int) $request->paisa('fee'), 'count' => (int) ($v['count'] ?? 0), 'paid' => $request->paisa('paid'), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());

            return $this->receiptOf($voucher, 'taken', $party);
        }, route('panel.coop_members.take', $party));
    }

    public function storeOld(ShareRequest $request, Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($request, $party) {
            $v = $request->validated();

            try {
                $voucher = Shares::old(self::business(), $party, ['day' => $v['old_day'], 'key' => $v['old_key'], 'count' => (int) $v['old_count'], 'paid' => (int) $request->paisa('old_paid')], (string) $request->user()->getKey());
            } catch (CoopException $e) {
                // The form on the page has names of its own.
                throw in_array($e->field, ['count', 'paid'], true) ? new CoopException($e->reason, $e->values, 'old_'.$e->field) : $e;
            }

            return $this->receiptOf($voucher, 'old', $party);
        }, route('panel.coop_members.take', $party).'#old');
    }

    public function hand(Party $party): View
    {
        $party = self::member($party);
        $members = Members::options(self::business());
        unset($members[(string) $party->getKey()]);

        return view('coop_members::hand', ['party' => $party, 'shares' => Shares::figures($party), 'members' => $members, 'today' => CoopSettings::today(), 'key' => (string) Str::uuid()]);
    }

    public function storeHand(ShareRequest $request, Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($request, $party) {
            $v = $request->validated();
            $to = Members::find(self::business(), $v['to']) ?? throw new CoopException('member', [], 'to');
            $voucher = Shares::handOver(self::business(), $party, $to, ['day' => $v['day'], 'key' => $v['form_key'], 'count' => (int) $v['count'], 'approved_on' => $v['approved_on'], 'approved_words' => $v['approved_words'], 'note' => $v['note'] ?? null], (string) $request->user()->getKey());

            return $this->receiptOf($voucher, 'handed', $to);
        }, route('panel.coop_members.hand', $party));
    }

    public function back(Party $party): View
    {
        $party = self::member($party);
        $accounts = MoneyAccounts::options();

        return view('coop_members::back', ['party' => $party, 'shares' => Shares::figures($party), 'kind' => CoopSettings::of(self::business())['kind'], 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => CoopSettings::today(), 'key' => (string) Str::uuid()]);
    }

    public function storeBack(ShareRequest $request, Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($request, $party) {
            $v = $request->validated();
            $voucher = Shares::giveBack(self::business(), $party, ['day' => $v['day'], 'account_id' => $v['account_id'], 'key' => $v['form_key'], 'count' => (int) $v['count'], 'yes' => $request->boolean('yes'), 'note' => $v['note'] ?? null], (string) $request->user()->getKey());

            return $this->receiptOf($voucher, 'back', $party);
        }, route('panel.coop_members.back', $party));
    }

    /** The paper of one voucher: a small slip or A5, and words to copy. */
    public function receipt(Request $request, Voucher $voucher): View
    {
        abort_unless(in_array($voucher->voucher_type, ShareKeeper::TYPES, true) && $voucher->party !== null, 404);
        $business = self::business();
        $paper = $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5';
        $layout = PrintLayout::for($business, 'receipt', null, $paper);
        $voucher->load(['lines.account', 'creator']);
        $rows = ShareKeeper::rows($voucher)->load('other');
        $kind = $voucher->voucher_type === 'coop_share_back' ? 'back' : CoopJoinType::kind($voucher);
        $got = $rows->first(fn (CoopShareMove $m) => (string) $m->party_id === (string) $voucher->party_id);

        return view('coop_members::print.receipt', [
            'layout' => $layout, 'title' => __('coop_members.receipt.'.($kind === 'take' ? 'title' : 'title_'.$kind), [], $layout['language']), 'docNumber' => (string) $voucher->number, 'docDate' => PrintLayout::date($layout, $voucher->voucher_date),
            'voucher' => $voucher, 'kind' => $kind, 'row' => $got, 'giver' => $rows->first(fn (CoopShareMove $m) => $m->kind === CoopShareMove::HAND_OUT)?->party, 'sums' => MemberList::sums($voucher), 'number' => People::row($voucher->party)->number, 'mayUndo' => $voucher->isPosted() && self::mayUndo(),
            'account' => $voucher->lines->firstWhere('line_kind', VoucherLine::PAYMENT)?->account?->label(), 'text' => __('coop_members.receipt.text', ['business' => $business->name, 'name' => $voucher->party->name, 'date' => Display::date($voucher->voucher_date), 'sum' => Money::show((int) $voucher->total_paisa), 'what' => MemberList::words($voucher, $got), 'number' => Display::digits((string) $voucher->number)]),
        ]);
    }

    public function undo(ShareRequest $request, Voucher $voucher): RedirectResponse
    {
        abort_unless(in_array($voucher->voucher_type, ShareKeeper::TYPES, true), 404);

        return $this->trying(function () use ($request, $voucher) {
            VoucherAccess::assertMayTakeBack();
            Vouchers::reverse($voucher, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_members.show', $voucher->party_id)->with('success', __('coop_members.done.undone'));
        }, route('panel.coop_members.show', $voucher->party_id));
    }

    public function certificate(Party $party): View|RedirectResponse
    {
        $party = self::member($party);
        $shares = Shares::figures($party);

        if ($shares['count'] === 0) {
            return redirect()->route('panel.coop_members.show', $party)->with('error', __('coop_members.certificate.none', ['name' => $party->name]));
        }

        $business = self::business();
        $layout = ['show_signature' => false] + PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('coop_members::print.certificate', ['layout' => $layout, 'title' => __('coop_members.certificate.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, now('Asia/Dhaka')),
            'party' => $party, 'shares' => $shares, 'number' => People::row($party)->number, 'row' => Members::row($party), 'settings' => CoopSettings::of($business), 'business' => $business]);
    }

    /** The register of shares; ?print=1 on paper, ?export=xlsx the file. */
    public function register(Request $request): View|Response
    {
        $business = self::business();
        $found = MemberList::register($business);
        $rows = array_map(MemberList::line(...), $found['rows']);

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);
            MemberList::left($business, 'exported', count($rows));

            return MemberList::file($business, $request->user(), (string) __('coop_members.shares.register'), MemberList::REGISTER, $rows, 'shares.xlsx');
        }

        if ($request->boolean('print')) {
            MemberList::left($business, 'printed', count($rows));

            return view('coop_members::print.list', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('coop_members.shares.register'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
                'rows' => $rows, 'columns' => MemberList::REGISTER, 'back' => route('panel.coop_members.shares'), 'total' => $found]);
        }

        $fifth = CoopSettings::registered($business) && $found['count'] >= (int) CoopSettings::get('fifth') ? array_filter($found['rows'], fn (array $r) => $found['count'] < $r['count'] * (int) CoopSettings::get('fifth')) : [];

        return view('coop_members::shares', ['found' => $found, 'fifth' => $fifth, 'export' => Access::allows('core.report.report.export')]);
    }

    /** On to the receipt; who may not see members goes back to where the money is taken. */
    private function receiptOf(Voucher $voucher, string $done, Party $party): RedirectResponse
    {
        $to = Access::allows('community.association.member.view') ? route('panel.coop_members.receipt', $voucher) : route('panel.coop_members.take', $party);

        return redirect()->to($to)->with('success', __('coop_members.done.'.$done).(Shares::overFifth(self::business(), $party) ? ' '.__('coop_members.shares.fifth', ['name' => $party->name]) : ''));
    }
}
