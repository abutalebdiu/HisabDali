<?php

/*
 * M23.06 Registry declarations of the Reports module (core.report). Added by hand.
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php.
 *
 * The hub, the dashboard and the admin list hold no list of their own (FR-M23.06-01).
 * This module declares the core dashboard cards of M23.03. The SRS lets core.ledger
 * declare its cards (core.ledger.period_totals …); in R1 web they live here under
 * core.report.* keys, each reading the figure of the feature that owns it
 * (ProfitService, MoneyAccounts, DuesBook, Items, vouchers). Its reports (sales,
 * expense, stock, by area) are declared by the modules that build them.
 */

use App\Modules\Reports\Support\Cards\CashBankCard;
use App\Modules\Reports\Support\Cards\DuesCard;
use App\Modules\Reports\Support\Cards\LowStockCard;
use App\Modules\Reports\Support\Cards\PeriodTotalsCard;
use App\Modules\Reports\Support\Cards\RecentVouchersCard;
use App\Modules\Reports\Support\Cards\SalesExpenseCard;

return [
    'module' => 'core.report',
    'reports' => [],
    'cards' => [
        [
            'key' => 'core.report.period_totals', 'label_bn' => 'আয়, খরচ, লাভ', 'label_en' => 'Income, expense, profit',
            'permission' => 'core.ledger.profit.view', 'money_permission' => null,
            'widget' => 'totals', 'period_aware' => true, 'empty' => 'show', 'offline' => 'local',
            'route_web' => 'panel.profit_loss.index', 'sort' => 10, 'provider' => PeriodTotalsCard::class,
        ],
        [
            'key' => 'core.report.sales_expense', 'label_bn' => 'বিক্রি ও খরচ', 'label_en' => 'Sales and expenses',
            'permission' => null, 'money_permission' => 'core.report.money.view',
            'widget' => 'totals', 'period_aware' => true, 'empty' => 'hide', 'offline' => 'local',
            'route_web' => 'panel.vouchers.index', 'sort' => 15, 'provider' => SalesExpenseCard::class,
        ],
        [
            'key' => 'core.report.cash_bank', 'label_bn' => 'নগদ ও ব্যাংক', 'label_en' => 'Cash and bank',
            'permission' => 'core.ledger.ledger.view', 'money_permission' => null,
            'widget' => 'amount_rows', 'period_aware' => false, 'empty' => 'show', 'offline' => 'local',
            'route_web' => 'panel.cashbook.index', 'sort' => 20, 'provider' => CashBankCard::class,
        ],
        [
            'key' => 'core.report.dues', 'label_bn' => 'পাবো ও দেবো', 'label_en' => 'To receive and to pay',
            'permission' => 'core.ledger.dues.view', 'money_permission' => null,
            'widget' => 'amount_rows', 'period_aware' => false, 'empty' => 'show', 'offline' => 'local',
            'route_web' => 'panel.dues.index', 'sort' => 30, 'provider' => DuesCard::class,
        ],
        [
            'key' => 'core.report.low_stock', 'label_bn' => 'মজুদ কম', 'label_en' => 'Low stock',
            'permission' => 'core.inventory.stock.view', 'money_permission' => null,
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'local',
            'route_web' => 'panel.stock.index', 'requires_modules' => ['core.inventory'], 'sort' => 60, 'provider' => LowStockCard::class,
        ],
        [
            'key' => 'core.report.recent_vouchers', 'label_bn' => 'সাম্প্রতিক লেনদেন', 'label_en' => 'Recent entries',
            'permission' => null, 'money_permission' => 'core.report.money.view',
            'widget' => 'list', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'show', 'offline' => 'last_copy',
            'route_web' => 'panel.vouchers.index', 'sort' => 70, 'provider' => RecentVouchersCard::class,
        ],
    ],
];
