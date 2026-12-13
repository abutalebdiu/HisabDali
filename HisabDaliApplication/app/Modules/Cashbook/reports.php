<?php

/*
 * M23.06 Registry declaration of the cash book (RPT-03), so it is listed in
 * the reports hub. Added by hand in batch 6; the page itself is the existing
 * Cashbook module page.
 */

return [
    'module' => 'core.ledger',
    'reports' => [
        [
            'key' => 'core.ledger.cashbook', 'doc_id' => 'RPT-03',
            'label_bn' => 'ক্যাশ বই', 'label_en' => 'Cash book',
            'description_bn' => 'নগদ, ব্যাংক ও মোবাইল হিসাবে কবে কত টাকা ঢুকল আর বের হলো।',
            'description_en' => 'Money in and out of cash, bank and mobile accounts by day.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.ledger.view',
            'route_web' => 'panel.cashbook.index', 'api' => '/businesses/{b}/reports/cashbook',
            'offline' => 'local', 'sort' => 20,
        ],
    ],
    'cards' => [],
];
