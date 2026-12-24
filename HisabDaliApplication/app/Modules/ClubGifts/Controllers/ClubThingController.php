<?php

namespace App\Modules\ClubGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubGifts\Requests\ThingRequest;
use App\Modules\ClubGifts\Support\Foreign;
use App\Modules\ClubGifts\Support\Gifts;
use App\Modules\ClubGifts\Support\Things;
use App\Modules\ClubPeople\Controllers\ClubPages;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M51.02 Gifts that are not money: the list, a new one, its receipt without a sum. By hand like its neighbour of the mosque: the giver is picked or written new on the form, and an entry is struck out, never deleted. Added by hand (batch 31). */
class ClubThingController extends Controller
{
    use ClubPages;

    public function index(Request $request): View
    {
        $words = self::words($request);
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $number = (string) preg_replace('/^jd-?/i', '', (string) BanglaInput::digits($words));

        return view('club_gifts::things.index', ['words' => $words, 'rows' => ClubThing::query()->with(['party', 'work'])
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(what) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->when(ctype_digit($number) && strlen($number) < 9, fn ($n) => $n->orWhere('number', (int) $number))))
            ->orderByDesc('got_on')->orderByDesc('number')->paginate((int) ClubSettings::get('per_page'))->withQueryString()]);
    }

    public function create(Request $request): View
    {
        $business = self::business();
        $words = self::words($request);
        $asked = $request->query('party');
        $party = (string) old('party_id', is_string($asked) ? $asked : '');
        $open = Foreign::open($business);
        $kinds = array_values(array_filter(People::KINDS, fn (string $k) => Access::allows('community.club.'.$k.'.view')));
        // While money and goods from abroad are shut, who gives from there is not offered.
        $givers = Gifts::givers($business, $kinds, $words, self::mobiles(), $party === '' ? null : $party, $open ? null : 'here');

        return view('club_gifts::things.create', ['givers' => $givers, 'party' => $party === '' && $words !== '' && count($givers) === 1 ? (string) array_key_first($givers) : $party, 'words' => $words, 'open' => $open,
            'projects' => Works::options($business, Works::PROGRAM), 'project' => is_string($request->query('project')) ? $request->query('project') : '', 'today' => ClubSettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(ThingRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $thing = Things::take(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.club_gifts.things.show', $thing)->with('success', __('club_gifts.done.thing'));
        }, ['day' => 'got_on']);
    }

    public function show(ClubThing $thing): View
    {
        return view('club_gifts::things.show', ['t' => $thing->load(['party', 'work', 'creator:id,name']), 'papers' => ClubSettings::get('papers')]);
    }

    public function receipt(Request $request, ClubThing $thing): View
    {
        $papers = (array) ClubSettings::get('papers');
        $paper = self::oneOf($request, 'paper', $papers, $papers[0]);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $lang = $layout['language'];

        return view('club_gifts::things.receipt', ['layout' => $layout, 'lang' => $lang, 'title' => __('club_gifts.receipt.thing_title', [], $lang), 'docNumber' => $thing->label(), 'docDate' => $thing->got_on->format('d/m/Y'),
            't' => $thing->load(['party', 'work', 'creator:id,name']), 'paper' => $paper, 'papers' => $papers]);
    }

    public function cancel(Request $request, ClubThing $thing): RedirectResponse
    {
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', ...FieldRules::shortText(200)]], attributes: (array) __('club_gifts.fields'));

        return $this->trying(function () use ($thing, $data) {
            Things::cancel($thing, $data['reason']);

            return redirect()->route('panel.club_gifts.things.show', $thing)->with('success', __('club_gifts.done.thing_cancelled'));
        });
    }
}
