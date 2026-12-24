<?php

namespace App\Modules\Flats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Flats\Requests\FlatPersonRequest;
use App\Modules\Flats\Support\FlatList;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M50.01 Owners and tenants: the list, its paper and file, coming and leaving. Written by hand: a process on a flat, not a table of its own (batch 31). */
class FlatPeopleController extends Controller
{
    use FlatPages;

    public function index(Request $request): View
    {
        [$words, $kind] = self::asked($request);
        $found = FlatList::people(self::business(), $words, $kind, self::mobiles());

        return view('flats::people.index', ['people' => FlatList::page($found), 'found' => $found->count(), 'words' => $words, 'kind' => $kind, 'mobiles' => self::mobiles(), 'may' => ['manage' => Access::allows('community.building.flat.manage')], 'excel' => Access::allows('core.report.report.export')]);
    }

    /** The list on paper; ?mobiles=1 with mobiles, ?export=xlsx the file. */
    public function paper(Request $request): View|Response
    {
        $mobiles = $request->boolean('mobiles');
        abort_if($mobiles && ! self::mobiles(), 403);
        $business = self::business();
        [$words, $kind] = self::asked($request);
        $people = FlatList::people($business, $words, $kind, self::mobiles());

        if ($request->query('export') === 'xlsx') {
            abort_unless(Access::allows('core.report.report.export'), 403);

            return FlatList::excel($business, $request->user(), $people, $mobiles);
        }

        $mobiles && FlatList::left($business, 'printed', true, $people->count());

        return view('flats::print.people', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => __('flats.people.title'), 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'rows' => FlatList::rows($people, $mobiles), 'columns' => FlatList::columns($mobiles), 'back' => route('panel.flats.people', array_filter(['q' => $words, 'kind' => $kind]))]);
    }

    public function create(Flat $flat, string $kind): View
    {
        abort_unless($flat->isActive(), 404);
        $flat->load('peopleNow.party');

        return view('flats::people.in', ['flat' => $flat, 'kind' => $kind, 'there' => $flat->peopleNow->where('kind', $kind)->values(), 'key' => (string) Str::uuid(), 'today' => FlatSettings::today(),
            // Who has a flat here already, to be picked instead of written again.
            'known' => FlatList::people(self::business(), '', null, false)->mapWithKeys(fn (object $r) => [(string) $r->party->getKey() => $r->party->name])->sort()->all(),
            'owed' => Access::allows('community.building.charge.view') ? Charges::state($flat)['owed'] : 0]);
    }

    public function store(FlatPersonRequest $request, Flat $flat, string $kind): RedirectResponse
    {
        return $this->doing(function () use ($request, $flat, $kind) {
            $row = FlatPeople::moveIn($flat, $kind, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.flats.show', $flat)->with('success', __('flats.done.in', ['name' => $row->party->name]));
        }, route('panel.flats.in', [$flat, $kind]));
    }

    /** What is still owed is shown before the last day is written. */
    public function out(FlatPerson $person): View
    {
        abort_if($person->until_on !== null, 404);
        $person->load(['flat', 'party']);

        return view('flats::people.out', ['person' => $person, 'flat' => $person->flat, 'today' => FlatSettings::today(), 'state' => Access::allows('community.building.charge.view') ? Charges::state($person->flat) : null, 'take' => Access::allows('community.building.charge.record')]);
    }

    public function storeOut(FlatPersonRequest $request, FlatPerson $person): RedirectResponse
    {
        return $this->doing(function () use ($request, $person) {
            $v = $request->validated();
            FlatPeople::moveOut($person, $v['day'], $v['words'] ?? null, (string) $request->user()->getKey(), $v['state'] ?? null);

            return redirect()->route('panel.flats.show', $person->asset_id)->with('success', __('flats.done.out', ['name' => $person->party->name]));
        }, $person->until_on === null ? route('panel.flats.out', $person) : route('panel.flats.show', $person->asset_id));
    }

    public function update(FlatPersonRequest $request, FlatPerson $person): RedirectResponse
    {
        return $this->doing(function () use ($request, $person) {
            FlatPeople::change($person, $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.flats.show', $person->asset_id)->with('success', __('flats.done.changed'));
        }, route('panel.flats.show', $person->asset_id));
    }

    public function destroy(FlatPerson $person): RedirectResponse
    {
        FlatPeople::remove($person);

        return redirect()->route('panel.flats.show', $person->asset_id)->with('success', __('flats.done.removed'));
    }

    /** @return array{0: string, 1: ?string} words and kind of the list */
    private static function asked(Request $request): array
    {
        return [self::words($request), in_array($request->query('kind'), FlatPerson::KINDS, true) ? (string) $request->query('kind') : null];
    }
}
