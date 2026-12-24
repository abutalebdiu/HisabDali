<?php

namespace App\Modules\MosqueDonations\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\MosqueDonations\Requests\ThingRequest;
use App\Modules\MosqueDonations\Support\DonationSettings;
use App\Modules\MosqueDonations\Support\Things;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M48.02 Gifts that are not money: the list, a new one, its receipt without a sum. Added by hand (batch 30). */
class ThingController extends Controller
{
    use ForDonations;

    public function index(Request $request): View
    {
        $words = self::words($request);
        $like = '%'.addcslashes(mb_strtolower($words), '%_\\').'%';
        $number = (string) preg_replace('/^jd-?/i', '', (string) BanglaInput::digits($words));

        return view('mosque_donations::things.index', ['words' => $words, 'rows' => MosqueThing::query()->with('party')
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(what) like ?', [$like])->orWhereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->when(ctype_digit($number) && strlen($number) < 9, fn ($n) => $n->orWhere('number', (int) $number))))
            ->orderByDesc('got_on')->orderByDesc('number')->paginate((int) DonationSettings::get('per_page'))->withQueryString()]);
    }

    public function create(Request $request): View
    {
        return view('mosque_donations::things.create', self::givers($request) + ['today' => DonationSettings::today(), 'key' => (string) old('form_key', Str::uuid())]);
    }

    public function store(ThingRequest $request): RedirectResponse
    {
        return $this->trying(function () use ($request) {
            $thing = Things::take(self::business(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.mosque_donations.things.show', $thing)->with('success', __('mosque_donations.done.thing'));
        });
    }

    public function show(MosqueThing $thing): View
    {
        return view('mosque_donations::things.show', ['t' => $thing->load(['party', 'creator:id,name']), 'papers' => DonationSettings::get('papers')]);
    }

    public function receipt(Request $request, MosqueThing $thing): View
    {
        $papers = (array) DonationSettings::get('papers');
        $paper = in_array($request->query('paper'), $papers, true) ? (string) $request->query('paper') : $papers[0];
        $layout = PrintLayout::for(self::business(), 'receipt', null, $paper);
        $lang = $layout['language'];

        return view('mosque_donations::things.receipt', ['layout' => $layout, 'lang' => $lang, 'title' => __('mosque_donations.receipt.thing_title', [], $lang), 'docNumber' => $thing->label(), 'docDate' => $thing->got_on->format('d/m/Y'),
            't' => $thing->load(['party', 'creator:id,name']), 'paper' => $paper, 'papers' => $papers]);
    }

    public function cancel(Request $request, MosqueThing $thing): RedirectResponse
    {
        $request->merge(['reason' => BanglaInput::text($request->input('reason'))]);
        $data = $request->validate(['reason' => ['required', ...FieldRules::shortText(200)]], attributes: (array) __('mosque_donations.fields'));

        return $this->trying(function () use ($thing, $data) {
            Things::cancel($thing, $data['reason']);

            return redirect()->route('panel.mosque_donations.things.show', $thing)->with('success', __('mosque_donations.done.thing_cancelled'));
        });
    }
}
