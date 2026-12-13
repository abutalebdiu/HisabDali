<?php

// M23.04 Location-wise report: the business report RPT-14 (sales and receivables by the buyers' area) and the
// platform report RPT-15 (anonymous counts by division, district, upazila and union). Read by
// App\Modules\Reports\Support\ReportRegistry (M23.06). Added by hand.
//
// RPT-14 keys core.report.area.view / core.report.area.export are new (FR-M23.04-13, see the batch report,
// SHARED CHANGES); RPT-15 uses admin.report.view for viewing and export until admin.report.export exists.
// The farm figures of RPT-15 are declared by agri.harvest (CropReports/reports.php "location_metrics").

return [
    'module' => 'core.report',
    'reports' => [
        [
            'key' => 'core.report.sales_by_area',
            'doc_id' => 'RPT-14',
            'label_bn' => 'এলাকা অনুযায়ী বিক্রি ও পাওনা',
            'label_en' => 'Sales and receivables by area',
            'description_bn' => 'কোন গ্রাম বা ইউনিয়নের ক্রেতারা কত কিনেছেন আর কত বাকি আছে',
            'description_en' => 'How much buyers from each village or union bought and still owe',
            'kind' => 'report',
            'scope' => 'business',
            'group' => 'area',
            'permission' => 'core.report.area.view',
            'money_permission' => 'core.ledger.ledger.view',
            'export_permission' => 'core.report.area.export',
            'formats' => ['pdf', 'xlsx', 'csv'],
            'requires_modules' => ['core.sales'],
            'business_types' => [],
            'route_web' => 'panel.reports.sales_by_area',
            'api' => null,
            'offline' => 'none',
            'sort' => 100,
        ],
        [
            'key' => 'core.report.platform_by_location',
            'doc_id' => 'RPT-15',
            'label_bn' => 'লোকেশন অনুযায়ী প্ল্যাটফর্ম রিপোর্ট',
            'label_en' => 'Platform report by location',
            'description_bn' => 'বিভাগ, জেলা, উপজেলা ও ইউনিয়ন ধরে ব্যবসা, সদস্য আর ফসলের নাম-ছাড়া হিসাব',
            'description_en' => 'Businesses, members and crops counted by division, district, upazila and union, no names',
            'kind' => 'report',
            'scope' => 'platform',
            'group' => 'platform',
            'permission' => 'admin.report.view',
            'money_permission' => null,
            'export_permission' => 'admin.report.view',
            'formats' => ['xlsx', 'csv'],
            'requires_modules' => [],
            'business_types' => [],
            'route_web' => 'admin.location_report.index',
            'api' => null,
            'offline' => 'none',
            'sort' => 100,
        ],
    ],
    'cards' => [],
];
