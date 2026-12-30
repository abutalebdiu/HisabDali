<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\ContactRequest;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\HomeContent\Support\HomeContent;
use App\Modules\Policies\Models\HelpArticle;
use App\Modules\Policies\Support\HelpArticles;
use App\Modules\Policies\Support\PolicyPages;
use App\Modules\SiteMessages\Models\SiteMessage;
use App\Modules\SiteMessages\Support\SiteMessageException;
use App\Modules\SiteMessages\Support\SiteMessages;
use App\Support\Site\BusinessGuide;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public website pages (MS1a part 1, SRS Part 1 §4.3 PG-P01–P10). The contact
 * form reaches the admins since batch 20 (App\Modules\SiteMessages).
 */
class PageController extends Controller
{
    public function home(): View
    {
        // What stands there and in what order is the admin's (M24.06, batch 15).
        return view('site.home', ['types' => BusinessTypeCatalog::guides(), 'content' => HomeContent::page('site')]);
    }

    public function features(): View
    {
        return view('site.features', ['types' => BusinessTypeCatalog::guides()]);
    }

    /** The business types with search and group filter, as the admins set them (M31.02). */
    public function businessTypes(Request $request): View
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $group = array_key_exists((string) $request->query('group'), BusinessGuide::groups()) ? (string) $request->query('group') : null;

        return view('site.types', [
            'types' => BusinessTypeCatalog::guides($group, $query),
            'groups' => BusinessGuide::groups(),
            'group' => $group,
            'query' => $query,
        ]);
    }

    /** One business type: what it gets, its menus and a day's work. */
    public function businessType(string $code): View
    {
        // A type an admin closed is not shown to visitors.
        $type = BusinessTypeCatalog::guide($code);
        abort_if($type === null || $type['status'] === 'closed', 404);

        $others = array_slice(array_values(array_filter(BusinessTypeCatalog::guides($type['group']), fn ($t) => $t['code'] !== $code)), 0, 4);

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

    /** PG-P10: saved for the admins (/admin/site_messages) before the page says that it was sent. */
    public function contactStore(ContactRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            // The page sends no kind; a visit to a seller is asked for elsewhere (PG-P18).
            $message = SiteMessages::send(SiteMessage::CONTACT, [
                'name' => $data['name'], 'mobile' => $data['mobile'], 'subject' => filled($data['subject'] ?? null) ? $data['subject'] : (string) __('site_messages.kinds.contact'), 'body' => $data['message'] ?? null,
            ], $request->user());
        } catch (SiteMessageException $e) {
            return redirect()->route('site.contact')->withInput()->withErrors(['message' => $e->userMessage()]);
        }

        return redirect()->route('site.contact')->with('sent', $message->number);
    }

    /** Help centre with a simple search over topics and articles. */
    public function help(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $topics = self::helpTopics();

        if ($query !== '') {
            $needle = mb_strtolower($query);
            $topics = array_values(array_filter(array_map(function (array $topic) use ($needle) {
                if (str_contains(mb_strtolower($topic['title']), $needle)) {
                    return $topic;
                }
                $topic['articles'] = array_values(array_filter($topic['articles'], fn (array $a) => str_contains(mb_strtolower($a['title'].' '.strip_tags((string) $a['html'])), $needle)));

                return $topic['articles'] ? $topic : null;
            }, $topics)));
        }

        return view('site.help', ['topics' => $topics, 'query' => $query]);
    }

    /**
     * The published help articles by topic; while there is none, the titles of the language file without a text to open.
     *
     * @return list<array{title: string, articles: list<array{title: string, html: ?string}>}>
     */
    private static function helpTopics(): array
    {
        try {
            $topics = HelpArticles::topics();
        } catch (QueryException) {
            // No table yet.
            $topics = [];
        }

        return $topics === []
            ? array_map(fn (array $t) => ['title' => $t['title'], 'articles' => array_map(fn (string $a) => ['title' => $a, 'html' => null], $t['articles'])], __('site.help.topics'))
            : array_map(fn (array $t) => ['title' => $t['title'], 'articles' => array_map(fn (HelpArticle $a) => ['title' => $a->title(), 'html' => $a->html()], $t['items'])], $topics);
    }

    public function terms(): View
    {
        return view('site.policy', PolicyPages::page('terms'));
    }

    public function privacy(): View
    {
        return view('site.policy', PolicyPages::page('privacy'));
    }
}
