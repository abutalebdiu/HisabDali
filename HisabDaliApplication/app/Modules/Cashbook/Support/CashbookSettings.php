<?php

namespace App\Modules\Cashbook\Support;

/**
 * Cashbook settings (M13.02) from config('hisabdali.cashbook.*'), with the
 * batch-4 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads these
 * settings only through here. The code ranges of new accounts stay in
 * hisabdali.ledger.custom_ranges (LedgerSettings).
 */
final class CashbookSettings
{
    public const DEFAULTS = [
        // Kinds of payment accounts, in list order (M13.02 workflow 1).
        'kinds' => ['cash', 'bank', 'mobile_wallet'],
        // Parent template account of each kind (BR-M13.02-01).
        'parents' => ['cash' => '1010', 'bank' => '1020', 'mobile_wallet' => '1030'],
        // The cash account that can never be archived (FR-M13.02-04).
        'main_cash' => '1010',
        // Name of a new account (2–80 characters after trimming) and bank number digits.
        'name' => [2, 80],
        'name_en_max' => 80,
        'bank_number_digits' => [6, 20],
        // Cash count: reason when posting a difference (MSG-M13.02-14), the
        // account the difference goes to (BR-M13.02-06), the note helper
        // (platform setting cash_count.denominations, FR-M13.02-16).
        'reason' => [10, 250],
        'difference_account' => '5920',
        'denominations' => [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1],
        'denomination_count_max' => 9999,
        'voucher_type' => 'cash_count',
        // Range view (PG-W17): at most this many days, starting on this weekday (6 = Saturday).
        'range_max_days' => 92,
        'week_starts_on' => 6,
        // Rows on the cash count list.
        'counts_per_page' => 25,
        // Voucher types whose cashbook lines a non-owner sees only as "মালিকের লেনদেন" (FR-M13.02-06).
        'owner_only_types' => ['owner_money', 'inter_business'],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.cashbook.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<int> note values, largest first */
    public static function denominations(): array
    {
        $notes = array_values(array_unique(array_map('intval', (array) self::get('denominations'))));
        rsort($notes);

        return array_values(array_filter($notes, fn (int $n) => $n > 0));
    }
}
