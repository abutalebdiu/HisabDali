<?php

/*
 * M13.18 Registry declarations of the VAT registers and the monthly
 * summary (module core.ledger). Added by hand (batch 9). For the owner's
 * own VAT return; HisabDali never files the return (Plan 01 §M13.18).
 * The permission keys core.ledger.vat.view / core.ledger.vat.export are
 * asked for in /tmp/batch9/wiring/D.md (Permissions::rows()).
 */

return [
    'module' => 'core.ledger',
    'reports' => [
        [
            'key' => 'core.ledger.vat_summary',
            'label_bn' => 'মাসের ভ্যাট হিসাব (মূসক-৯.১ সারাংশ)', 'label_en' => 'Monthly VAT summary (Mushak 9.1 summary)',
            'description_bn' => 'মাসে বিক্রিতে কত ভ্যাট, কেনায় কত রেয়াত, আর কত দিতে হবে — নিজের রিটার্নের জন্য।',
            'description_en' => 'Output VAT on sales, input VAT on purchases and the net payable for the month, for your own return.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.vat.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.vat.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'route_web' => 'panel.vat.summary', 'api' => '/businesses/{b}/reports/vat-summary',
            'offline' => 'local', 'sort' => 70,
        ],
        [
            'key' => 'core.ledger.vat_sales_register',
            'label_bn' => 'বিক্রয় হিসাব পুস্তক (মূসক-৬.২ ধাঁচে)', 'label_en' => 'Sales register (Mushak 6.2 style)',
            'description_bn' => 'মাসের প্রতিটি ভ্যাটসহ বিক্রি ও ফেরত: ক্রেতা, বিআইএন, মূল্য ও ভ্যাট।',
            'description_en' => 'Each sale and return with VAT in the month: buyer, BIN, value and VAT.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.vat.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.vat.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['core.sales'], 'while_written' => true,
            'route_web' => 'panel.vat.sales_register', 'api' => '/businesses/{b}/reports/vat-sales-register',
            'offline' => 'local', 'sort' => 71,
        ],
        [
            'key' => 'core.ledger.vat_purchase_register',
            'label_bn' => 'ক্রয় হিসাব পুস্তক (মূসক-৬.১ ধাঁচে)', 'label_en' => 'Purchase register (Mushak 6.1 style)',
            'description_bn' => 'মাসের প্রতিটি ভ্যাটসহ কেনা ও ফেরত: সরবরাহকারী, বিআইএন, মূল্য ও রেয়াত।',
            'description_en' => 'Each purchase and return with VAT in the month: supplier, BIN, value and input VAT.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.vat.view', 'money_permission' => null,
            'export_permission' => 'core.ledger.vat.export', 'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['core.purchase'], 'while_written' => true,
            'route_web' => 'panel.vat.purchase_register', 'api' => '/businesses/{b}/reports/vat-purchase-register',
            'offline' => 'local', 'sort' => 72,
        ],
    ],
    'cards' => [],
];
