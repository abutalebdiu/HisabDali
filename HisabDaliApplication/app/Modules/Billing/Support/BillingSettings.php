<?php

namespace App\Modules\Billing\Support;

use Carbon\CarbonImmutable;

/**
 * Settings of M32.09 and M32.10 from config('hisabdali.billing.*'), with the
 * batch-6 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads them only
 * through here. Added by hand.
 *
 * The first group are the STARTING VALUES of what the admin changes at
 * /admin/billing/settings (FeeSettings keeps the saved values in the
 * settings table, row "billing.settings"). The second group are limits and
 * switches that only change in config.
 *
 * Prices and discounts are the product owner's starting numbers
 * (13 December 2026): plans free / ৳199 / ৳399 / ৳799 a month, each
 * business pays its own fee, the owner's 2nd business 10% off and the 3rd
 * and later 20% off, 1 month trial, fee system off in the pilot. All are
 * editable and are listed in the batch report to be confirmed.
 */
final class BillingSettings
{
    public const DEFAULTS = [
        // ---- Starting values; the admin changes them at /admin/billing/settings (M32.09).
        // Fee system switch: off in the R1 pilot (Plan/01 M32 rules).
        'enabled' => false,
        // Trial of a new business, days (BR-M32.10-01). 0 to 365.
        'trial_days' => 30,
        // Grace after the trial or the paid period ends, days (M32.06). 0 to 60.
        'grace_days' => 7,
        // M32.03: one invoice per owner with a line per business, or one per business.
        'invoice_mode' => 'per_owner',
        // Module keys that are always free besides the core ones (M32.09 free_module_keys).
        'free_module_keys' => [],
        // Plans and monthly price in paisa (owner's starting prices; M32.11 pricing rules are R2).
        'plans' => [
            ['key' => 'free', 'name_bn' => 'ফ্রি', 'name_en' => 'Free', 'price_paisa' => 0],
            ['key' => 'basic', 'name_bn' => 'বেসিক', 'name_en' => 'Basic', 'price_paisa' => 19900],
            ['key' => 'standard', 'name_bn' => 'স্ট্যান্ডার্ড', 'name_en' => 'Standard', 'price_paisa' => 39900],
            ['key' => 'pro', 'name_bn' => 'প্রো', 'name_en' => 'Pro', 'price_paisa' => 79900],
        ],
        // M32.13 more than one business of one owner: percent off from the 2nd, from the 3rd and so on.
        'multi_discount_enabled' => true,
        'discount_steps' => [['from' => 2, 'percent' => 10], ['from' => 3, 'percent' => 20]],
        // M32.11 paying several months at once: percent off, or months free.
        'terms' => [
            ['months' => 6, 'percent' => 10, 'free_months' => 0],
            ['months' => 12, 'percent' => 0, 'free_months' => 2],
        ],
        // M32.12 days before the trial ends, and M32.06 days before the extra time ends, on which the owner is told.
        'trial_remind_days' => [7, 3, 1],
        'grace_remind_days' => [1],
        // The same reminders by SMS, paid by HisabDali and never from the business's own SMS balance.
        'remind_sms' => true,

        // ---- Limits (config only).
        'invoice_modes' => ['per_owner', 'per_business'],
        'trial_days_range' => [0, 365],
        'grace_days_range' => [0, 60],
        'discount_range' => [0, 100],
        // Highest monthly plan price, taka.
        'plan_price_max' => 100000,
        'plan_name_max' => 30,
        // Words that switch the fee system on (confirm_text).
        'confirm_words' => ['চালু করুন', 'turn on'],
        // change_reason and the extension reason, characters.
        'reason' => [3, 200],
        // A trial can be extended to at most today + this many days.
        'extend_max_days' => 365,
        // Modules that can never be switched off are always free and are not listed (Plan/01: M01–M04, M10, M13, M22–M26, M31, M32).
        'always_free_keys' => ['core.business', 'core.party', 'core.ledger', 'core.notification', 'core.billing', 'core.security', 'core.report'],
        // Panel banner turns amber this many days before the trial or paid period ends.
        'warn_days' => 7,
        // "Trial ends within" filter on the admin list, days.
        'ending_within' => [7, 15, 30],
        'per_page' => 25,
        // Daily status job (BR-M32.10-02), Asia/Dhaka.
        'job_time' => '00:30',

        // ---- Batch 10 (M32.01 to M32.03, M24.11).
        // Starting values the admin changes at /admin/billing/settings: VAT on the fee (0 until the tax
        // adviser confirms the rate, Plan/02 G6) and who the invoice is from.
        'vat_percent' => 0,
        'issuer_name' => 'হিসাবডালি (HisabDali)',
        'issuer_address' => '',
        'issuer_bin' => '',
        // Limits and switches (config only).
        'bin_pattern' => '/^\d{9}(-?\d{4})?$/',
        'issuer_name_max' => 100,
        'issuer_address_max' => 200,
        // Every module is open during the trial, whatever plan was chosen.
        'trial_all_modules' => true,
        // Seeing and taking out one's own data is never blocked by a plan (Plan/01 M32: data is never held back).
        'always_allowed_actions' => ['view', 'export', 'print', 'view_members'],
        // Invoice number HI-<YY>-<SEQ>.
        'invoice_prefix' => 'HI',
        'invoice_pad' => 5,
        // The first invoice comes this many days before the trial ends; the monthly one on the 1st.
        'trial_invoice_days_before' => 7,
        // A first period with this many days or fewer left in the month takes the next month with it.
        'short_first_days' => 10,
        // A fee is rounded to this many paisa (100 = whole taka).
        'round_fee_to' => 100,
        // Invoice payments: ways the owner may pay, and what the admin may record himself.
        'admin_methods' => ['bkash', 'nagad', 'bank', 'cash'],
        // Daily jobs, Asia/Dhaka.
        'count_time' => '23:45',
        'invoice_time' => '00:50',
        // Overdue owners shown on the overview page.
        'overview_rows' => 10,

        // ---- Batch 11 (M32.06, M32.11 to M32.13).
        // Most rows of discount steps, months at once and reminder days the admin may give.
        'discount_steps_max' => 5,
        'terms_max' => 5,
        'term_months_range' => [2, 36],
        'remind_days_max' => 5,
        'remind_days_range' => [0, 30],
        // A dearer price is announced at least this many days before it counts (Plan/01 M32: owners hear of it first).
        'price_notice_days' => 7,
        // More time from the admin for a business in its extra time or limited: at most today + this many days.
        'more_time_max_days' => 30,
        // The reminder job, Asia/Dhaka (after the invoice job; not in the night, because it sends SMS).
        'remind_time' => '09:10',
        // What still works while a business is limited (M32.06): paying, SMS and AI credit, switching business,
        // notices, one's own data copy, the phone's own sync answers and locking a lost phone.
        'limited_routes' => [
            'panel.subscription.*', 'panel.sms_purchases.*', 'panel.ai_credits.store', 'panel.ai_credits.pay', 'panel.ai_credits.cancel', 'panel.ai_credits.online',
            'panel.switch', 'panel.feedback.*', 'panel.notifications.*', 'panel.api_notifications.*', 'panel.data_exports.*',
            'panel.api_sync_*', 'panel.staff_devices.*', 'panel.seller_store.edit', 'panel.parties.statement_link_stop', // the last: a page outside is closed whenever its owner wants (batch 50)
        ],
        // Pages that only lead to a new entry or a change: they show the "limited" page instead of a form that cannot be saved.
        'limited_form_routes' => ['panel.*.create', 'panel.*.edit'],
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.billing.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Today in Asia/Dhaka, at midnight. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }
}
