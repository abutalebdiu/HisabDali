<?php

namespace App\Modules\SchoolGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\MosqueDonations\Requests\ThingRequest;
use App\Modules\MosqueDonations\Support\Things;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\SchoolGifts\Support\GiftList;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M73.05 Rice, a cow, books: what is given to a school or madrasa and is not
 * money. The same table and the same writer as at a mosque (M48.02,
 * MosqueDonations\Support\Things); a list of its own, in no account. Added by
 * hand (batch 43).
 */
class SchoolThingController extends Controller
{
    use GiftPages;

    public function index(Request $request): View
    {
        $words = self::words($request);
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';

        return view('school_gifts::things.index', ['words' => $words, 'rows' => MosqueThing::query()->with('party')
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(what) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))))
            ->orderByDesc('got_on')->orderByDesc('number')->paginate(GiftList::PER_PAGE)->withQueryString()]);
    }

    public function create(Request $request): View
    {
        return view('school_gifts::things.create', self::givers($request) + ['today' => GiftList::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(ThingRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $thing = Things::take(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.school_gifts.things.show', $thing)->with('success', __('school_gifts.done.thing'));
        });
    }

    public function show(MosqueThing $thing): View
    {
        return view('school_gifts::things.show', ['t' => $thing->load(['party', 'creator:id,name'])]);
    }

    public function receipt(Request $request, MosqueThing $thing): View
    {
        $paper = self::paper($request);
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);

        return view('school_gifts::things.receipt', ['layout' => $layout, 'lang' => $layout['language'], 'title' => __('school_gifts.receipt.thing_title', [], $layout['language']), 'docNumber' => $thing->label(), 'docDate' => $thing->got_on->format('d/m/Y'),
            't' => $thing->load(['party', 'creator:id,name']), 'paper' => $paper]);
    }

    public function cancel(Request $request, MosqueThing $thing): RedirectResponse
    {
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', ...FieldRules::shortText(200)]], attributes: (array) __('school_gifts.fields'));

        return $this->trying(function () use ($thing, $data) {
            Things::cancel($thing, $data['reason']);

            return redirect()->route('panel.school_gifts.things.show', $thing)->with('success', __('school_gifts.done.thing_cancelled'));
        });
    }
}
