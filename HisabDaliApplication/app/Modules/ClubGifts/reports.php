<?php

/*
 * M51.02 Reports on what was given to a club, NGO or trust, in the list of
 * reports (module key community.club). Read by App\Modules\Reports\Support\
 * ReportRegistry with every other module's reports.php. Added by hand (batch 31).
 */

$report = fn (array $own) => $own + ['kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'community.club.gift.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['community.club'], 'offline' => 'none'];

return [
    'module' => 'community.club',
    'reports' => [
        $report([
            'key' => 'community.club.gifts',
            'label_bn' => 'চাঁদা, দান ও অনুদানের হিসাব', 'label_en' => 'Subscriptions, donations and grants',
            'description_bn' => 'চাঁদা, ভর্তি ফি, দান ও অনুদান: মাস, ধরন, প্রকল্প বা অ্যাকাউন্ট ধরে।',
            'description_en' => 'Subscriptions, admission fees, donations and grants: by month, kind, project or account.',
            'route_web' => 'panel.club_gifts.reports', 'sort' => 92,
        ]),
        $report([
            'key' => 'community.club.donors',
            'label_bn' => 'কে কত দিয়েছেন (সদস্য ও দাতা)', 'label_en' => 'Given by whom (members and donors)',
            'description_bn' => 'সদস্য ও দাতা ধরে চাঁদা, দান ও অনুদানের যোগফল। কমিটির নিজের জন্য, বাইরে দেখানোর জন্য নয়।',
            'description_en' => 'Subscriptions, donations and grants of each member and donor. For the committee itself, not to be shown outside.',
            'route_web' => 'panel.club_gifts.reports.donors', 'sort' => 93,
        ]),
        $report([
            'key' => 'community.club.foreign',
            'label_bn' => 'বিদেশি অনুদানের তালিকা', 'label_en' => 'Foreign grants',
            'description_bn' => 'বিদেশ থেকে আসা টাকা ও জিনিস: দাতা, দেশ, প্রকল্প ও অনুমোদন।',
            'description_en' => 'Money and goods from abroad: donor, country, project and approval.',
            'route_web' => 'panel.club_gifts.reports.foreign', 'sort' => 94,
        ]),
    ],
];
