<?php

namespace App\Modules\CommunityPeople\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubPeople\Support\ClubDues;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Requests\PersonRequest;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\ManyPeople;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CommunityPeople\Support\PeoplePages;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M48.01 Members (/panel/mosque_members) and donors (/panel/mosque_donors) of
 * a mosque: the same pages with their own permissions; which list it is
 * follows from the route. Mobiles only for whoever may see people in M10.
 * Added by hand (batch 29). Batch 31: the same pages for a club (M51,
 * /panel/club_members, /panel/club_donors), see Support\PeoplePages.
 */
class PeopleController extends Controller
{
    public function index(Request $request): View
    {
        $kind = $this->kind($request);
        $business = CurrentBusiness::get();
        $former = $request->query('show') === 'former';
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $people = PeopleList::search(PeopleList::query($business, $kind, $former), $kind, $words, $this->mobiles())->paginate((int) CommunitySettings::get('per_page'))->withQueryString();

        return view('community_people::index', $this->page($kind) + [
            'people' => $people, 'beside' => PeopleList::beside($people->items()), 'former' => $former, 'words' => $words,
            'counts' => ['now' => PeopleList::query($business, $kind)->count(), 'former' => PeopleList::query($business, $kind, true)->count()],
            'unnumbered' => $kind === People::MEMBER && ! $former ? PeopleList::query($business, $kind)->whereNull('community_people.number')->count() : 0,
        ]);
    }

    public function create(Request $request): View
    {
        return view('community_people::form', $this->page($this->kind($request)) + ['party' => null, 'row' => null, 'next' => People::nextNumber(CurrentBusiness::get()), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(PersonRequest $request): RedirectResponse
    {
        $kind = $request->kind();
        $other = $this->other($kind);

        return $this->trying(function () use ($request, $kind, $other) {
            $business = CurrentBusiness::get();
            $user = (string) $request->user()->getKey();
            $party = DB::transaction(function () use ($request, $business, $kind, $other, $user) {
                $party = People::add($business, $kind, $request->values(), $user);

                if ($request->boolean('both') && Access::allows(PeoplePages::permission(PeoplePages::house($request), $other, 'manage')) && ! People::isNow($party, People::row($party), $other)) {
                    People::add($business, $other, ['party_id' => (string) $party->getKey(), 'since' => $request->validated('since')], $user);
                }

                return $party;
            });

            return redirect()->route($this->name($kind, $request->has('next') ? 'create' : 'show'), $request->has('next') ? [] : $party)->with('success', __('community_people.done.added.'.$kind, ['name' => $party->name]));
        });
    }

    /** Somebody who is in M10 already. */
    public function pick(Request $request): View
    {
        abort_unless($this->mobiles(), 403);
        $kind = $this->kind($request);
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);
        $now = PeopleList::query(CurrentBusiness::get(), $kind)->reorder()->select('parties.id');
        $people = Party::query()->shown()->with('roles')->search($words)->where('status', Party::ACTIVE)->whereNotIn('id', $now)
            ->orderBy('name')->orderBy('id')->paginate((int) CommunitySettings::get('per_page'))->withQueryString();

        return view('community_people::pick', $this->page($kind) + ['people' => $people, 'words' => $words]);
    }

    public function show(Request $request, Party $party): View
    {
        $kind = $this->kind($request);
        $row = $this->on($party, $kind);
        $other = $this->other($kind);

        return view('community_people::show', $this->page($kind) + [
            'party' => $party, 'row' => $row->loadMissing('consentWriter'), 'now' => People::isNow($party, $row, $kind), 'other' => $other, 'today' => CommunitySettings::today(),
            // Whether the person is on the other list only for whoever may see that one.
            'also' => Access::allows(PeoplePages::permission(PeoplePages::house($request), $other, 'view')) ? People::isNow($party, $row, $other) : null,
            'seats' => CommunityAccess::allows('committee.view') ? Seats::of($party) : collect(),
        ]);
    }

    public function edit(Request $request, Party $party): View
    {
        $kind = $this->kind($request);

        return view('community_people::form', $this->page($kind) + ['party' => $party, 'row' => $this->on($party, $kind), 'next' => null, 'key' => null]);
    }

    public function update(PersonRequest $request, Party $party): RedirectResponse
    {
        $kind = $request->kind();
        $this->on($party, $kind);

        return $this->trying(function () use ($request, $party, $kind) {
            // Batch 31: who gave from abroad is not turned into a donor of the country.
            $kind === People::DONOR && Foreign::mayTurn($party, $request->values());
            $party = People::update(CurrentBusiness::get(), $kind, $party, $request->values(), (string) $request->user()->getKey());

            return redirect()->route($this->name($kind, 'show'), $party)->with('success', __('ui.updated', ['item' => $party->name]));
        });
    }

    public function end(Request $request, Party $party): RedirectResponse
    {
        $kind = $this->kind($request);
        $this->on($party, $kind);
        $data = $request->validate(['day' => ['required', ...FieldRules::businessDate()], 'reason' => ['nullable', ...FieldRules::shortText(200)]], attributes: (array) __('community_people.fields'));

        return $this->trying(function () use ($party, $kind, $data) {
            DB::transaction(function () use ($party, $kind, $data) {
                People::end(CurrentBusiness::get(), $kind, $party, $data['day'], $data['reason'] ?? null);
                // Batch 31: whoever leaves a club owes no subscription after the last day.
                $kind === People::MEMBER && request()->routeIs('panel.club_members.*') && ClubDues::left(CurrentBusiness::get(), $party, $data['day']);
            });

            return redirect()->route($this->name($kind, 'show'), $party)->with('success', __('community_people.done.ended.'.$kind, ['name' => $party->name]));
        });
    }

    public function resume(Request $request, Party $party): RedirectResponse
    {
        $kind = $this->kind($request);
        $this->on($party, $kind);

        return $this->trying(function () use ($party, $kind) {
            People::resume(CurrentBusiness::get(), $kind, $party);

            return redirect()->route($this->name($kind, 'show'), $party)->with('success', __('community_people.done.resumed.'.$kind, ['name' => $party->name]));
        });
    }

    public function many(Request $request): View
    {
        return view('community_people::many', $this->page($this->kind($request)) + ['rows' => null, 'text' => (string) old('people', session('left', '')), 'since' => old('since', CommunitySettings::today()), 'key' => (string) Str::uuid()]);
    }

    /** First look, then save: the button "save" sends the same text again. */
    public function storeMany(Request $request): View|RedirectResponse
    {
        $kind = $this->kind($request);
        $data = $request->validate(['people' => ['required', 'string', 'max:40000'], 'since' => ['nullable', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid']], attributes: (array) __('community_people.fields'));
        $business = CurrentBusiness::get();

        return $this->trying(function () use ($request, $business, $kind, $data) {
            if (! $request->has('save')) {
                return view('community_people::many', $this->page($kind) + ['rows' => ManyPeople::read($business, $kind, $data['people']), 'text' => $data['people'], 'since' => $data['since'] ?? null, 'key' => $data['form_key']]);
            }

            ['added' => $n, 'left' => $left] = ManyPeople::save($business, $kind, $data['people'], $data['since'] ?? null, $data['form_key'], (string) $request->user()->getKey());
            $said = __('community_people.done.many', ['n' => Display::number($n)]);

            return $left === ''
                ? redirect()->route($this->name($kind, 'index'))->with('success', $said)
                : redirect()->route($this->name($kind, 'many'))->with('success', $said.' '.__('community_people.done.left'))->with('left', $left);
        });
    }

    public function numbers(Request $request): RedirectResponse
    {
        return redirect()->route(PeoplePages::route(PeoplePages::house($request), People::MEMBER, 'index'))->with('success', __('community_people.done.numbers', ['n' => Display::number(People::giveNumbers(CurrentBusiness::get()))]));
    }

    /** The list on paper; ?mobiles=1 with mobiles, ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $kind = $this->kind($request);
        $mobiles = $request->boolean('mobiles');
        abort_if($mobiles && ! $this->mobiles(), 403);
        $business = CurrentBusiness::get();

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);

            return PeopleList::excel($business, $request->user(), $kind, $mobiles);
        }

        $rows = PeopleList::rows($business, $kind, $mobiles);
        $mobiles && PeopleList::left($business, $kind, 'printed', true, count($rows));
        $layout = PrintLayout::for($business, 'invoice', paper: 'a4');

        return view('community_people::print', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + $layout, 'title' => __('community_people.titles.'.$kind), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'rows' => $rows, 'columns' => PeopleList::columns($kind, $mobiles), 'back' => route($this->name($kind, 'index'))]);
    }

    private function kind(Request $request): string
    {
        return PeoplePages::kind($request);
    }

    private function other(string $kind): string
    {
        return $kind === People::DONOR ? People::MEMBER : People::DONOR;
    }

    private function name(string $kind, string $page): string
    {
        return PeoplePages::route(PeoplePages::house(request()), $kind, $page);
    }

    private function mobiles(): bool
    {
        return Access::allows('core.party.party.view');
    }

    /** @return array<string, mixed> what every page needs */
    private function page(string $kind): array
    {
        $house = PeoplePages::house(request());

        return ['house' => $house, 'kind' => $kind, 'to' => fn (string $page, mixed $with = []) => route($this->name($kind, $page), $with), 'mobiles' => $this->mobiles(), 'may' => Access::allows(PeoplePages::permission($house, $kind, 'manage'))];
    }

    /** What is written beside a person who is or was on this list; anybody else is not found here. */
    private function on(Party $party, string $kind): CommunityPerson
    {
        $row = People::row($party);
        abort_if($row->nameless || ! $party->allRoles()->where('role_key', $kind)->exists(), 404);

        return $row;
    }

    /** @param Closure(): (RedirectResponse|View) $do */
    private function trying(Closure $do): RedirectResponse|View
    {
        try {
            return $do();
        } catch (CommunityException|ClubException $e) {
            // A yes that is needed: the form comes back with a box to tick.
            $ask = ['mobile_other' => 'same', 'same_name' => 'again'][$e->reason] ?? null;

            // Whose number it is, only for whoever may see people in M10.
            $text = in_array($e->reason, ['mobile_other', 'mobile_used'], true) && ! $this->mobiles() ? (string) __('community_people.errors.mobile_hidden') : $e->userMessage();

            return back()->withInput()->withErrors([$e->field => $text])->with('ask', $ask)->with('error', in_array($e->field, ['community', 'party_id', 'day'], true) ? $text : null);
        }
    }
}
