<?php

namespace App\Modules\CoopMembers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommunityPeople\Support\ManyPeople;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CoopMembers\Requests\CoopMemberRequest;
use App\Modules\CoopMembers\Support\CoopBooks;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Leaving;
use App\Modules\CoopMembers\Support\MemberList;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M49.01 The members of an association (/panel/coop_members). Mobiles only for whoever may see people in M10. Added by hand (batch 30). */
class CoopMemberController extends Controller
{
    use CoopPages;

    public function index(Request $request): View
    {
        $business = self::business();
        $former = $request->query('show') === 'former';
        $words = self::words($request);
        $groups = Groups::options($business);
        $group = is_string($request->query('group')) && isset($groups[$request->query('group')]) ? $request->query('group') : null;
        $people = PeopleList::search(Members::query($business, $former), People::MEMBER, $words, self::mobiles())->when($group !== null, fn ($q) => $q->where('coop_members.group_id', $group))
            ->paginate((int) CoopSettings::get('per_page'))->withQueryString();

        return view('coop_members::index', [
            'people' => $people, 'former' => $former, 'words' => $words, 'groups' => $groups, 'group' => $group, 'mobiles' => self::mobiles(), 'may' => Access::allows('community.association.member.manage'),
            'shares' => Shares::all($business, collect($people->items())->map(fn (Party $p) => (string) $p->getKey())->all()),
            'counts' => ['now' => Members::query($business)->count(), 'former' => Members::query($business, true)->count()],
            'unnumbered' => $former ? 0 : Members::query($business)->whereNull('community_people.number')->count(), 'kind' => CoopSettings::of($business)['kind'],
        ]);
    }

    public function create(): View
    {
        $business = self::business();

        return view('coop_members::form', ['party' => null, 'row' => null, 'note' => null, 'number' => null, 'since' => CoopSettings::today(), 'next' => People::nextNumber($business), 'key' => (string) old('form_key', Str::uuid()), 'groups' => Groups::options($business), 'members' => Members::options($business)]);
    }

    public function store(CoopMemberRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $party = Members::add(self::business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_members.'.($request->has('next') ? 'create' : 'show'), $request->has('next') ? [] : $party)->with('success', __('community_people.done.added.member', ['name' => $party->name]));
        });
    }

    /** Somebody who is in M10 already. */
    public function pick(Request $request): View
    {
        abort_unless(self::mobiles(), 403);
        $words = self::words($request);
        $people = Party::query()->shown()->search($words)->where('status', Party::ACTIVE)->whereNotIn('id', Members::query(self::business())->reorder()->select('parties.id'))
            ->orderBy('name')->orderBy('id')->paginate((int) CoopSettings::get('per_page'))->withQueryString();

        return view('coop_members::pick', ['people' => $people, 'words' => $words]);
    }

    public function show(Party $party): View
    {
        $business = self::business();
        $party = self::member($party);
        $beside = People::row($party);
        $now = People::isNow($party, $beside, People::MEMBER);
        $record = Access::allows('community.association.share.record');
        $manage = Access::allows('community.association.share.manage');

        return view('coop_members::show', [
            'party' => $party, 'beside' => $beside, 'row' => Members::row($party)->loadMissing(['introducer', 'group', 'smsWriter']), 'now' => $now, 'today' => CoopSettings::today(), 'mobiles' => self::mobiles(),
            'may' => Access::allows('community.association.member.manage'), 'mayTake' => $record && $now, 'mayHand' => $manage, 'registered' => CoopSettings::registered($business), 'shares' => Shares::figures($party), 'fifth' => Shares::overFifth($business, $party),
            'fee' => CoopBooks::of($party, CoopBooks::FEES), 'feeLeft' => Shares::feeLeft($business, $party), 'entries' => MemberList::entries($party), 'open' => $now ? Leaving::open($party) : [],
        ]);
    }

    public function edit(Party $party): View
    {
        $party = self::member($party);
        $business = self::business();
        [$beside, $row] = [People::row($party), Members::row($party)];
        $members = Members::options($business, $row->introducer_id);
        unset($members[(string) $party->getKey()]);

        return view('coop_members::form', ['party' => $party, 'row' => $row, 'note' => $beside->member_note, 'number' => $beside->number, 'since' => $beside->member_since?->toDateString(), 'next' => null, 'key' => null, 'groups' => Groups::options($business, $row->group_id), 'members' => $members]);
    }

    public function update(CoopMemberRequest $request, Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($request, $party) {
            $party = Members::update(self::business(), $party, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.coop_members.show', $party)->with('success', __('coop_members.done.updated', ['name' => $party->name]));
        });
    }

    public function end(Request $request, Party $party): RedirectResponse
    {
        $party = self::member($party);
        $data = $request->validate(['day' => ['required', ...FieldRules::businessDate()], 'reason' => ['nullable', ...FieldRules::shortText(200)]], attributes: ['day' => __('coop_members.fields.end_day'), 'reason' => __('coop_members.fields.reason')]);

        return $this->trying(function () use ($party, $data) {
            Members::end(self::business(), $party, $data['day'], $data['reason'] ?? null);

            return redirect()->route('panel.coop_members.show', $party)->with('success', __('community_people.done.ended.member', ['name' => $party->name]));
        }, route('panel.coop_members.show', $party));
    }

    public function resume(Party $party): RedirectResponse
    {
        $party = self::member($party);

        return $this->trying(function () use ($party) {
            People::resume(self::business(), People::MEMBER, $party);

            return redirect()->route('panel.coop_members.show', $party)->with('success', __('community_people.done.resumed.member', ['name' => $party->name]));
        });
    }

    public function many(): View
    {
        return view('coop_members::many', ['rows' => null, 'text' => (string) old('people', session('left', '')), 'since' => old('since', CoopSettings::today()), 'key' => (string) Str::uuid(), 'mobiles' => self::mobiles()]);
    }

    /** First look, then save: the button "save" sends the same text again. */
    public function storeMany(Request $request): View|RedirectResponse
    {
        $data = $request->validate(['people' => ['required', 'string', 'max:40000'], 'since' => ['nullable', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid']], attributes: (array) __('community_people.fields'));

        return $this->trying(function () use ($request, $data) {
            if (! $request->has('save')) {
                return view('coop_members::many', ['rows' => ManyPeople::read(self::business(), People::MEMBER, $data['people']), 'text' => $data['people'], 'since' => $data['since'] ?? null, 'key' => $data['form_key'], 'mobiles' => self::mobiles()]);
            }

            ['added' => $n, 'left' => $left] = ManyPeople::save(self::business(), People::MEMBER, $data['people'], $data['since'] ?? null, $data['form_key'], (string) $request->user()->getKey());
            $said = __('community_people.done.many', ['n' => Display::number($n)]);

            return $left === ''
                ? redirect()->route('panel.coop_members.index')->with('success', $said)
                : redirect()->route('panel.coop_members.many')->with('success', $said.' '.__('community_people.done.left'))->with('left', $left);
        });
    }

    public function numbers(): RedirectResponse
    {
        return redirect()->route('panel.coop_members.index')->with('success', __('community_people.done.numbers', ['n' => Display::number(People::giveNumbers(self::business()))]));
    }

    /** The list on paper; ?mobiles=1 with mobiles, ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $mobiles = $request->boolean('mobiles');
        abort_if($mobiles && ! self::mobiles(), 403);
        $business = self::business();

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);

            return MemberList::excel($business, $request->user(), $mobiles);
        }

        $rows = MemberList::rows($business, $mobiles);
        $mobiles && MemberList::left($business, 'list_printed', count($rows), true);

        return view('coop_members::print.list', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('coop_members.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'rows' => $rows, 'columns' => MemberList::columns($mobiles), 'back' => route('panel.coop_members.index')]);
    }
}
