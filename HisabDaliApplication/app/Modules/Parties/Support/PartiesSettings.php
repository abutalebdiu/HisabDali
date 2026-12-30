<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;

/**
 * Settings of M10 Parties: roles (M10.04), credit limit and dues age
 * (M10.06), SMS statement and dues reminder (M10.05). Each value is
 * config('hisabdali.parties.<key>') when set, else the default here (the
 * lead copies DEFAULTS into config/hisabdali.php, block "parties").
 *
 * The owner's own dues-reminder choices are kept in businesses.settings
 * under "dues_reminder" and "monthly_statement" (SRS Part 7 §7.1) and read
 * with reminder() / statement().
 */
final class PartiesSettings
{
    public const DEFAULTS = [
        // M10.04 role catalogue, in list order (BR-M10.04-01, plus driver and
        // guarantor from module plan v4.3: "customer, supplier, শ্রমিক, driver, জামিনদার").
        'roles' => ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor', 'member', 'donor', 'tenant', 'guardian'],
        // A role offered only while one of these modules is on (FR-M10.04-02).
        'role_modules' => ['worker' => ['M07', 'M79', 'M42', 'M43', 'M45', 'M47', 'M62'], 'member' => ['M48', 'M49', 'M50', 'M51', 'M54'], 'donor' => ['M48', 'M51', 'M73'], 'tenant' => ['M55'], 'guardian' => ['M73', 'M74', 'M75'], 'landlord' => ['M05']],
        // Roles not offered for new use at all. The SRS hides driver and
        // guarantor until R3; the module plan has them in R1, so they are
        // offered here. Put ['driver', 'guarantor'] to hide them again.
        'hidden_roles' => [],
        // Account codes that must be ৳0.00 before a role is closed (BR-M10.04-01).
        // 2010 is shared by supplier and landlord. A driver is paid like a worker.
        'role_accounts' => [
            'customer' => ['1100'],
            'supplier' => ['2010', '2120'],
            'worker' => ['2020', '1110'],
            'landlord' => ['2010'],
            'lender' => ['2100', '2110', '2120'],
            'borrower' => ['1120'],
            'driver' => ['2020', '1110', '1130'],
            'guarantor' => [],
            // Batch 31: 2210 is shared profit an association has not paid out yet.
            // Batch 33: 2230 is the account of a member with a mess; a tenant closes when nothing is owed.
            'member' => ['2200', '3060', '2210', '2230'],
            'tenant' => ['1100', '2140'],
            'guardian' => ['1100'],
        ],

        // M10.06 Credit limit and dues age.
        'credit' => [
            // The account a customer's due is read from (BR-M10.06-01, -03).
            'account' => '1100',
            // credit_days 0 to 365 (§7.2 field list).
            'max_days' => 365,
            // override_reason 3 to 200 characters.
            'reason' => [3, 200],
            // Age buckets of the dues-age list: 0–30, 31–60, 61–90, over 90.
            'age_buckets' => [30, 60, 90],
        ],

        // M10.05 SMS statement and dues reminder.
        'sms' => [
            // A statement SMS after a fully paid sale (no due added). The SRS
            // story is "after a sale on credit", so off.
            'statement_on_paid_sale' => false,
            // Voucher types that send a statement (BR-M10.05-05).
            'statement_types' => ['sale', 'collection', 'sale_return'],
            // Send now: 1 to 500 parties (§7.1 party_ids[]).
            'max_parties' => 500,
            // Days the "not reminded" list looks back.
            'missed_list_days' => 30,
            // Language of the SMS text (BR-M10.05-03: Bangla digits).
            'locale' => 'bn',
        ],
        // Owner's dues-reminder settings: defaults and ranges (§7.1).
        'reminder' => [
            'enabled' => false,
            'mode' => 'aged',
            'day_of_month' => 1,
            'min_age_days' => 30,
            'min_amount' => 100,
            'repeat_days' => 15,
        ],
        'reminder_ranges' => [
            'day_of_month' => [1, 28],
            'min_age_days' => [7, 365],
            'repeat_days' => [7, 90],
        ],
        'monthly_statement' => [
            'enabled' => false,
            'channel' => 'sms',
        ],
        // Batch 51: a person found by the number (PartyFindController): shortest piece of a number, answers at once, asks a minute.
        'find_min_digits' => 3,
        'find_most' => 8,
        'find_per_minute' => 60,
        // Batch 50: the link in a statement SMS (StatementLinks).
        'statement_link' => ['days' => 7, 'shows_days' => 90, 'rows' => 100, 'per_minute' => 300, 'wrong_per_minute' => 20],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.parties.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return array_values((array) self::get('roles'));
    }

    /** @return list<string> account codes checked before closing a role */
    public static function roleAccounts(string $role): array
    {
        return array_values((array) (((array) self::get('role_accounts'))[$role] ?? []));
    }

    /**
     * The business's dues-reminder settings with the defaults filled in.
     *
     * @return array{enabled: bool, mode: string, day_of_month: int, min_age_days: int, min_amount: float, repeat_days: int}
     */
    public static function reminder(Business $business): array
    {
        $own = (array) (($business->settings ?? [])['dues_reminder'] ?? []);
        $all = array_replace((array) self::get('reminder'), $own);

        return [
            'enabled' => (bool) $all['enabled'],
            'mode' => in_array($all['mode'], ['day_of_month', 'aged'], true) ? $all['mode'] : 'aged',
            'day_of_month' => (int) $all['day_of_month'],
            'min_age_days' => (int) $all['min_age_days'],
            'min_amount' => (float) $all['min_amount'],
            'repeat_days' => (int) $all['repeat_days'],
        ];
    }

    /** @return array{enabled: bool, channel: string} */
    public static function statement(Business $business): array
    {
        $own = (array) (($business->settings ?? [])['monthly_statement'] ?? []);
        $all = array_replace((array) self::get('monthly_statement'), $own);

        return [
            'enabled' => (bool) $all['enabled'],
            'channel' => in_array($all['channel'], ['sms', 'link'], true) ? $all['channel'] : 'sms',
        ];
    }
}
