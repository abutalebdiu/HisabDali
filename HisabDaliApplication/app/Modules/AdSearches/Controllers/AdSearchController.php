<?php

namespace App\Modules\AdSearches\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdSearches\Requests\AdSearchRequest;
use App\Modules\AdSearches\Support\AdSearches;
use App\Modules\AdSearches\Support\AdSearchException;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M80.15 "আমার খোঁজ" (/account/ad_searches): searches of the ads a person keeps, on and off, how to hear, the list again. A stranger's search is a 404. Added by hand (batch 24). */
class AdSearchController extends Controller
{
    /** What may stand in the address of a list of ads. */
    private const KEYS = ['in', 'q', 'district', 'upazila', 'union', 'min', 'max', 'by', 'verified', 'condition', 'brand', 'model', 'f'];

    public function index(Request $request): Response
    {
        return $this->own('ad_searches::site.index', [
            'searches' => AdSearches::list($request->user()), 'most' => (int) AdSettings::get('searches_max'), 'smsOffered' => AdSearches::smsOffered($request->user()), 'open' => (bool) AdSettings::get('searches_on'),
        ]);
    }

    /** Behind the button of a list; whoever is signed out comes back here after signing in. */
    public function create(Request $request): Response|RedirectResponse
    {
        $filters = AdSearches::read($request->only(self::KEYS));

        if (! AdSearches::mayKeep($filters)) {
            return redirect()->route('ads.index')->with('status', __('ad_search.errors.'.(AdSettings::get('searches_on') ? 'wide' : 'off')));
        }

        return $this->own('ad_searches::site.create', [
            'filters' => $filters, 'address' => array_filter(['in' => $filters->category?->key]) + AdSearches::address($filters), 'smsOffered' => AdSearches::smsOffered($request->user()),
            'full' => AdSearches::count($request->user()) >= (int) AdSettings::get('searches_max'), 'most' => (int) AdSettings::get('searches_max'),
        ]);
    }

    public function store(AdSearchRequest $request): RedirectResponse
    {
        $typed = $request->only(self::KEYS);

        try {
            [, $new] = AdSearches::keep($request->user(), AdSearches::read($typed), $request->validated('name'), $request->validated('how'), $request->boolean('with_sms'));
        } catch (AdSearchException $e) {
            return redirect()->route('account.ad_searches.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('account.ad_searches.index')->with('status', __('ad_search.done.'.($new ? 'kept' : 'there')));
    }

    public function update(AdSearchRequest $request, string $search): RedirectResponse
    {
        AdSearches::change(AdSearches::mine($request->user(), $search), $request->user(), $request->validated('name'), $request->validated('how'), $request->boolean('with_sms'));

        return $this->back('changed');
    }

    public function set(Request $request, string $search): RedirectResponse
    {
        $on = $request->boolean('on');

        try {
            AdSearches::set(AdSearches::mine($request->user(), $search), $on);
        } catch (AdSearchException $e) {
            return redirect()->route('account.ad_searches.index')->withErrors([$e->field => $e->userMessage()]);
        }

        return $this->back($on ? 'on' : 'off');
    }

    /** Before it ends by itself: it goes on. */
    public function goOn(Request $request, string $search): RedirectResponse
    {
        AdSearches::visited(AdSearches::mine($request->user(), $search));

        return $this->back('goes_on');
    }

    /** The list with these filters; from the page and from the notice. */
    public function open(Request $request, string $search): RedirectResponse
    {
        $row = AdSearches::mine($request->user(), $search);
        $url = AdSearches::url($row);

        if ($url === null) {
            return redirect()->route('account.ad_searches.index')->withErrors(['search' => __('ad_search.errors.category')]);
        }

        AdSearches::visited($row);

        return redirect()->to($url);
    }

    public function destroy(Request $request, string $search): RedirectResponse
    {
        AdSearches::delete(AdSearches::mine($request->user(), $search));

        return $this->back('deleted');
    }

    private function back(string $done): RedirectResponse
    {
        return redirect()->route('account.ad_searches.index')->with('status', __('ad_search.done.'.$done));
    }

    /** @param array<string, mixed> $data */
    private function own(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
