<?php

namespace App\Modules\Trips\Support;

use App\Models\Account;
use App\Models\Business;
use Carbon\CarbonImmutable;

/** M39.04 Fixed values of the trips, from config('hisabdali.trips'), and which heading of the books each cost of the road goes to. Added by hand (batch 24). */
final class TripSettings
{
    /** The customer owes it (by party and trip); the income of the vehicle; what less was paid, on a line of its own. */
    public const DUE = '1100';

    public const INCOME = '4952';

    public const REDUCTION = '4960';

    /** Costs of the road, in the order of the form. */
    public const COSTS = ['fuel', 'toll', 'ferry', 'food', 'loading', 'driver_pay', 'helper_pay', 'commission', 'other'];

    public const PAPERS = ['a4', 'a5', 'thermal80'];

    private const FIXED = [
        'per_page' => 20,
        // Costs may still be written so many days after a trip ended.
        'cost_days' => 30,
        'kg_per_maund' => 40,
        // The last trips a trip is compared with.
        'compare_trips' => 20,
        'loads_max' => 30,
        'weight_max' => 100000,
        // A trip can be planned so many days ahead, and written so many days back.
        'ahead_days' => 365,
        'back_days' => 365,
        'reason_min' => 3,
        'bill_max' => 100,
        // Codes of the headings by chart template (ChartTemplates); "all" for those not named. [To confirm with the accountant.]
        'cost_heads' => [
            'all' => ['fuel' => '5120', 'toll' => '5120', 'ferry' => '5120', 'food' => '5290', 'loading' => '5140', 'driver_pay' => '5140', 'helper_pay' => '5140', 'commission' => '5120', 'other' => '5290'],
            'general' => ['fuel' => '5180', 'food' => '5130'],
            'farm' => ['fuel' => '5180', 'toll' => '5200', 'ferry' => '5200', 'commission' => '5200'],
            'shop' => ['food' => '5170'],
        ],
        'cost_head_default' => '5290',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.trips.'.$key, self::FIXED[$key] ?? null);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /**
     * The heading of each cost in the books of this business; the one for "other expenses" when a heading was closed or taken away.
     *
     * @return array<string, Account> cost => account
     */
    public static function heads(Business $business): array
    {
        $id = (string) $business->getKey();
        $template = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $id)->whereNotNull('template_key')->value('template_key');
        $heads = (array) self::get('cost_heads');
        $codes = array_replace((array) ($heads['all'] ?? []), (array) ($heads[$template] ?? []));
        $default = (string) self::get('cost_head_default');
        $accounts = Account::query()->withoutGlobalScope('business')->where('business_id', $id)->pickable()->headings('expense')->whereIn('code', [...array_values($codes), $default])->get()->keyBy('code');
        $out = [];

        foreach (self::COSTS as $cost) {
            $account = $accounts->get($codes[$cost] ?? $default) ?? $accounts->get($default);

            if ($account !== null) {
                $out[$cost] = $account;
            }
        }

        return $out;
    }
}
