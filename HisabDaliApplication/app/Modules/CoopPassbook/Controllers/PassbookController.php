<?php

namespace App\Modules\CoopPassbook\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CoopMembers\Controllers\CoopPages;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopPassbook\Support\Passbook;
use App\Modules\CoopPassbook\Support\Statements;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M49.04 Passbooks of the members (/panel/coop_passbook): on the page, on paper and by SMS. Loans only for whoever may see them. Added by hand (batch 30). */
class PassbookController extends Controller
{
    use CoopPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $words = self::words($request);
        $people = PeopleList::search(Members::query($business), People::MEMBER, $words, self::mobiles())->paginate((int) CoopSettings::get('per_page'))->withQueryString();

        return view('coop_passbook::index', ['people' => $people, 'words' => $words, 'loans' => self::loans(), 'sums' => Passbook::many((string) $business->getKey(), collect($people->items())->map(fn (Party $p) => (string) $p->getKey())->all(), self::loans())]);
    }

    public function show(Request $request, Party $party): View
    {
        $party = self::member($party);
        $period = ReportPeriod::fromRequest($request, 'this_year');
        $row = Members::row($party);

        return view('coop_passbook::show', ['party' => $party, 'number' => Members::number($party), 'period' => $period, 'loans' => self::loans(), 'profit' => self::profit() ? Payouts::of($party) : null, 'now' => Passbook::now($party, self::loans()), 'printed' => $row->passbook_printed_at,
            'book' => $period->error ? null : Passbook::of($party, $period->from->toDateString(), $period->to->toDateString(), self::loans(), self::profit())]);
    }

    /** The page of the passbook: a period, or with ?new=1 what was written since the last print. */
    public function paper(Request $request, Party $party): View|RedirectResponse
    {
        $party = self::member($party);
        $row = Members::row($party);
        $new = $request->boolean('new');
        $period = ReportPeriod::fromRequest($request, 'this_year');

        if (! $new && $period->error) {
            return redirect()->route('panel.coop_passbook.show', $party);
        }

        $paper = $request->query('paper') === 'a4' ? 'a4' : 'a5';
        $layout = ['show_signature' => false] + PrintLayout::for(self::business(), 'receipt', null, $paper);
        $book = $new ? Passbook::since($party, $row->passbook_printed_at, self::loans(), self::profit()) : Passbook::of($party, $period->from->toDateString(), $period->to->toDateString(), self::loans(), self::profit());

        return view('coop_passbook::print.page', ['layout' => $layout, 'title' => __('coop_passbook.paper.title', [], $layout['language']), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, now('Asia/Dhaka')),
            'party' => $party, 'row' => $row->loadMissing('group'), 'number' => Members::number($party), 'book' => $book, 'new' => $new, 'loans' => self::loans(), 'period' => $period, 'query' => $new ? ['new' => 1] : array_filter($request->only(['period', 'from', 'to']), 'is_string'),
            // Without the right to see loans or shared profit the page is not whole, so it cannot be ticked off as printed.
            'mark' => $new && self::whole($party) && $book['last'] !== null]);
    }

    /** The page came out of the printer: the next print goes on after it. */
    public function printed(Request $request, Party $party): RedirectResponse
    {
        $party = self::member($party);
        abort_unless(self::whole($party), 403);
        $data = $request->validate(['until' => ['required', 'date', 'before_or_equal:now']]);
        Members::printed($party, Carbon::parse($data['until']));

        return redirect()->route('panel.coop_passbook.show', $party)->with('success', __('coop_passbook.done.printed'));
    }

    /** Whom to send the account by SMS; ?party=… for one of them, ?group=… for a group. */
    public function sms(Request $request): View
    {
        $business = self::business();
        $groups = Groups::options($business);
        $group = is_string($request->query('group')) && isset($groups[$request->query('group')]) ? $request->query('group') : null;
        $one = is_string($request->query('party')) && Str::isUuid($request->query('party')) ? $request->query('party') : null;
        $told = Statements::told($business);
        $members = Members::query($business)->when($group !== null, fn ($q) => $q->where('coop_members.group_id', $group))->when($one !== null, fn ($q) => $q->where('parties.id', $one))->limit((int) CoopSettings::get('sms_max'))->get();

        return view('coop_passbook::sms', ['members' => $members->map(fn (Party $p) => ['party' => $p, 'block' => Statements::block($p, $told)]), 'groups' => $groups, 'group' => $group, 'one' => $one, 'plan' => null, 'monthly' => (bool) CoopSettings::of($business)['sms_monthly'], 'maySet' => Access::allows('community.association.share.manage'), 'open' => Statements::open()]);
    }

    /** First what it says and takes, then with a yes the sending. */
    public function sendSms(Request $request): View|RedirectResponse
    {
        $data = $request->validate(['pick' => ['required', 'array', 'max:'.CoopSettings::get('sms_max')], 'pick.*' => ['uuid'], 'yes' => ['nullable', 'boolean']], attributes: ['pick' => __('coop_passbook.fields.pick')]);

        return $this->trying(function () use ($request, $data) {
            $business = self::business();
            $plan = Statements::plan($business, array_values($data['pick']));

            if (! $request->boolean('yes')) {
                return view('coop_passbook::sms', ['plan' => $plan, 'members' => collect(), 'groups' => [], 'group' => null, 'one' => null, 'monthly' => false, 'maySet' => false, 'open' => Statements::open()]);
            }

            $done = Statements::send($business, $plan, (string) $request->user()->getKey());

            return redirect()->route('panel.coop_passbook.sms')->with($done['sent'] > 0 ? 'success' : 'error', __('coop_passbook.done.sms', ['sent' => Display::number($done['sent']), 'failed' => Display::number($done['failed'])]).($done['empty'] ? ' '.__('coop_passbook.errors.sms_balance') : ''));
        }, route('panel.coop_passbook.sms'));
    }

    /** Every month by itself, or not. */
    public function monthly(Request $request): RedirectResponse
    {
        CoopSettings::save(self::business(), ['sms_monthly' => $request->boolean('sms_monthly')]);

        return redirect()->route('panel.coop_passbook.sms')->with('success', __('coop_members.done.settings'));
    }

    private static function loans(): bool
    {
        return Access::allows('community.association.loan.view');
    }

    /** Batch 31 (M49.05): shared profit is only for whoever may see it. */
    private static function profit(): bool
    {
        return Access::allows('community.association.profit.view');
    }

    /** Does the page show everything there is of the member? */
    private static function whole(Party $party): bool
    {
        return self::loans() && (self::profit() || ! CoopBooks::lines((string) $party->business_id, [ProfitPlan::MEMBERS])->where('l.party_id', $party->getKey())->exists());
    }
}
