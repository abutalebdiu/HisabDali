<?php

/*
 * M23.06 Registry declaration of the profit and loss page (RPT-01), so it is
 * listed in the reports hub. Added by hand in batch 6; the page itself is the
 * existing ProfitLoss module page.
 */

return [
    'module' => 'core.ledger',
    'reports' => [
        [
            'key' => 'core.ledger.profit_loss', 'doc_id' => 'RPT-01',
            'label_bn' => 'লাভ-ক্ষতি', 'label_en' => 'Profit and loss',
            'description_bn' => 'কত আয়, কত খরচ, শেষে লাভ না ক্ষতি।',
            'description_en' => 'Income, expenses and the profit or loss.',
            'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'permission' => 'core.ledger.profit.view',
            'route_web' => 'panel.profit_loss.index', 'api' => '/businesses/{b}/reports/profit_loss',
            'offline' => 'local', 'sort' => 5,
        ],
    ],
    'cards' => [],
];
