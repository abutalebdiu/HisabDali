<?php

namespace App\Modules\Help\Support;

use App\Modules\Policies\Support\Markdown;

/**
 * M01.07 The markup an article may use (BR-M01.07-02, FR-M01.07-06):
 * "## heading", "- list", "1. list", "**bold**", [text](https://…) for hosts
 * in help.link_hosts, and [text](app://vouchers/new/sale) for app routes.
 * Anything else is refused on save, so a phone never renders untrusted
 * markup. A tour step is plain text only. Added by hand.
 *
 *     HelpMarkup::problems('<img src="x.png">')   // ['image']
 *     HelpMarkup::what(['image'])                 // "ছবি"
 *
 * Web pages draw the text with the shared Markdown of the Policies module
 * (read-only use): it escapes everything else, and app:// links show as
 * plain words on the web.
 *
 * Stand-in: an app:// route is checked by its shape only; the list of routes
 * declared in the server menu (M31.05) has no route keys yet.
 */
final class HelpMarkup
{
    public const APP_LINK = '#^app://[a-z0-9][a-z0-9_\-/]{0,119}$#';

    /**
     * What the text uses that is not allowed: html, image, table, link,
     * markup (any markup in a tour step). Empty when the text is fine.
     *
     * @return list<string>
     */
    public static function problems(?string $text, string $kind = 'article'): array
    {
        $text = (string) $text;
        $problems = [];

        if (preg_match('/<\s*img\b/i', $text) || str_contains($text, '![')) {
            $problems[] = 'image';
        }

        $withoutImages = preg_replace('/<\s*img\b[^>]*>/i', '', $text) ?? $text;

        if (preg_match('/<\s*[a-zA-Z!\/]/', $withoutImages)) {
            $problems[] = 'html';
        }

        if (preg_match('/^\s*\|.*\|\s*$/mu', $text)) {
            $problems[] = 'table';
        }

        if ($kind === 'tour_step') {
            if (preg_match('/(^\s*#{1,6}\s)|(^\s*[-*]\s)|(^\s*[0-9০-৯]+[.)]\s)|\*\*|\[[^\]]*\]\(/mu', $text)) {
                $problems[] = 'markup';
            }

            return $problems;
        }

        preg_match_all('/(?<!!)\[[^\]]*\]\(([^)\s]*)\)/u', $text, $links);

        foreach ($links[1] as $url) {
            if (! self::allowedLink($url)) {
                $problems[] = 'link';
                break;
            }
        }

        return $problems;
    }

    /** An https:// link to an allowed host (or one of its subdomains), or an app route. */
    public static function allowedLink(string $url): bool
    {
        if (preg_match(self::APP_LINK, $url)) {
            return true;
        }

        if (! str_starts_with($url, 'https://') || preg_match('/[\s"<>]/', $url)) {
            return false;
        }

        return self::hostAllowed(parse_url($url, PHP_URL_HOST), HelpSettings::linkHosts());
    }

    /** A video link: https:// on a host in help.video_hosts. */
    public static function allowedVideo(?string $url): bool
    {
        $url = (string) $url;

        return str_starts_with($url, 'https://') && self::hostAllowed(parse_url($url, PHP_URL_HOST), HelpSettings::videoHosts());
    }

    /** "ছবি, HTML" for MSG-M01.07-11 {what}. @param list<string> $problems */
    public static function what(array $problems, ?string $locale = null): string
    {
        return implode(', ', array_map(fn (string $p) => __('app_help.markup.'.$p, [], $locale), $problems));
    }

    /** Safe HTML for a web page. */
    public static function html(?string $text): string
    {
        return Markdown::toHtml($text);
    }

    /** The text without markup, for previews and search results. */
    public static function plain(?string $text, int $limit = 160): string
    {
        $lines = [];

        foreach (preg_split('/\R/u', (string) $text) as $line) {
            $line = preg_replace('/^\s*(#{1,6}|[-*]|[0-9০-৯]+[.)])\s+/u', '', $line) ?? $line;
            $line = Markdown::plain($line);

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return mb_strimwidth(implode(' ', $lines), 0, $limit, '…');
    }

    /** @param list<string> $allowed */
    private static function hostAllowed(mixed $host, array $allowed): bool
    {
        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        foreach ($allowed as $ok) {
            if ($host === $ok || str_ends_with($host, '.'.$ok)) {
                return true;
            }
        }

        return false;
    }
}
