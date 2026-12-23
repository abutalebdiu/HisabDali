<?php

namespace App\Support\Site;

use App\Modules\ServiceCatalog\Models\ServiceCategory;

/**
 * One category list for the whole market (owner's decision, 13 December
 * 2026; M04.02, M16.02, M80.01, M81.01). Each category says where it runs:
 * the shop (M15–M19), personal ads (M80), service booking (M81), or several.
 *
 * The kinds of service are the admin's since batch 22 (service_categories,
 * M81.01): their names, pictures, order and whether they are on. Only while
 * that table is empty do the names here stand for them.
 *
 * Shop categories are taken from SampleCatalog so the shop and this list
 * never drift apart; the rest are added here.
 */
class MarketCategories
{
    public const SECTIONS = ['shop', 'ads', 'services'];

    /** Shop categories that also take personal ads. */
    private const SHOP_AND_ADS = ['electronics', 'vehicles', 'household', 'clothing', 'books', 'farm-tools'];

    /** @return list<array{slug: string, icon: string, bn: string, en: string, in: list<string>, group: string}> */
    public static function all(): array
    {
        $list = [];
        foreach (SampleCatalog::categories() as $c) {
            $list[] = [
                'slug' => $c['slug'], 'icon' => $c['icon'], 'bn' => $c['bn'], 'en' => $c['en'],
                'in' => in_array($c['slug'], self::SHOP_AND_ADS, true) ? ['shop', 'ads'] : ['shop'],
                'group' => 'goods',
            ];
        }

        // Ads only, and services. "group" decides the heading on the ads page:
        // goods, or service ads (contact only, not a booking).
        $rows = [
            ['property', '🏠', 'বাড়ি ও জমি', 'Homes and land', ['ads'], 'goods'],
            ['animals', '🐄', 'পশুপাখি', 'Animals and birds', ['ads'], 'goods'],
            ['business-equipment', '🏭', 'ব্যবসার যন্ত্র', 'Business equipment', ['ads'], 'goods'],
            ['ac', '❄️', 'এসি সার্ভিস ও মেরামত', 'AC service and repair', ['services', 'ads'], 'service'],
            ['appliance', '🧊', 'ফ্রিজ ও ঘরের যন্ত্র', 'Fridge and home appliances', ['services', 'ads'], 'service'],
            ['tv', '📺', 'টিভি লাগানো ও মেরামত', 'TV fitting and repair', ['services'], 'service'],
            ['mobile-computer', '💻', 'মোবাইল ও কম্পিউটার মেরামত', 'Mobile and computer repair', ['services', 'ads'], 'service'],
            ['electric', '💡', 'ইলেকট্রিকের কাজ', 'Electrical work', ['services', 'ads'], 'service'],
            ['plumbing', '🚰', 'প্লাম্বিং', 'Plumbing', ['services', 'ads'], 'service'],
            ['cleaning', '🧽', 'ঘর পরিষ্কার', 'Home cleaning', ['services'], 'service'],
            ['shifting', '📦', 'বাসা বদল', 'House shifting', ['services', 'ads'], 'service'],
            ['tuition', '🎓', 'টিউশন ও কোচিং', 'Tuition and coaching', ['ads'], 'service'],
        ];
        foreach ($rows as $r) {
            $list[] = ['slug' => $r[0], 'icon' => $r[1], 'bn' => $r[2], 'en' => $r[3], 'in' => $r[4], 'group' => $r[5]];
        }

        return self::withServices($list);
    }

    /**
     * The admin's kinds of service in their order, after everything else; one
     * that takes ads too keeps doing so when booking is off for it.
     *
     * @param  list<array{slug: string, icon: string, bn: string, en: string, in: list<string>, group: string}>  $list
     * @return list<array{slug: string, icon: string, bn: string, en: string, in: list<string>, group: string}>
     */
    private static function withServices(array $list): array
    {
        // Read once for a page: some lists ask for every row they show.
        $seen = request()->attributes;

        if (! $seen->has(self::class)) {
            $seen->set(self::class, ServiceCategory::query()->orderBy('position')->orderBy('name_en')->get()->all());
        }

        $kinds = $seen->get(self::class);

        if ($kinds === []) {
            return $list;
        }

        $ads = [];
        $rest = [];

        foreach ($list as $c) {
            if (! in_array('services', $c['in'], true)) {
                $rest[] = $c;
            } elseif (in_array('ads', $c['in'], true)) {
                $ads[$c['slug']] = $c;
            }
        }

        foreach ($kinds as $kind) {
            $rest[] = ['slug' => $kind->slug, 'icon' => (string) $kind->icon, 'bn' => $kind->name_bn, 'en' => $kind->name_en, 'group' => 'service',
                'in' => [...($kind->is_active ? ['services'] : []), ...(isset($ads[$kind->slug]) ? ['ads'] : [])]];
            unset($ads[$kind->slug]);
        }

        // A kind the admin deleted: its ads stay.
        return [...$rest, ...array_values(array_map(fn (array $c) => ['in' => ['ads']] + $c, $ads))];
    }

    /** Categories that run in one section, in list order. */
    public static function in(string $section): array
    {
        return array_values(array_filter(self::all(), fn (array $c) => in_array($section, $c['in'], true)));
    }

    public static function find(?string $slug): ?array
    {
        foreach (self::all() as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }

        return null;
    }
}
