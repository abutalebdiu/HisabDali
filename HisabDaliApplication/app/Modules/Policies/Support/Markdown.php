<?php

namespace App\Modules\Policies\Support;

/**
 * The simple Markdown of policy pages and help articles (BR-M01.07-02 as
 * used by M24.04): headings (#, ##, ###), lists (- item, 1. item),
 * **bold**, and links to https:// addresses or to /pages on this site.
 * No HTML, pictures or tables: problems() names them so the form can
 * refuse the text, and toHtml() escapes everything else.
 *
 *     Markdown::toHtml("## ১. সেবা\n\nহিসাবডালি **সহজ** হিসাব।")
 *     // <h2>১. সেবা</h2><p>হিসাবডালি <strong>সহজ</strong> হিসাব।</p>
 */
class Markdown
{
    /** Safe HTML for a page. # and ## become h2, ### h3 (the page title is the h1). */
    public static function toHtml(?string $text): string
    {
        $html = [];
        $paragraph = [];
        $list = null;
        $items = [];

        $flushParagraph = function () use (&$paragraph, &$html): void {
            if ($paragraph !== []) {
                $html[] = '<p>'.implode('<br>', array_map([self::class, 'inline'], $paragraph)).'</p>';
                $paragraph = [];
            }
        };
        $flushList = function () use (&$list, &$items, &$html): void {
            if ($list !== null) {
                $html[] = "<{$list}>".implode('', array_map(fn ($i) => '<li>'.self::inline($i).'</li>', $items))."</{$list}>";
                $list = null;
                $items = [];
            }
        };

        foreach (preg_split('/\R/u', (string) $text) as $line) {
            $line = rtrim($line);

            if (trim($line) === '') {
                $flushParagraph();
                $flushList();

                continue;
            }

            if (preg_match('/^\s*(#{1,3})\s+(.+)$/u', $line, $m)) {
                $flushParagraph();
                $flushList();
                // # and ## become h2, ### h3.
                $level = strlen($m[1]) === 3 ? 3 : 2;
                $html[] = "<h{$level}>".self::inline($m[2])."</h{$level}>";

                continue;
            }

            $kind = null;

            if (preg_match('/^\s*[-*]\s+(.+)$/u', $line, $m)) {
                [$kind, $item] = ['ul', $m[1]];
            } elseif (preg_match('/^\s*[0-9০-৯]+[.)]\s+(.+)$/u', $line, $m)) {
                [$kind, $item] = ['ol', $m[1]];
            }

            if ($kind !== null) {
                $flushParagraph();

                if ($list !== $kind) {
                    $flushList();
                    $list = $kind;
                }

                $items[] = $item;

                continue;
            }

            $flushList();
            $paragraph[] = trim($line);
        }

        $flushParagraph();
        $flushList();

        return implode("\n", $html);
    }

    /** Bold and links inside one line; everything else is escaped. */
    public static function inline(string $text): string
    {
        $safe = e($text);

        $safe = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $safe) ?? $safe;

        return preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function (array $m) {
            $url = html_entity_decode($m[2], ENT_QUOTES);

            if (! self::allowedLink($url)) {
                return $m[1];
            }

            $external = str_starts_with($url, 'https://');

            return '<a href="'.e($url).'"'.($external ? ' rel="nofollow noopener" target="_blank"' : '').'>'.$m[1].'</a>';
        }, $safe) ?? $safe;
    }

    /** A link to an https:// address or to a page of this site ("/terms"). */
    public static function allowedLink(string $url): bool
    {
        return (bool) preg_match('#^(https://[^\s"<>]+|/[a-zA-Z0-9/_\-]*)$#', $url);
    }

    /**
     * What the text uses that is not allowed: "html", "image", "table",
     * "link". Empty when the text is fine.
     *
     * @return list<string>
     */
    public static function problems(?string $text): array
    {
        $text = (string) $text;
        $problems = [];

        if (preg_match('/<\s*[a-zA-Z!\/]/', $text)) {
            $problems[] = 'html';
        }

        if (str_contains($text, '![')) {
            $problems[] = 'image';
        }

        if (preg_match('/^\s*\|.*\|\s*$/mu', $text)) {
            $problems[] = 'table';
        }

        preg_match_all('/\[[^\]]+\]\(([^)\s]+)\)/u', $text, $links);

        foreach ($links[1] as $url) {
            if (! self::allowedLink($url)) {
                $problems[] = 'link';
                break;
            }
        }

        return $problems;
    }

    /**
     * The text cut at its "## " headings, as the website's policy page shows
     * it today: [['title' => '১. সেবা', 'text' => '...'], ...]. Text before
     * the first heading goes under an empty title. Markup is taken out.
     *
     * @return list<array{title: string, text: string}>
     */
    public static function sections(?string $text): array
    {
        $sections = [];
        $current = null;

        foreach (preg_split('/\R/u', (string) $text) as $line) {
            if (preg_match('/^\s*#{1,3}\s+(.+)$/u', $line, $m)) {
                if ($current !== null) {
                    $sections[] = $current;
                }
                $current = ['title' => self::plain($m[1]), 'text' => ''];

                continue;
            }

            $current ??= ['title' => '', 'text' => ''];
            $plain = self::plain(preg_replace('/^\s*([-*]|[0-9০-৯]+[.)])\s+/u', '• ', $line) ?? $line);

            if ($plain !== '') {
                $current['text'] = trim($current['text'].' '.$plain);
            }
        }

        if ($current !== null && ($current['title'] !== '' || $current['text'] !== '')) {
            $sections[] = $current;
        }

        return $sections;
    }

    /** One line without its markup. */
    public static function plain(string $line): string
    {
        $line = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $line) ?? $line;

        return trim(str_replace('**', '', $line));
    }
}
