<?php

namespace App\Modules\HomeMoney\Support;

/** M52 The limits of the pages of a person's own book: config hisabdali.home_money over these. Added by hand (batch 32). */
final class HomeMoneySettings
{
    private const DEFAULTS = [
        // Headings shown as tiles, and how many days back "most used" looks.
        'tiles' => 8,
        'tile_days' => 90,
        // The tiles of somebody who has written nothing yet (codes of the chart "home").
        'start_tiles' => [
            'expense' => ['5130', '5120', '5110', '5170', '5190', '5150', '5100', '5200'],
            'income' => ['4030', '4040', '4050', '4070', '4080', '4060', '4090', '4010'],
        ],
        // More headings of a shopping list, besides the first.
        'more_lines' => 9,
        'words_max' => 300,
        'heading_max' => 60,
        // What the first page shows: entries, and bills and reminders of so many days ahead.
        'recent' => 15,
        'soon_days' => 14,
        'soon_max' => 6,
        'per_page' => 50,
        'export_max' => 5000,
        // A picture of a receipt.
        'photo_kb' => 8192,
        'photo_side' => 1600,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Headings offered first when what is really there differs from the book (bank and wallets).
        'less_heading' => '5220',
        'more_heading' => '4090',
        // Names offered for a new wallet.
        'wallet_names' => ['Rocket', 'Upay', 'Tap', 'CellFin'],
        // Headings of the form for a first budget.
        'budget_rows' => 8,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.home_money.'.$key, data_get(self::DEFAULTS, $key));
    }
}
