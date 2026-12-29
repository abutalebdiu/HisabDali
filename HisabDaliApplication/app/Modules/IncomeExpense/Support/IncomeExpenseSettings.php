<?php

namespace App\Modules\IncomeExpense\Support;

/**
 * Income and expense settings (M13.03) from
 * config('hisabdali.income_expense.*'), with the batch-4 defaults below
 * used until that block is added to config/hisabdali.php (see the batch
 * report, CONFIG). Code reads these settings only through here.
 */
final class IncomeExpenseSettings
{
    public const DEFAULTS = [
        // Category lines per voucher (voucher.expense_max_lines, MSG-M13.03-15) and payment lines (BR-M13.03-01).
        'max_lines' => 20,
        'max_payments' => 3,
        // Largest voucher total in paisa (BR-NUM-03: ৳999,999,999,999.99).
        'max_total_paisa' => 99999999999999,
        // Categories never offered (BR-M13.03-01, FR-M13.03-02): their own features.
        'not_offered' => [
            'expense' => ['5175', '5230', '5240', '5910', '5920', '5010', '5900', '5901'],
            'income' => ['4900'],
        ],
        // Where the unpaid part goes (FR-M13.03-04), and the role the party gets.
        'due_account' => ['expense' => '2010', 'income' => '1100'],
        'due_role' => ['expense' => 'supplier', 'income' => 'customer'],
        // The payment account the form starts with (1010 নগদ টাকা).
        'default_payment' => '1010',
        // Hints for categories that have a purpose-built form (BR-M13.03-02); never a block.
        'hints' => [
            'stock_hint' => ['5100', '5110', '5120', '5180'],
            'wage_hint' => ['5140'],
            'sale_hint' => ['4010'],
        ],
        // Reason of a reversal (FR-M13.03-13, MSG-M13.11-04).
        'reason' => [10, 250],
        // Receipt number (meta.receipt_no) and the note.
        'receipt_max' => 40,
        'notes_max' => 500,
        'description_max' => 200,
        // Activities offered for the optional link: done in the last N days.
        'activity_days' => 120,
        'activity_options_max' => 100,
        // List page size (FR-M13.03-15 pages by 50 in the API; the web list uses this).
        'per_page' => 25,
        // Asset types that may sit on a line together with a crop cycle (FR-M13.03-06).
        'machine_types' => ['machine', 'vehicle', 'equipment'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.income_expense.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function codes(string $key): array
    {
        return array_values(array_map('strval', (array) self::get($key)));
    }
}
