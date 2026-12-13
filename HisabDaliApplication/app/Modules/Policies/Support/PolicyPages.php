<?php

namespace App\Modules\Policies\Support;

use App\Modules\Policies\Models\PolicyDocument;
use Illuminate\Support\Collection;

/**
 * Read side of M24.04 for the public website (PG-P05 /terms, /privacy;
 * later PG-W23 /policies/{type}) and the app (PG-A69). Only published and
 * superseded versions are public; drafts never show (FR-M24.04-11).
 *
 * The website's policy page (resources/views/site/policy.blade.php) shows
 * a list of ['title' => ..., 'text' => ...] sections taken from the
 * language file today. sections() gives the same list from the live
 * version, or null while none is published, so the site can switch with
 * a fallback:
 *
 *     $sections = PolicyPages::sections('terms') ?? __('site.terms.sections');
 */
class PolicyPages
{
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

    /** The live text as safe HTML, or null. */
    public static function html(string $docType, ?string $locale = null): ?string
    {
        return self::live($docType)?->html($locale);
    }
}
