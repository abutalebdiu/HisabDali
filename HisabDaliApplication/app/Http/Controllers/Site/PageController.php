<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\ContactRequest;
use App\Modules\HomeContent\Support\HomeContent;
use App\Support\Site\BusinessGuide;
use App\Support\Site\SiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public website pages (MS1a part 1, SRS Part 1 §4.3 PG-P01–P10). The contact
 * form is checked and shows a thank-you note, but nothing is sent until the
 * module behind it is approved.
 */
class PageController extends Controller
{
    public function home(): View
    {
        // What stands there and in what order is the admin's (M24.06, batch 15).
        return view('site.home', ['types' => SiteContent::businessTypes(), 'content' => HomeContent::page('site')]);
    }

    public function features(): View
    {
        return view('site.features', ['types' => SiteContent::businessTypes()]);
    }

    /** All 46 business types with search and group filter. */
    public function businessTypes(Request $request): View
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $group = array_key_exists((string) $request->query('group'), BusinessGuide::groups()) ? (string) $request->query('group') : null;

        return view('site.types', [
            'types' => BusinessGuide::all($group, $query),
            'groups' => BusinessGuide::groups(),
            'group' => $group,
            'query' => $query,
        ]);
    }

    /** One business type: what it gets, its menus and a day's work. */
    public function businessType(string $code): View
    {
        $type = BusinessGuide::find($code);
        abort_if($type === null, 404);

        $others = array_slice(array_values(array_filter(BusinessGuide::all($type['group']), fn ($t) => $t['code'] !== $code)), 0, 4);

        return view('site.type', ['type' => $type, 'others' => $others, 'group' => BusinessGuide::groups()[$type['group']]]);
    }

    public function pricing(): View
    {
        return view('site.pricing');
    }

    /** PG-P19 Sell on HisabDali: who can sell what, sale areas and charges (M15.11–M15.14, M19.08). */
    public function sell(): View
    {
        return view('site.sell');
    }

    public function about(): View
    {
        return view('site.about');
    }

    public function contact(): View
    {
        return view('site.contact');
    }

    /** Sample: the message is checked and not sent (PG-P10). */
    public function contactStore(ContactRequest $request): RedirectResponse
    {
        return redirect()->route('site.contact')->with('sent', true);
    }

    /** Help centre with a simple search over topic and article titles. */
    public function help(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $topics = __('site.help.topics');

        if ($query !== '') {
            $needle = mb_strtolower($query);
            $topics = array_values(array_filter(array_map(function (array $topic) use ($needle) {
                if (str_contains(mb_strtolower($topic['title']), $needle)) {
                    return $topic;
                }
                $topic['articles'] = array_values(array_filter($topic['articles'], fn ($a) => str_contains(mb_strtolower($a), $needle)));

                return $topic['articles'] ? $topic : null;
            }, $topics)));
        }

        return view('site.help', ['topics' => $topics, 'query' => $query]);
    }

    public function terms(): View
    {
        return view('site.policy', ['page' => 'terms']);
    }

    public function privacy(): View
    {
        return view('site.policy', ['page' => 'privacy']);
    }
}
