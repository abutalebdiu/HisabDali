<?php

namespace App\Modules\Reports\Support;

/**
 * M23 settings from config('hisabdali.report.*') and config('hisabdali.dashboard.*'),
 * with the batch-6 defaults below used until those two blocks are added to
 * config/hisabdali.php (see the batch report, CONFIG). Code of the Reports
 * module reads its settings only through here. Added by hand.
 *
 *     ReportSettings::get('report.export_max_rows');   // 5000
 *     ReportSettings::get('dashboard.low_stock_max');  // 5
 */
final class ReportSettings
{
    public const DEFAULTS = [
        'report' => [
            // BR-M23.06-03 groups and their order [PROPOSED]. Labels belong to the group key, not to a module.
            'groups' => [
                'money' => ['order' => 10, 'bn' => 'টাকা-পয়সা', 'en' => 'Money'],
                'trade' => ['order' => 20, 'bn' => 'কেনা-বেচা ও মজুদ', 'en' => 'Sales and stock'],
                'parties' => ['order' => 30, 'bn' => 'বাকি ও পক্ষ', 'en' => 'Dues and parties'],
                'farm' => ['order' => 40, 'bn' => 'খামার', 'en' => 'Farm'],
                'area' => ['order' => 50, 'bn' => 'এলাকা', 'en' => 'Area'],
                'summary' => ['order' => 60, 'bn' => 'সব ব্যবসা', 'en' => 'All businesses'],
                'platform' => ['order' => 70, 'bn' => 'প্ল্যাটফর্ম', 'en' => 'Platform'],
            ],
            // Groups allowed per scope (BR-M23.06-02, last rule).
            'scope_groups' => [
                'business' => ['money', 'trade', 'parties', 'farm', 'area'],
                'user' => ['summary'],
                'platform' => ['platform'],
            ],
            // Period chips of every report (M13.06 presets, BR-M23.06-04 rule 1) and the default.
            'presets' => ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_year', 'this_fy', 'custom'],
            'default_preset' => 'this_month',
            // Longest custom span in years (report.profit_max_years).
            'max_years' => 5,
            // File types this web build can make; png and text only for documents (made by their own feature).
            'formats' => ['pdf', 'xlsx', 'csv'],
            'document_formats' => ['pdf', 'png', 'text'],
            // FR-M23.06-09 limits.
            'export_max_rows' => 5000,
            'export_per_user_hour' => 30,
            // Entry field limits (BR-M23.06-02, §2 of M23.06).
            'label_length' => [2, 60],
            'card_label_length' => [2, 40],
            'description_max' => 120,
            'sort_range' => [0, 9999],
            'search_max' => 40,
            // Module keys → plan module codes held in business_modules (ModuleSwitch).
            // Keys not listed here are looked up in Permissions; core keys with no code stay on.
            'module_codes' => [
                'core.account' => 'M01', 'core.business' => 'M02', 'core.location' => 'M03', 'core.master' => 'M04',
                'core.inventory' => 'M09', 'core.party' => 'M10', 'core.purchase' => 'M11', 'core.sales' => 'M12',
                'core.ledger' => 'M13', 'core.notification' => 'M22', 'core.report' => 'M23', 'core.admin' => 'M24',
                'core.sync' => 'M25', 'core.security' => 'M26', 'core.registry' => 'M31', 'core.billing' => 'M32',
                'core.asset' => 'M33', 'core.document' => 'M34', 'core.operation' => 'M41',
                'agri.farm' => 'M05', 'agri.crop_cycle' => 'M06', 'agri.labor' => 'M07', 'agri.harvest' => 'M08',
                'agri.fish' => 'M30', 'ai.assistant' => 'M36',
                'agri.advice' => 'M27', 'agri.weather' => 'M28', 'agri.market' => 'M29', 'agri.livestock' => 'M30', 'commerce.feed_shop' => 'M60', 'agri.rice_mill' => 'M61', 'commerce.tailoring' => 'M62', 'commerce.phone_shop' => 'M63', 'commerce.hardware' => 'M64', 'commerce.mfs_agent' => 'M65', 'commerce.book_shop' => 'M66', 'commerce.bakery' => 'M67', 'service.events' => 'M68', 'service.hotel' => 'M69', 'commerce.factory' => 'M70', 'commerce.furniture' => 'M71', 'commerce.brick' => 'M72', 'education.school' => 'M73', 'education.coaching' => 'M74', 'education.tutor' => 'M75', 'health.chamber' => 'M76', 'health.diagnostic' => 'M77', 'health.vet' => 'M78', 'service.restaurant' => 'M82', 'commerce.pharmacy' => 'M83', 'service.garage' => 'M84', 'agri.fishery' => 'M85', 'transport.fleet' => 'M40',
            ],
        ],
        'dashboard' => [
            // Rows of the list cards (BR-M23.06-07): a card's max_rows is replaced by these.
            'tasks_max' => 5,
            'cycles_max' => 3,
            'low_stock_max' => 5,
            'recent_max' => 5,
            // card key => setting above that gives its row count.
            'max_rows_setting' => [
                'core.report.low_stock' => 'low_stock_max',
                'core.report.recent_vouchers' => 'recent_max',
            ],
            // Period of the period-aware cards when none is chosen.
            'default_preset' => 'this_month',
            'presets' => ['today', 'yesterday', 'this_week', 'this_month', 'last_month', 'this_year', 'this_fy', 'custom'],
            // Voucher types counted as sales and as expenses on the sales/expense card.
            'sales_types' => ['sale'],
            'expense_types' => ['expense'],
            // Voucher types left out of "recent entries" (system entries the owner did not type).
            'recent_skip_types' => ['opening_balance'],
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array<string, array{order: int, bn: string, en: string}> */
    public static function groups(): array
    {
        $groups = (array) self::get('report.groups');
        uasort($groups, fn ($a, $b) => ($a['order'] ?? 999) <=> ($b['order'] ?? 999));

        return $groups;
    }

    /** Group label in the page language; the key itself for an unknown group. */
    public static function groupLabel(string $group, ?string $locale = null): string
    {
        $g = self::groups()[$group] ?? null;

        return $g ? (string) $g[($locale ?? app()->getLocale()) === 'en' ? 'en' : 'bn'] : $group;
    }
}
