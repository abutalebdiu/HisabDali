<?php

namespace App\Modules\HomeContent\Support;

use App\Models\Setting;
use App\Modules\HomeContent\Models\HomeFaq;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\Audit\Audit;
use App\Support\Site\ShopCatalog;
use App\Support\Site\ShopCategories;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M24.06 What the admin sets for the front page of the website (/) and of
 * the shop (/shop): a notice bar, the words of the welcome box, which parts
 * show and in what order, and picked categories, products and sellers. Kept
 * as the settings row "home.content"; with no row both pages are exactly as
 * they were made. Banners are App\Modules\Storefront, questions HomeFaq.
 *
 * A try-out (preview()) is kept beside it and shown to the admin alone.
 * Whatever is gone in the meantime (a product no longer sold, a closed
 * store) is left out by itself. Added by hand (batch 15).
 */
final class HomeContent
{
    public const KEY = 'home.content';

    public const DRAFT = 'home.content.draft';

    /** The parts of each page in the order they were made. */
    public const SECTIONS = [
        // 'spotlight' (batch 20, M80.11): personal ads that paid for a place; nothing at all while there is none.
        'site' => ['services', 'spotlight', 'types', 'steps', 'features', 'faq', 'pricing', 'app'],
        'shop' => ['perks', 'categories', 'picked', 'new', 'deals', 'popular', 'rows', 'vehicles', 'sellers', 'faq', 'sell'],
    ];

    public const PAGES = ['site', 'shop'];

    private static ?array $current = null;

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $page = fn (string $key) => ['title_bn' => null, 'title_en' => null, 'text_bn' => null, 'text_en' => null, 'order' => self::SECTIONS[$key], 'off' => []];

        return [
            'notice' => ['on' => false, 'bn' => null, 'en' => null, 'link' => null, 'from' => null, 'to' => null, 'place' => 'both'],
            'site' => $page('site'),
            'shop' => $page('shop'),
            'picks' => ['categories' => [], 'products' => [], 'sellers' => []],
        ];
    }

    /** What the pages use now. @return array<string, mixed> */
    public static function all(): array
    {
        return self::$current ??= self::merge(self::stored(self::KEY));
    }

    /** The admin's try-out, or what is live when there is none. @return array<string, mixed> */
    public static function draft(): array
    {
        $draft = self::stored(self::DRAFT);

        return $draft === [] ? self::all() : self::merge($draft);
    }

    public static function isChanged(): bool
    {
        return self::stored(self::KEY) !== [];
    }

    /** @param array<string, mixed> $content as defaults() */
    public static function save(array $content): void
    {
        DB::transaction(function () use ($content) {
            $old = self::all();
            $new = self::merge($content);
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            Setting::query()->whereKey(self::DRAFT)->delete();
            $changes = [];

            foreach ($new as $part => $values) {
                foreach ($values as $key => $value) {
                    if ($old[$part][$key] !== $value) {
                        $changes[$part.'.'.$key] = [self::flat($old[$part][$key]), self::flat($value)];
                    }
                }
            }

            Audit::record('admin.shop_front.content_updated', $setting, summary: __('home_content.audit.saved', [], 'bn'), changes: $changes, business: false);
        });
        self::$current = null;
    }

    /** Both pages as they were made. */
    public static function reset(): void
    {
        DB::transaction(function () {
            Setting::query()->whereKey([self::KEY, self::DRAFT])->delete();
            Audit::record('admin.shop_front.content_reset', null, summary: __('home_content.audit.reset', [], 'bn'), business: false);
        });
        self::$current = null;
    }

    /** Keep a try-out without showing it to anybody. @param array<string, mixed> $content */
    public static function keepDraft(array $content): void
    {
        Setting::query()->updateOrCreate(['key' => self::DRAFT], ['value' => self::merge($content)]);
    }

    /** Draw something with the try-out in place of what is live. */
    public static function withDraft(Closure $draw): mixed
    {
        $live = self::all();
        self::$current = self::draft();

        try {
            return $draw();
        } finally {
            self::$current = $live;
        }
    }

    /** Use these values without the database (tests). Null goes back to the database. @param array<string, mixed>|null $content */
    public static function fake(?array $content): void
    {
        self::$current = $content === null ? null : self::merge($content);
    }

    // --------------------------------------------------------- for the pages

    /** @return array{title: ?string, text: ?string, sections: list<string>, faqs: list<array{q: string, a: string}>} */
    public static function page(string $page): array
    {
        $set = self::all()[$page];

        return [
            'title' => self::words($set, 'title'),
            'text' => self::words($set, 'text'),
            'sections' => array_values(array_diff($set['order'], $set['off'])),
            'faqs' => self::faqs($page),
        ];
    }

    /** What the admin picked for the shop, only what buyers can open now. @return array{categories: list<array>, products: list<array>, sellers: list<array>} */
    public static function picked(): array
    {
        $picks = self::all()['picks'];

        return [
            'categories' => array_values(array_filter(array_map(ShopCategories::find(...), $picks['categories']))),
            'products' => array_values(array_filter(array_map(ShopCatalog::find(...), $picks['products']))),
            'sellers' => array_values(array_filter(array_map(self::seller(...), $picks['sellers']))),
        ];
    }

    /** The bar over a page today, or null. @return array{text: string, link: ?string, outside: bool}|null */
    public static function notice(string $page): ?array
    {
        $notice = self::all()['notice'];
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $text = app()->getLocale() === 'en' ? ($notice['en'] ?: $notice['bn']) : ($notice['bn'] ?: $notice['en']);

        if (! $notice['on'] || blank($text) || ! in_array($notice['place'], ['both', $page], true)
            || ($notice['from'] !== null && $today < $notice['from']) || ($notice['to'] !== null && $today > $notice['to'])) {
            return null;
        }

        $link = self::link($notice['link']);

        return ['text' => (string) $text, 'link' => $link === null ? null : (str_starts_with($link, '/') ? url($link) : $link), 'outside' => $link !== null && ! str_starts_with($link, '/')];
    }

    /**
     * An address the admin may link to: a page of this website ("/shop…") or
     * an https:// one; null for anything else ("//evil", javascript:, http).
     */
    public static function link(?string $typed): ?string
    {
        $typed = trim((string) $typed);

        if ($typed === '' || preg_match('/[\s\\\\<>"\']/u', $typed)) {
            return null;
        }

        if (preg_match('~^/(?!/)~', $typed)) {
            return $typed;
        }

        $parts = parse_url($typed);

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && filled($parts['host'] ?? null) && ! isset($parts['user']) ? $typed : null;
    }

    /** The store's own part of what was typed: its short address or the address of its page. */
    public static function storeSlug(string $typed): ?string
    {
        $typed = trim($typed);
        $typed = str_contains($typed, '/') ? (preg_match('~/([a-z0-9-]+)/?(?:[?#].*)?$~', $typed, $m) ? $m[1] : '') : $typed;

        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $typed) ? $typed : null;
    }

    /** A verified seller with a public store page and something on sale, as the front page shows it. @return array<string, mixed>|null */
    public static function seller(string $slug): ?array
    {
        $store = SellerStore::query()->where('slug', $slug)->where('is_published', true)->with('business')->first();

        return $store?->business === null || ! in_array((string) $store->business_id, array_map(strval(...), PublicListings::sellerIds()), true) ? null : ShopCatalog::seller(PublicListings::seller($store->business));
    }

    // -------------------------------------------------------------- inside

    /** @return list<array{q: string, a: string}> */
    private static function faqs(string $page): array
    {
        try {
            return HomeFaq::query()->where('is_active', true)->whereIn('place', ['both', $page])->orderBy('sort')->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (HomeFaq $f) => ['q' => $f->question(), 'a' => $f->answer()])->all();
        } catch (Throwable) {
            // No database yet: the page opens without them.
            return [];
        }
    }

    /** The admin's own words in the page language; the other language's when only that was written. */
    private static function words(array $set, string $key): ?string
    {
        $en = app()->getLocale() === 'en';

        return ($set[$key.($en ? '_en' : '_bn')] ?: $set[$key.($en ? '_bn' : '_en')]) ?: null;
    }

    /** @return array<string, mixed> */
    private static function stored(string $key): array
    {
        try {
            return (array) (Setting::query()->find($key)?->value ?? []);
        } catch (Throwable) {
            return [];
        }
    }

    /** What was saved over the defaults: unknown keys go, parts made later stand at their own place. @return array<string, mixed> */
    private static function merge(array $saved): array
    {
        $out = [];

        foreach (self::defaults() as $part => $defaults) {
            $out[$part] = array_replace($defaults, array_intersect_key((array) ($saved[$part] ?? []), $defaults));
        }

        foreach (self::PAGES as $page) {
            $order = array_values(array_unique(array_intersect((array) $out[$page]['order'], self::SECTIONS[$page])));

            foreach (self::SECTIONS[$page] as $i => $section) {
                if (! in_array($section, $order, true)) {
                    array_splice($order, $i, 0, [$section]);
                }
            }

            $out[$page]['order'] = $order;
            $out[$page]['off'] = array_values(array_intersect((array) $out[$page]['off'], self::SECTIONS[$page]));
        }

        foreach ($out['picks'] as $key => $list) {
            $out['picks'][$key] = array_values(array_unique(array_filter(array_map(strval(...), (array) $list), filled(...))));
        }

        return $out;
    }

    private static function flat(mixed $value): mixed
    {
        return is_array($value) ? implode(', ', $value) : $value;
    }
}
