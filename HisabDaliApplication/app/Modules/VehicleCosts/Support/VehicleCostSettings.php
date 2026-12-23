<?php

namespace App\Modules\VehicleCosts\Support;

use Illuminate\Support\Carbon;

/** M37.05 Settings from config('hisabdali.vehicle_costs.*'), with these values when one is not there. Added by hand (batch 24). */
final class VehicleCostSettings
{
    private const DEFAULTS = [
        'part_rows' => 12,
        'stock_rows' => 8,
        'open_rows' => 3,
        'items_max' => 500,
        'repeat_days' => 90,
        'repeat_shown' => 10,
        'km_least' => 100,
        'accounts' => [
            'farm' => ['5190' => 'repair', '5180' => 'fuel'],
            'shop' => ['5160' => 'repair', '5180' => 'papers'],
            'service' => ['5160' => 'repair'],
            'general' => ['5160' => 'repair', '5180' => 'fuel'],
        ],
        // Only lines with a vehicle on them are asked, so "তেল" is fuel.
        'words' => [
            'papers' => ['ফিটনেস', 'টোকেন', 'পারমিট', 'বীমা', 'ইনস্যুরেন্স', 'ইন্স্যুরেন্স', 'কাগজ', 'লাইসেন্স', 'fitness', 'tax token', 'permit', 'insurance'],
            'fuel' => ['জ্বালানি', 'ডিজেল', 'পেট্রল', 'পেট্রোল', 'অকটেন', 'তেল', 'গ্যাস', 'fuel', 'diesel', 'petrol', 'octane'],
            'repair' => ['মেরামত', 'পার্টস', 'টায়ার', 'repair', 'spare part', 'tyre'],
        ],
        'spans' => [1, 3, 12],
        'back_months' => 60,
        'per_page' => 25,
    ];

    /** Kinds of cost and of income, in the order they are shown. */
    public const COSTS = ['repair', 'fuel', 'papers', 'accident', 'other'];

    /** Loss in value (M33.05, batch 25): a kind of its own, shown only where there is any. */
    public const WEAR = 'depreciation';

    public const INCOMES = ['deposit', 'rent', 'trip', 'other_income'];

    /** Tickets of a bus (M40.03, batch 26): there only when some were sold. */
    public const TICKET = 'ticket';

    public static function get(string $key): mixed
    {
        return config('hisabdali.vehicle_costs.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** The kinds of cost to show for these sums. @param array<string, int> $sums @return list<string> */
    public static function costKinds(array $sums): array
    {
        return ($sums[self::WEAR] ?? 0) === 0 ? self::COSTS : [...self::COSTS, self::WEAR];
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }
}
