<?php

namespace App\Modules\MessMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMoney\Requests\MessCashRequest;
use App\Modules\MessMoney\Support\MemberAccount;
use App\Modules\MessMoney\Support\MessBooks;
use App\Modules\MessMoney\Support\MessCash;
use App\Modules\MessMoney\Support\Months;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M54.04 Money the members give and get back (/panel/mess_money), with a
 * receipt for each, and the page of the own account of a member with a login
 * (/panel/mess_money/mine). By hand: an entry is a voucher and has no table of
 * its own. Added by hand (batch 33).
 */
class MessCashController extends Controller
{
    use MessMoneyPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $month = self::month($request);
        [$from, $until] = Mess::days($month);
        $sees = Access::allows('home.mess.account.view');
        // What somebody was paid back or brought along tells of his account; for who may see that.
        $vouchers = Voucher::query()->whereIn('voucher_type', $sees ? ['mess_give', 'mess_back', 'mess_own_cost', 'mess_start'] : ['mess_give', 'mess_own_cost'])->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $until])
            ->with(['party:id,name', 'lines.account'])->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
        $gave = $vouchers->whereIn('voucher_type', ['mess_give', 'mess_own_cost'])->groupBy('party_id')->map(fn ($of) => ['name' => (string) $of->first()->party?->name, 'given' => (int) $of->where('voucher_type', 'mess_give')->sum('total_paisa'), 'own_cost' => (int) $of->where('voucher_type', 'mess_own_cost')->sum('total_paisa')])
            ->sortByDesc(fn ($r) => $r['given'] + $r['own_cost'])->values();
        $me = (string) $request->user()->getKey();

        return view('mess_money::money.index', self::around($month) + ['vouchers' => $vouchers, 'gave' => $gave, 'may' => $vouchers->filter(fn (Voucher $v) => in_array($v->voucher_type, MessCash::TYPES, true) && MessCash::mayChange($v, $me))->modelKeys(), 'closed' => Months::isClosed($business, $month),
            'hand' => $sees ? self::inHand() : null]);
    }

    public function give(Request $request): View
    {
        return view('mess_money::money.give', $this->lists() + ['one' => is_string($request->query('member')) ? $request->query('member') : null]);
    }

    public function saveGive(MessCashRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $made = MessCash::give(self::business(), $request->sums(), $request->values(), (string) $request->user()->getKey());

            return self::done('panel.mess_money.index', ['month' => substr($request->validated('day'), 0, 7)], 'give', ['n' => Display::number(count($made)), 'sum' => Money::show(array_sum(array_map(fn (Voucher $v) => (int) $v->total_paisa, $made)))]);
        });
    }

    public function back(Request $request): View
    {
        return view('mess_money::money.back', $this->lists() + ['one' => is_string($request->query('member')) ? $request->query('member') : null, 'now' => MessCash::allNow(self::business())]);
    }

    public function saveBack(MessCashRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $voucher = MessCash::back(self::business(), $request->validated('member'), $request->values(), (string) $request->user()->getKey());

            return self::done('panel.mess_money.index', ['month' => substr(self::dayOf($voucher), 0, 7)], 'back', ['name' => $voucher->party?->name, 'sum' => Money::show((int) $voucher->total_paisa)]);
        });
    }

    public function edit(Request $request, string $entry): View|RedirectResponse
    {
        $voucher = self::voucher($entry, MessCash::TYPES);

        if (! MessCash::mayChange($voucher, (string) $request->user()->getKey())) {
            return redirect()->route('panel.mess_money.index')->with('error', __('mess_money.errors.not_yours'));
        }

        return view('mess_money::money.edit', $this->lists((string) $voucher->party_id) + ['voucher' => $voucher, 'day' => self::dayOf($voucher), 'member' => self::memberOf($voucher)?->getKey()]);
    }

    public function update(MessCashRequest $request, string $entry): RedirectResponse
    {
        return $this->trying(function () use ($request, $entry) {
            $new = MessCash::correct(self::business(), self::voucher($entry, MessCash::TYPES), $request->values(), (string) $request->user()->getKey());

            return self::done('panel.mess_money.index', ['month' => substr(self::dayOf($new), 0, 7)], 'corrected');
        });
    }

    public function undo(Request $request, string $entry): RedirectResponse
    {
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(MessCash::WHY)]], attributes: (array) __('mess_money.fields'));

        return $this->trying(function () use ($request, $entry, $data) {
            $voucher = self::voucher($entry, MessCash::TYPES);
            MessCash::undo(self::business(), $voucher, $data['why'], (string) $request->user()->getKey());

            return self::done('panel.mess_money.index', ['month' => substr(self::dayOf($voucher), 0, 7)], 'undone');
        });
    }

    public function receipt(Request $request, string $entry): View
    {
        $voucher = self::voucher($entry, MessCash::TYPES);
        abort_if($voucher->voucher_type === 'mess_back' && ! Access::allows('home.mess.account.view'), 404);
        $layout = ['show_signature' => false] + PrintLayout::for(self::business(), 'receipt', null, $request->query('paper') === 'thermal80' ? 'thermal80' : 'a5');

        return view('mess_money::print.receipt', ['layout' => $layout, 'title' => __('mess_money.receipt.'.substr($voucher->voucher_type, 5), [], $layout['language']), 'docNumber' => PrintLayout::num($layout, (string) $voucher->number), 'docDate' => PrintLayout::date($layout, $voucher->voucher_date), 'voucher' => $voucher]);
    }

    /** The own account of the member behind the login; never anybody else's, whatever stands in the address. */
    public function mine(Request $request): View
    {
        $member = Mess::mine();

        if ($member === null) {
            return view('mess_money::mine', ['member' => null]);
        }

        $account = MemberAccount::of(self::business(), $member, $month = self::month($request));

        return view('mess_money::mine', self::around($month) + ['member' => $member, 'account' => $account, 'text' => MemberAccount::text(self::business(), $account), 'months' => MemberAccount::closedMonths(self::business(), $member)]);
    }

    /** @return array<string, mixed> */
    private function lists(?string $partyId = null): array
    {
        $business = self::business();
        // Also who left in a month that still runs, with only a part of its costs to pay.
        $open = array_filter(MessCash::allNow($business)) + array_filter(MessBooks::balances($business));
        // Those here now first, then who left with a sum still open.
        $all = MessMember::query()->with('party')->get()->sortBy(fn (MessMember $m) => [$m->isHere() ? 0 : 1, mb_strtolower($m->name()), $m->joined_on->getTimestamp()]);
        $here = $all->filter->isHere();
        $gone = $all->reject->isHere()->filter(fn (MessMember $m) => (isset($open[$m->party_id]) || $m->party_id === $partyId) && ! $here->contains('party_id', $m->party_id))->unique('party_id');

        return ['members' => $here->concat($gone)->values(), 'places' => MessCash::places($business), 'today' => Mess::today(), 'key' => (string) old('form_key', Str::uuid())];
    }

    private static function memberOf(Voucher $voucher): ?MessMember
    {
        return MessMember::query()->where('party_id', $voucher->party_id)->orderByRaw('left_on IS NOT NULL')->orderByDesc('left_on')->first();
    }

    private static function inHand(): int
    {
        $places = array_keys(MessCash::places(self::business()));

        return (int) \Illuminate\Support\Facades\DB::table('ledger_lines')->where('business_id', self::business()->getKey())->whereIn('account_id', $places)->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as s')->value('s');
    }
}
