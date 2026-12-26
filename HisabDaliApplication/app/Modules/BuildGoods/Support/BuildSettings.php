<?php

namespace App\Modules\BuildGoods\Support;

/** M64 Settings of a building materials shop (config hisabdali.building_materials) with what holds when one is missing. Added by hand (batch 38). */
final class BuildSettings
{
    private const DEFAULTS = [
        // Kilos of one metre of rod by size in mm: Rahim Super Extreme Ltd, bar reckoner. A start value; a shop may write its own.
        'rod_kg_metre' => ['8' => '0.395', '10' => '0.617', '12' => '0.888', '16' => '1.578', '20' => '2.466', '22' => '2.984', '25' => '3.853', '28' => '4.834', '32' => '6.313', '40' => '9.865'],
        'metre_of_foot' => '0.3048',
        // A bag of cement is usually so many kilos; may be changed for each brand.
        'cement_kg_bag' => '50',
        // Most lines of one form (goods for a site, a straight delivery), most goods in a list to choose from.
        'lines' => 8, 'choices_max' => 400,
        // Sales on credit that are for no site yet, on the page of a customer.
        'untied_max' => 60,
        // Hours between which the morning notice of deliveries goes out.
        'news_hours' => [7, 11],
        // Days ahead a delivery can be planned.
        'plan_days' => 90,
        'per_page' => 50,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.building_materials.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** Kilos of a metre of rod of this size, as the book has it; null when it has none. */
    public static function rodWeight(?string $mm): ?string
    {
        return is_numeric($mm) ? (((array) self::get('rod_kg_metre'))[(string) (float) $mm] ?? null) : null;
    }

    /** @return list<string> */
    public static function rodSizes(): array
    {
        return array_map(strval(...), array_keys((array) self::get('rod_kg_metre')));
    }
}
