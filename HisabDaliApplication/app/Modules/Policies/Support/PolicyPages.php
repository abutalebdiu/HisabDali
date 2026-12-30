<?php

namespace App\Modules\Policies\Support;

use App\Modules\Policies\Models\PolicyDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Read side of M24.04 for the public website (PG-P05 /terms, /privacy;
 * later PG-W23 /policies/{type}) and the app (PG-A69). Only published and
 * superseded versions are public; drafts never show (FR-M24.04-11).
 *
 * page() is what /terms, /privacy and /policies/{type}[/{version}] show
 * (batch 49): the live version or an older one, its day, what changed and the
 * versions before it. Only terms and privacy have a text in the language
 * files for a site on which nothing is published yet.
 */
class PolicyPages
{
    /** These have their own short addresses, and a text for a site without any published version. */
    public const OWN_PAGES = ['terms', 'privacy'];

    /** Cache: which other policies are live; forgotten when a version is saved (PolicyDocument::booted). */
    public const MORE = 'policies.more';

    /** The live version of a type, or null. */
    public static function live(string $docType): ?PolicyDocument
    {
        return PolicyDocument::liveOf($docType);
    }

    /** One public version ("1.0"), or null. */
    public static function version(string $docType, string $version): ?PolicyDocument
    {
        return PolicyDocument::query()->public()->where('doc_type', $docType)->where('version', $version)->first();
    }

    /** Every public version of a type, newest first (the "আগের সংস্করণ" list). */
    public static function history(string $docType): Collection
    {
        return PolicyDocument::query()->public()->where('doc_type', $docType)->orderByDesc('published_at')->get();
    }

    /** Title of the live version in the page language, or null. */
    public static function title(string $docType, ?string $locale = null): ?string
    {
        return self::live($docType)?->title($locale);
    }

    /**
     * The live text cut into the sections the website shows, or null while
     * nothing is published.
     *
     * @return ?list<array{title: string, text: string}>
     */
    public static function sections(string $docType, ?string $locale = null): ?array
    {
        $live = self::live($docType);

        return $live ? Markdown::sections($live->body($locale)) : null;
    }

    /** The public address of a policy, or of one version of it. */
    public static function url(string $docType, ?string $version = null): string
    {
        return match (true) {
            $version !== null => route('site.policy.version', [$docType, $version]),
            in_array($docType, self::OWN_PAGES, true) => route('site.'.$docType),
            default => route('site.policy', $docType),
        };
    }

    /** The other policies that are published, for the foot of the page. @return array<string, string> type => address */
    public static function more(): array
    {
        try {
            $types = Cache::remember(self::MORE, 600, fn () => PolicyDocument::query()->live()->whereNotIn('doc_type', self::OWN_PAGES)->pluck('doc_type')->all());
        } catch (Throwable) {
            // The foot of an error page asks for no database.
            return [];
        }

        return collect(PolicyDocument::TYPES)->intersect($types)->mapWithKeys(fn (string $t) => [$t => self::url($t)])->all();
    }

    /**
     * A page of the website: the live version, or an older one by its number;
     * null when there is no such page.
     *
     * @return array{type: string, title: string, doc: ?PolicyDocument, old: bool, parts: list<string>, html: ?string, sections: list<array{title: string, text: string}>, history: Collection}|null
     */
    public static function page(string $docType, ?string $version = null): ?array
    {
        $doc = $version === null ? self::live($docType) : self::version($docType, $version);

        if ($doc === null && ($version !== null || ! in_array($docType, self::OWN_PAGES, true))) {
            return null;
        }

        if ($doc === null) {
            return ['type' => $docType, 'title' => (string) __('site.'.$docType.'.title'), 'doc' => null, 'old' => false, 'parts' => array_column((array) __('site.'.$docType.'.sections'), 'title'), 'html' => null, 'sections' => (array) __('site.'.$docType.'.sections'), 'history' => collect()];
        }

        [$html, $parts] = self::withMarks($doc->html());

        return ['type' => $docType, 'title' => $doc->title(), 'doc' => $doc, 'old' => ! $doc->isLive(), 'parts' => $parts, 'html' => $html, 'sections' => [], 'history' => self::history($docType)->reject(fn (PolicyDocument $d) => $d->is($doc))->values()];
    }

    /** Each heading gets a mark, so that the list of contents can lead there. @return array{0: string, 1: list<string>} */
    private static function withMarks(string $html): array
    {
        $parts = [];
        $html = (string) preg_replace_callback('#<h2>(.*?)</h2>#s', function (array $m) use (&$parts) {
            $parts[] = html_entity_decode(strip_tags($m[1]), ENT_QUOTES);

            return '<h2 id="part-'.count($parts).'">'.$m[1].'</h2>';
        }, $html);

        return [$html, $parts];
    }

    /** The live text as safe HTML, or null. */
    public static function html(string $docType, ?string $locale = null): ?string
    {
        return self::live($docType)?->html($locale);
    }
}
