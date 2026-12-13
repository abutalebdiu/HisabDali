<?php

namespace App\Modules\Purchases\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;

/**
 * Purchase settings (M11) from config('hisabdali.purchases.*'), with the
 * batch-4 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads purchase
 * settings only through here.
 */
final class PurchaseSettings
{
    public const DEFAULTS = [
        // Lines of all kinds on one purchase (FR-M11.01-16, purchase.max_lines).
        'max_lines' => 100,
        // Rows the purchase form starts with, and how many "+ আরও সারি" adds.
        'form_rows' => 3,
        'form_rows_step' => 3,
        // Charge rows ("আরও খরচ") and payment rows ("আরেকভাবে দিলাম") on the form.
        'charge_rows' => 2,
        'payment_rows' => 2,
        // "মালের দামে যোগ করুন" is ticked on a new charge (OI-107).
        'charge_add_to_cost_default' => true,
        // Suggested text of a charge, and its length (2–80 characters).
        'charge_description_default' => 'ভ্যান ভাড়া',
        'charge_description' => [2, 80],
        // Expense account of a charge not added to cost, per chart template (farm 5200 পরিবহন, shop 5120 মাল আনা ও পরিবহন).
        'charge_expense_account' => ['farm' => '5200', 'shop' => '5120', 'service' => '5120', 'general' => '5120'],
        // Expense account of a non-stock item line (BR-M13.07-04 stand-in: no category → account map yet, so all go to 5290).
        'non_stock_expense_account' => '5290',
        // Ledger accounts the purchase rules use (BR-M11.01-01, BR-M11.02-01, BR-M11.03-02).
        'accounts' => [
            'payable' => '2010',
            'receivable' => '1100',
            'cash' => '1010',
            'count_difference' => '5910',
        ],
        // Account subtype a fixed-asset line may use (FR-M11.01-07).
        'fixed_asset_subtype' => 'fixed_asset',
        // Supplier memo number length (seed field supplier_memo_no) and how far back the same memo is warned (FR-M11.01-12).
        'memo_no_max' => 40,
        'memo_repeat_days' => 365,
        // Notes on a purchase or payment.
        'notes_max' => 500,
        // Reason to reverse or correct (BR-POST-03) and reason of a return (M11.03 field reason).
        'reverse_reason' => [10, 250],
        'return_reason' => [5, 200],
        // Batch number of a lot (M11.04) and the expiry warning window (purchase.expiry_warn_days).
        'batch_max' => 30,
        'expiry_warn_days' => 30,
        // Purchases of the supplier shown on the payment form (M11.02 workflow 1).
        'recent_purchases' => 5,
        // What "কত দিলেন" starts with: full, none, part (M11.01 pay_mode).
        'default_pay_mode' => 'full',
        // Rows on the CSV export (FR-M11.01-18); more is cut with a note.
        'export_max_rows' => 5000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.purchases.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** One of the named accounts (payable, receivable, cash, count_difference). */
    public static function account(string $key): string
    {
        return (string) self::get('accounts.'.$key);
    }

    /** Expense account code of a charge not added to cost, for this business's chart. */
    public static function chargeExpenseAccount(Business $business): string
    {
        $map = (array) self::get('charge_expense_account');
        $template = ChartTemplates::templateFor($business->type);

        return (string) ($map[$template] ?? $map['general'] ?? '5290');
    }
}
