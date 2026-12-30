<?php

namespace App\Modules\FishPonds\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Livestock\Support\LivestockSettings;

/** M85.01 Values of ponds and their leases; config('hisabdali.fish_ponds.…') wins over these. Added by hand (batch 47). */
final class PondSettings
{
    private const DEFAULTS = [
        // Units of the app a size may be typed in; those without a value here (বিঘা where nobody set it) are left out of the form.
        'units' => ['decimal', 'bigha', 'acre', 'katha', 'hectare'],
        'many_max' => 30,
        'area_max' => 100000,
        'lease_ponds_max' => 30,
        'remind_days' => 7,
        'remind_max' => 60,
        // News that a lease ends, so many days before; the same as for land (farm.lease.ending_notice_days).
        'end_days' => 30,
        'news_time' => '09:25',
        // Heading of the lease in the books, by the chart of accounts (to confirm with the accountant).
        'lease_account' => ['farm' => '5170', 'shop' => '5100', 'service' => '5100', 'general' => '5100'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.fish_ponds.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return LivestockSettings::today();
    }

    public static function leaseAccount(Business $business): string
    {
        $codes = (array) self::get('lease_account');

        return (string) ($codes[ChartTemplates::templateFor($business->type)] ?? $codes['general']);
    }
}
