<?php

namespace App\Modules\Vat\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Settings of M13.18 VAT (মূসক). Each value is read as
 * config('hisabdali.vat.<key>') first and falls back to DEFAULTS, so the
 * lead can copy DEFAULTS into config/hisabdali.php ("vat" block, wiring
 * file D). The business owner's own choices live in businesses.settings:
 * the BIN in settings.bin (the key PrintTemplates already reads for the
 * letterhead) and everything else in settings.vat (see own()).
 *
 * Every rate, kind, account and form number below is a DEFAULT TO CONFIRM
 * by a VAT consultant against the VAT and Supplementary Duty Act 2012, its
 * rules and the current SROs (Plan G9) before VAT is offered to businesses.
 * Added by hand.
 */
final class VatSettings
{
    public const KINDS = ['standard', 'reduced', 'exempt', 'zero'];

    public const REGISTRATIONS = ['registered', 'turnover', 'none'];

    public const DEFAULTS = [
        // A new business starts with VAT off; only a VAT-registered business may switch it on (Plan 01 §M13.18 note).
        'enabled_by_default' => false,
        'registration_default' => 'none',
        // Only these registration types may switch VAT on [to confirm: turnover-tax businesses do not charge VAT].
        'can_enable' => ['registered'],
        // Prices typed on sales and purchases are VAT-exclusive unless the owner says otherwise.
        'prices_include_vat' => false,
        // Input VAT is kept apart on purchases (রেয়াত) while VAT is on; the owner may switch it off.
        'purchase_vat' => true,
        // Starting rates a business gets when it first switches VAT on [to confirm, FY 2026-27].
        // The first standard row becomes the business default rate.
        'default_rates' => [
            ['name_bn' => 'সাধারণ হার ১৫%', 'name_en' => 'Standard 15%', 'kind' => 'standard', 'percent' => '15.00'],
            ['name_bn' => 'কম হার ১০%', 'name_en' => 'Reduced 10%', 'kind' => 'reduced', 'percent' => '10.00'],
            ['name_bn' => 'কম হার ৭.৫%', 'name_en' => 'Reduced 7.5%', 'kind' => 'reduced', 'percent' => '7.50'],
            ['name_bn' => 'কম হার ৫%', 'name_en' => 'Reduced 5%', 'kind' => 'reduced', 'percent' => '5.00'],
            ['name_bn' => 'অব্যাহতি', 'name_en' => 'Exempt', 'kind' => 'exempt', 'percent' => '0.00'],
            ['name_bn' => 'শূন্য হার (রপ্তানি)', 'name_en' => 'Zero-rated (export)', 'kind' => 'zero', 'percent' => '0.00'],
        ],
        // Exempt and zero-rated rates always carry 0%.
        'zero_percent_kinds' => ['exempt', 'zero'],
        // Ledger accounts by code, made on first use (VatAccounts) because the chart
        // templates do not have them [to confirm with the accountant, OI-04].
        'accounts' => [
            'output' => '2050',
            'input' => '1150',
        ],
        'account_rows' => [
            'output' => ['code' => '2050', 'name_bn' => 'আউটপুট ভ্যাট (দেয়)', 'name_en' => 'Output VAT payable', 'type' => 'liability', 'subtype' => 'payable'],
            'input' => ['code' => '1150', 'name_bn' => 'ইনপুট ভ্যাট (রেয়াত)', 'name_en' => 'Input VAT credit', 'type' => 'asset', 'subtype' => 'advance'],
        ],
        // BIN: 9 to 13 digits, dashes allowed when typed (stored as digits) [to confirm: NBR's 13-digit BIN].
        'bin_digits' => [9, 13],
        // Mushak form numbers shown on pages and prints [to confirm against the current rules].
        'forms' => [
            'tax_invoice' => '6.3',
            'purchase_register' => '6.1',
            'sales_register' => '6.2',
            'return' => '9.1',
        ],
        'tax_invoice' => [
            // Paper when the business has no print template for tax_invoice.
            'paper' => 'a4',
            // Mushak 6.3 has supplementary duty columns; HisabDali has no SD yet, so they print as "—".
            'show_supplementary_duty' => true,
        ],
        // Name and title of the person who signs tax invoices (Mushak 6.3), length limits.
        'signer_max' => 80,
        // Items per page on the item rate page.
        'items_per_page' => 50,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.vat.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** Ledger account code of 'output' or 'input' VAT. */
    public static function account(string $side): string
    {
        return (string) self::get('accounts.'.$side);
    }

    /** "মূসক-৬.৩" style label of a form, in the page language. */
    public static function formLabel(string $form, ?string $locale = null): string
    {
        $code = (string) self::get('forms.'.$form);

        return __('vat.form_label', ['code' => ($locale ?? app()->getLocale()) === 'bn' ? strtr($code, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $code], $locale);
    }

    /**
     * The business's own VAT settings (businesses.settings.vat), with the
     * defaults filled in: enabled, registration, prices_include_vat,
     * purchase_vat, default_rate_id, signer_name, signer_title.
     *
     * @return array{enabled: bool, registration: string, prices_include_vat: bool, purchase_vat: bool, default_rate_id: ?string, signer_name: ?string, signer_title: ?string}
     */
    public static function own(Business $business): array
    {
        $own = (array) (((array) ($business->settings ?? []))['vat'] ?? []);

        return [
            'enabled' => (bool) ($own['enabled'] ?? self::get('enabled_by_default')),
            'registration' => in_array($own['registration'] ?? null, self::REGISTRATIONS, true) ? (string) $own['registration'] : (string) self::get('registration_default'),
            'prices_include_vat' => (bool) ($own['prices_include_vat'] ?? self::get('prices_include_vat')),
            'purchase_vat' => (bool) ($own['purchase_vat'] ?? self::get('purchase_vat')),
            'default_rate_id' => filled($own['default_rate_id'] ?? null) ? (string) $own['default_rate_id'] : null,
            'signer_name' => filled($own['signer_name'] ?? null) ? (string) $own['signer_name'] : null,
            'signer_title' => filled($own['signer_title'] ?? null) ? (string) $own['signer_title'] : null,
        ];
    }

    /** The business's BIN (businesses.settings.bin), digits only, or null. */
    public static function bin(Business $business): ?string
    {
        $bin = ((array) ($business->settings ?? []))['bin'] ?? null;

        return filled($bin) ? (string) $bin : null;
    }

    /**
     * Write settings.vat (keys that are not given stay) and the BIN, make the
     * VAT accounts while VAT is on, let $rates see to the rates, and note what
     * changed. The page of M13.18 and the settings of a restaurant (M82.05,
     * batch 46) both write through here.
     *
     * @param  array<string, mixed>  $vat  keys of own()
     */
    public static function store(Business $business, array $vat, ?string $bin, ?Closure $rates = null): void
    {
        DB::transaction(function () use ($business, $vat, $bin, $rates) {
            $before = (array) ($business->settings ?? []);
            $old = self::own($business);
            $vat = array_replace($old, array_intersect_key($vat, $old));
            $business->forceFill(['settings' => [...$before, 'bin' => $bin, 'vat' => $vat]])->save();

            if ($vat['enabled']) {
                VatAccounts::ensure($business);
                $rates === null || $rates();
            }

            $changes = [];
            foreach ($vat as $key => $value) {
                if (($old[$key] ?? null) !== $value) {
                    $changes['vat.'.$key] = ['old' => $old[$key] ?? null, 'new' => $value];
                }
            }
            if (($before['bin'] ?? null) !== $bin) {
                $changes['bin'] = ['old' => $before['bin'] ?? null, 'new' => $bin];
            }

            Audit::record('core.ledger.vat.settings_updated', $business, summary: __('vat.audit.settings', [], 'bn'), changes: $changes, business: $business);
        });
    }

    /** May a business of this registration type switch VAT on? */
    public static function canEnable(string $registration): bool
    {
        return in_array($registration, (array) self::get('can_enable'), true);
    }
}
