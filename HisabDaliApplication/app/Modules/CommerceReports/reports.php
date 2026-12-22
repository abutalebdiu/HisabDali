<?php

// M23.05 Reports of online selling. Read by App\Modules\Reports\Support\ReportRegistry (M23.06). Added by hand (batch 16).
// The seller's four are of module M15 and show only while online selling is on; the last one is the admin's, over all sellers.

$mine = [
    'kind' => 'report', 'scope' => 'business', 'money_permission' => null, 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'],
    'requires_modules' => [], 'business_types' => [], 'api' => null, 'offline' => 'none',
];

return [
    'module' => 'commerce.seller',
    'reports' => [
        [
            'key' => 'commerce.seller.orders',
            'label_bn' => 'অনলাইন অর্ডারের রিপোর্ট',
            'label_en' => 'Online orders report',
            'description_bn' => 'দিন, অবস্থা, জেলা বা পণ্য ধরে কত অর্ডার এল, কত বিক্রি হলো, কত বাতিল আর কত দেরি',
            'description_en' => 'Orders by day, state, district or product: how many sold, called off and late',
            'group' => 'trade',
            'permission' => 'commerce.seller.order.view',
            'route_web' => 'panel.reports.online_orders',
            'sort' => 310,
        ] + $mine,
        [
            'key' => 'commerce.seller.commission',
            'label_bn' => 'Commission রিপোর্ট',
            'label_en' => 'Commission report',
            'description_bn' => 'মাস বা অর্ডার ধরে হিসাবডালির commission, তার ভ্যাট আর উৎসে কর, বিলের সাথে মিলিয়ে',
            'description_en' => 'Commission of HisabDali, its VAT and tax by month or order, checked with the invoices',
            'group' => 'trade',
            'permission' => 'commerce.seller.dues.view',
            'route_web' => 'panel.reports.online_commission',
            'sort' => 320,
        ] + $mine,
        [
            'key' => 'commerce.seller.settlement',
            'label_bn' => 'অনলাইনে পাওয়া টাকার রিপোর্ট',
            'label_en' => 'Online money report',
            'description_bn' => 'ক্রেতা অনলাইনে কত দিলেন, কত ফেরত গেল, কত কাটা হলো, কত পেলেন আর কত জমা আছে',
            'description_en' => 'What buyers paid online, what went back, was kept, was sent to you and is still held',
            'group' => 'money',
            'permission' => 'commerce.seller.dues.view',
            'route_web' => 'panel.reports.online_settlement',
            'sort' => 330,
        ] + $mine,
        [
            'key' => 'commerce.seller.door_money',
            'label_bn' => 'পণ্য দিয়ে পাওয়া টাকার রিপোর্ট',
            'label_en' => 'Money at the door report',
            'description_bn' => 'কোন কুরিয়ার বা লোক কত টাকা তুলেছেন, কত দিয়েছেন আর কার কাছে কত আছে',
            'description_en' => 'Which carrier took how much at the door, gave how much and still has how much',
            'group' => 'money',
            'permission' => 'commerce.seller.order.view',
            'route_web' => 'panel.reports.online_door_money',
            'sort' => 340,
        ] + $mine,
        [
            'key' => 'commerce.seller.platform',
            'label_bn' => 'অনলাইন বিক্রির রিপোর্ট',
            'label_en' => 'Online selling report',
            'description_bn' => 'সব বিক্রেতার অর্ডার, কত দ্রুত উত্তর দেন ও পাঠান, আর হিসাবডালির commission',
            'description_en' => 'Orders of all sellers, how fast they answer and send, and the commission of HisabDali',
            'scope' => 'platform',
            'group' => 'platform',
            'permission' => 'admin.commission.view',
            'export_permission' => 'admin.commission.view',
            'formats' => ['csv'],
            'route_web' => 'admin.commerce_report.index',
            'sort' => 110,
        ] + $mine,
    ],
    'cards' => [],
];
