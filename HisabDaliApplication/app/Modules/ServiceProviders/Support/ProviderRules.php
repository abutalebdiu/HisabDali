<?php

namespace App\Modules\ServiceProviders\Support;

/** M81.02, M81.03 Fixed numbers of the provider's pages; config('hisabdali.services.provider.<key>') may say something else. Added by hand (batch 22). */
final class ProviderRules
{
    private const FIXED = [
        'number_prefix' => 'SP',
        'number_pad' => 5,
        'per_page' => 25,
        // Most districts and upazilas of one provider; lines of its labour and parts list; empty lines the form offers.
        'areas_max' => 200,
        'rates_max' => 100,
        'rates_blank' => 5,
        // Providers shown for one service in one place, after sorting.
        'cards_max' => 60,
        // Days off can be written this many days ahead.
        'off_ahead' => 365,
        'about_max' => 1000,
        'years_max' => 60,
        'at_once_max' => 50,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.provider.'.$key, self::FIXED[$key] ?? null);
    }
}
