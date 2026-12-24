<?php

namespace App\Modules\MosqueAssets\Support;

/** M48.07 Limits of the pages of assets: config hisabdali.mosque_assets over these. Added by hand (batch 30). */
final class AssetsSettings
{
    private const DEFAULTS = [
        'per_page' => 50, 'look_max' => 300, 'incomes_on_page' => 12,
        // The most of a rent and of an income, in taka;.
        'max_sum' => 100000000,
        // A thing that nobody looked at for so many months is told on the page.
        'look_months' => 12,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.mosque_assets.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
