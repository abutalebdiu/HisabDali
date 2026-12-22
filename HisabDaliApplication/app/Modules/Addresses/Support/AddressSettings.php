<?php

namespace App\Modules\Addresses\Support;

/** Limits and starting names of saved addresses (M03.10): config('hisabdali.addresses.<key>'). Added by hand (batch 13). */
final class AddressSettings
{
    public const DEFAULTS = [
        'max' => 10,
        'labels' => [
            ['bn' => 'বাসা', 'en' => 'Home'],
            ['bn' => 'দোকান', 'en' => 'Shop'],
            ['bn' => 'অফিস', 'en' => 'Office'],
        ],
        'label_max' => 30,
        'line' => [5, 300],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.addresses.'.$key, data_get(self::DEFAULTS, $key));
    }
}
