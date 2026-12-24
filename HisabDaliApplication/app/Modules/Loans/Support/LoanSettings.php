<?php

namespace App\Modules\Loans\Support;

/**
 * Settings of M13.05 Loans and দাদন, from config('hisabdali.loans.*'),
 * with the batch-4 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads these
 * settings only through here. Values marked [PROPOSED] in the SRS keep
 * their SRS default.
 */
final class LoanSettings
{
    public const DEFAULTS = [
        // BR-M13.05-01: kind => loan account, number prefix, which way the money went, party role, crop terms.
        // dadan_given is this build's fourth kind (a trader's দাদন to a farmer against the crop); the SRS
        // folds it into "lending" (ঋণ বা দাদন দিলাম). Both post on 1120.
        'kinds' => [
            'borrowing' => ['account' => '2100', 'prefix' => 'LN', 'direction' => 'taken', 'role' => 'lender', 'crop' => false],
            'dadan_taken' => ['account' => '2110', 'prefix' => 'DN', 'direction' => 'taken', 'role' => 'lender', 'crop' => true],
            'lending' => ['account' => '1120', 'prefix' => 'LD', 'direction' => 'given', 'role' => 'borrower', 'crop' => false],
            'dadan_given' => ['account' => '1120', 'prefix' => 'DG', 'direction' => 'given', 'role' => 'borrower', 'crop' => true],
        ],
        // Tabs of the list (PG-A51): tab => kinds.
        'tabs' => [
            'taken' => ['borrowing'],
            'dadan' => ['dadan_taken', 'dadan_given'],
            'given' => ['lending'],
        ],
        // Accounts the loan vouchers post to (Part 1 §5.6 codes).
        'interest_expense_account' => '5210',   // fee kept by the lender, interest paid (BR-M13.05-02)
        'interest_income_account' => '4090',    // interest or extra received on a loan given (FR-M13.05-07)
        'collect_cost_account' => '5220',       // cost paid to receive the money (cash-out fee)
        'opening_equity_account' => '3030',
        'payment_account_default' => '1010',
        // Opening loans post an opening_balance voucher (FR-M13.05-04); switch off to hide "আগে থেকে চলছে".
        'opening_enabled' => true,
        // Instalment plan (FR-M13.05-11, loan.max_instalments, loan.default_remind_before_days).
        'plan_freqs' => ['once', 'weekly', 'monthly'],
        'max_instalments' => 520,
        'default_remind_before_days' => 3,
        'remind_before_max' => 30,
        'schedule_type' => 'loan_due',
        // An instalment counts as missed (তারিখ পার) this many days after its date (FR-M41.03-04 uses 3).
        'missed_after_days' => 3,
        // The due list shows instalments up to this many days ahead.
        'due_soon_days' => 7,
        // Name template "{party} – {kind} {date}".
        'name_template' => '{party} – {kind} {date}',
        'name' => [2, 120],
        'terms_max' => 200,
        'notes_max' => 500,
        'reason' => [10, 250],
        'per_page' => 25,
        // Rows in one statement export (CSV).
        'export_max_rows' => 5000,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.loans.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** Account code of the interest or charge received on a loan given: 4090, or the loan's own (M49.03, batch 30). */
    public static function incomeAccount(\App\Modules\Loans\Models\Loan $loan): string
    {
        return (string) ($loan->charge_account ?? self::get('interest_income_account'));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_keys((array) self::get('kinds'));
    }

    /** One kind's row (account, prefix, direction, role, crop). */
    public static function kind(string $kind): array
    {
        $row = (array) self::get('kinds.'.$kind);

        if ($row === []) {
            throw new \InvalidArgumentException("Unknown loan kind: {$kind}");
        }

        return $row;
    }

    public static function accountCode(string $kind): string
    {
        return (string) self::kind($kind)['account'];
    }

    /** "taken" (the business owes) or "given" (the business is owed). */
    public static function direction(string $kind): string
    {
        return (string) self::kind($kind)['direction'];
    }

    public static function isTaken(string $kind): bool
    {
        return self::direction($kind) === 'taken';
    }

    public static function hasCrop(string $kind): bool
    {
        return (bool) (self::kind($kind)['crop'] ?? false);
    }

    /** @return list<string> */
    public static function tabKinds(string $tab): array
    {
        return array_values((array) self::get('tabs.'.$tab, []));
    }

    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }
}
