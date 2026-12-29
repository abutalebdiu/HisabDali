<?php

/*
 * M60.01 Goods of a feed shop and their lots in the list of reports (module key commerce.feed_shop).
 * Read by App\Modules\Reports\Support\ReportRegistry with every other module's reports.php. Added by hand (batch 36).
 */

$more = ['kind' => 'report', 'scope' => 'business', 'group' => 'trade', 'requires_modules' => ['commerce.feed_shop'], 'business_types' => ['feed', 'vet'], 'permission' => 'core.inventory.item.view', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none'];

return [
    'module' => 'commerce.feed_shop',
    'reports' => [
        ['key' => 'commerce.feed_shop.goods', 'label_bn' => 'ফিড ও ওষুধের তালিকা', 'label_en' => 'List of feed and medicine',
            'description_bn' => 'কোন ফিড বা ওষুধ কত আছে, কোন কোম্পানির, কাছের মেয়াদ আর দাম।', 'description_en' => 'What is in the store of each feed and medicine, whose it is, the nearest expiry and the price.',
            'route_web' => 'panel.feed_goods.index', 'sort' => 81] + $more,
        ['key' => 'commerce.feed_shop.lots', 'label_bn' => 'মেয়াদ ধরে ফিড ও ওষুধের লট', 'label_en' => 'Lots of feed and medicine by expiry',
            'description_bn' => 'কোন লট আগে বের হবে, কোনটার মেয়াদ শেষ।', 'description_en' => 'Which lot goes out first and which is over.',
            'route_web' => 'panel.feed_goods.lots', 'sort' => 82] + $more,
    ],
    'cards' => [],
];
