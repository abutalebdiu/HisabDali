<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\CoopSavings\Requests\SavingRequest;
use App\Modules\CoopSavings\Support\DuesSms;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\CoopSavings\Support\Savings;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.02 One member: what is saved, what has not come, a quick entry, the rate, and paying back. Added by hand (batch 30). */
class MemberSavingController extends Controller
{
    use SavingPages;

    public function show(string $party): View
    {
        $party = $this->member($party);
        $business = self::business();
        $today = CoopSettings::today();
        $states = Savings::states($business, [(string) $party->getKey()], $today)[(string) $party->getKey()] ?? [];
        $row = SheetList::rows($business, collect([$party->forceFill(['member_number' => Members::number($party)])->syncOriginal()]), $today)->first();
        $accounts = MoneyAccounts::options();
        $owed = ($row->state['owed'] ?? 0) + ($row->second['owed'] ?? 0);

        return view('coop_savings::member', $this->page('members') + ['party' => $party, 'row' => $row, 'states' => $states, 'now' => Members::isActive($party), 'series' => Savings::bySeries($party), 'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => $today, 'formKey' => (string) Str::uuid(),
            'set' => CoopSettings::of($business), 'text' => $owed > 0 ? DuesSms::text($business, (string) $party->name, $owed, $today) : null, 'backs' => CoopSavingBack::query()->where('party_id', $party->getKey())->with(['voucher', 'asker'])->latest()->limit(20)->get(), 'mayUndo' => self::mayUndo(),
            'entries' => CoopSavingRow::query()->where('party_id', $party->getKey())->with('voucher')->orderByDesc('day')->orderByDesc('created_at')->paginate(30)]);
    }

    /** All that moved, with the balance after each, for the paper. */
    public function paper(string $party): View
    {
        $party = $this->member($party);
        $layout = PrintLayout::for(self::business(), 'receipt', null, 'a5');

        return view('coop_savings::print.member', ['layout' => $layout, 'title' => __('coop_savings.member.paper', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, CoopSettings::today()), 'party' => $party, 'number' => Members::number($party), 'lines' => Savings::lines($party, '2000-01-01', CoopSettings::today())]);
    }

    public function rate(SavingRequest $request, string $party): RedirectResponse
    {
        $party = $this->member($party);
        $back = route('panel.coop_savings.member', $party);

        return $this->doing(function () use ($request, $party, $back) {
            $v = $request->validated();
            Rates::one(self::business(), $party, $v['series'], ['sum' => (int) $request->paisa('sum'), 'freq' => $v['freq'], 'from' => $v['from'], 'opening' => $request->exists('opening') ? (int) $request->paisa('opening') : null, 'name' => $v['name'] ?? null], (string) $request->user()->getKey());

            return redirect()->to($back)->with('success', __('coop_savings.done.rate', ['name' => $party->name]));
        }, $back);
    }

    public function stop(SavingRequest $request, string $party): RedirectResponse
    {
        $party = $this->member($party);
        $back = route('panel.coop_savings.member', $party);

        return $this->doing(function () use ($request, $party, $back) {
            Rates::stop(self::business(), $party, $request->validated('series'), $request->validated('last_day'));

            return redirect()->to($back)->with('success', __('coop_savings.done.stopped'));
        }, $back);
    }

    public function letOff(SavingRequest $request, string $party): RedirectResponse
    {
        $party = $this->member($party);
        $back = route('panel.coop_savings.member', $party);

        return $this->doing(function () use ($request, $party, $back) {
            Rates::letOff(self::business(), $party, $request->validated('series'), $request->validated('day'), $request->boolean('back') ? null : (string) $request->validated('why'));

            return redirect()->to($back)->with('success', __('coop_savings.done.'.($request->boolean('back') ? 'let_off_back' : 'let_off')));
        }, $back);
    }

    public function back(string $party): View
    {
        $party = $this->member($party);
        $accounts = MoneyAccounts::options();
        $states = Savings::states(self::business(), [(string) $party->getKey()], CoopSettings::today())[(string) $party->getKey()] ?? [];
        $limit = CoopSettings::of(self::business())['back_approve_paisa'];

        return view('coop_savings::back', $this->page('members') + ['party' => $party, 'number' => Members::number($party), 'balance' => Savings::balance($party), 'series' => array_filter(Savings::bySeries($party), fn (int $n) => $n > 0), 'names' => array_map(fn (array $s) => $s['name'], $states), 'loan' => PayBacks::loan($party), 'limit' => $limit === null ? null : (int) $limit,
            'accounts' => $accounts, 'account' => WageBook::defaultPaymentAccount($accounts), 'today' => CoopSettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function storeBack(SavingRequest $request, string $party): RedirectResponse
    {
        $party = $this->member($party);

        return $this->doing(function () use ($request, $party) {
            $v = $request->validated();
            $back = PayBacks::ask(self::business(), $party, ['series' => $v['series'], 'sum' => (int) $request->paisa('sum'), 'day' => $v['day'], 'account_id' => (string) $v['account_id'], 'note' => $v['note'] ?? null, 'yes' => $request->boolean('yes'), 'key' => $request->key()], (string) $request->user()->getKey());

            return $back->state === CoopSavingBack::WAITING
                ? redirect()->route('panel.coop_savings.backs')->with('success', __('coop_savings.done.back_asked'))
                : redirect()->route('panel.coop_savings.member', $party)->with('success', __('coop_savings.done.back_paid', ['name' => $party->name, 'sum' => Money::show($back->amount_paisa)]));
        }, route('panel.coop_savings.back', $party));
    }
}
