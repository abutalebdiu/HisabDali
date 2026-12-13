<?php

namespace App\Modules\Ledger\Support;

/**
 * Ledger settings from config('hisabdali.ledger.*'), with the batch-2
 * defaults below used until that block is added to config/hisabdali.php
 * (see the batch report, CONFIG). Code reads settings only through here.
 */
final class LedgerSettings
{
    public const DEFAULTS = [
        'default_template' => 'general',
        'type_templates' => [],
        // Own-account code ranges (SRS R1 Part 1 §5.6, BR-M13.01-05)
        'custom_ranges' => [
            'cash' => [1011, 1019],
            'bank' => [1021, 1029],
            'mobile_wallet' => [1032, 1039],
            'income' => [4100, 4899],
            'expense' => [5300, 5899],
        ],
        // Codes the platform may give new default headings (admin)
        'head_bands' => [
            'income' => [4000, 4099],
            'expense' => [5000, 5299],
        ],
        'max_lines' => 500,
        'max_amount_paisa' => 99999999999999,
        'manual_journal' => true,
        'manual_lines_max' => 20,
        'reason' => [10, 250],
        'name' => [2, 80],
        'statement_per_page' => 100,
        'journal_per_page' => 25,
        'fiscal_year_start_month' => 7,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.ledger.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }
}
