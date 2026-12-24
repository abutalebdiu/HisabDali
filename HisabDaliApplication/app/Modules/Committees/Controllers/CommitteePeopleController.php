<?php

namespace App\Modules\Committees\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\Committees\Requests\SeatRequest;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M48.01 Who sits in a committee: put in, mend, leave, take out what was written by mistake. Added by hand (batch 29). */
class CommitteePeopleController extends Controller
{
    use AsksBack;

    public function create(Request $request, Committee $committee): View
    {
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);

        return view('committees::seat', ['committee' => $committee, 'seat' => null, 'words' => $words, 'people' => $this->people($committee, $words), 'mayAdd' => self::mayAdd()]);
    }

    public function store(SeatRequest $request, Committee $committee): RedirectResponse
    {
        // Whoever is typed becomes a member.
        abort_if($request->isNotFilled('party_id') && $request->filled('name') && ! self::mayAdd(), 403);

        return $this->trying(function () use ($request, $committee) {
            $seat = Seats::add($committee, $request->validated(), (string) $request->user()->getKey());

            return redirect()->route($request->has('next') ? 'panel.committees.people.create' : 'panel.committees.show', $committee)->with('success', __('committees.done.seat_added', ['name' => $seat->name(), 'post' => $seat->postLabel()]));
        });
    }

    public function edit(Committee $committee, CommitteePerson $seat): View
    {
        abort_unless($seat->committee_id === $committee->getKey(), 404);

        return view('committees::seat', ['committee' => $committee, 'seat' => $seat->load('party'), 'words' => '', 'people' => [], 'mayAdd' => false]);
    }

    public function update(SeatRequest $request, Committee $committee, CommitteePerson $seat): RedirectResponse
    {
        abort_unless($seat->committee_id === $committee->getKey(), 404);

        return $this->trying(function () use ($request, $committee, $seat) {
            Seats::change($seat, $request->validated());

            return redirect()->route('panel.committees.show', $committee)->with('success', __('ui.updated', ['item' => $seat->name()]));
        });
    }

    public function leave(Request $request, Committee $committee, CommitteePerson $seat): RedirectResponse
    {
        abort_unless($seat->committee_id === $committee->getKey(), 404);
        $data = $request->validate(['day' => ['required', ...FieldRules::businessDate()], 'reason' => ['nullable', ...FieldRules::shortText(200)]], attributes: (array) __('committees.fields'));

        return $this->trying(function () use ($committee, $seat, $data) {
            Seats::leave($seat, $data['day'], $data['reason'] ?? null);

            return redirect()->route('panel.committees.show', $committee)->with('success', __('committees.done.seat_left', ['name' => $seat->name()]));
        });
    }

    public function destroy(Committee $committee, CommitteePerson $seat): RedirectResponse
    {
        abort_unless($seat->committee_id === $committee->getKey(), 404);

        return $this->trying(function () use ($committee, $seat) {
            Seats::remove($seat);

            return redirect()->route('panel.committees.show', $committee)->with('success', __('committees.done.seat_removed', ['name' => $seat->name()]));
        });
    }

    /** A new name only where a member needs nothing more: an association asks for fee and shares, a building for the flat (batch 31). */
    private static function mayAdd(): bool
    {
        return CommunityAccess::allows('member.manage', ['M48', 'M51']);
    }

    /** Whom one may pick: members for whoever may see them, all people of M10 for whoever may see those. @return array<string, string> */
    private function people(Committee $committee, string $words): array
    {
        $business = CurrentBusiness::get();
        $max = (int) CommunitySettings::get('pick_max');
        $seated = Seats::now($committee)->pluck('party_id')->filter()->all();
        $mobiles = Access::allows('core.party.party.view');
        $out = [];

        if (CommunityAccess::allows('member.view', ['M48', 'M49', 'M51']) || CommunityAccess::allows('flat.view', ['M50'])) {
            $members = PeopleList::search(PeopleList::query($business, People::MEMBER), People::MEMBER, $words, $mobiles)->whereNotIn('parties.id', $seated)->addSelect('community_people.number as member_number')->limit($max)->get();

            foreach ($members as $p) {
                $out[(string) $p->getKey()] = $p->name.($p->member_number === null ? '' : ' ('.Display::number($p->member_number).')');
            }
        }

        if ($mobiles && count($out) < $max) {
            foreach (Party::query()->shown()->search($words)->where('status', Party::ACTIVE)->whereNotIn('id', [...$seated, ...array_keys($out)])->orderBy('name')->orderBy('id')->limit($max - count($out))->get() as $p) {
                $out[(string) $p->getKey()] = $p->name.($p->mobile === null ? '' : ' (•• '.Display::digits((string) $p->mobileLast4()).')');
            }
        }

        return $out;
    }
}
