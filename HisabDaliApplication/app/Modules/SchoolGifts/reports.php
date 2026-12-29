<?php

/*
 * M73.05 Reports on what was given to a school or madrasa, in the list of
 * reports (module key education.school). Read by App\Modules\Reports\Support\
 * ReportRegistry with every other module's reports.php. Added by hand (batch 43).
 */

$report = fn (array $own) => $own + ['kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => 'education.school.gift.view', 'money_permission' => null,
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'requires_modules' => ['education.school'], 'offline' => 'none'];

return [
    'module' => 'education.school',
    'reports' => [
        $report([
            'key' => 'education.school.gifts',
            'label_bn' => 'দান, যাকাত ও অনুদানের হিসাব', 'label_en' => 'Donations, zakat and grants',
            'description_bn' => 'কত দান, যাকাত ও অনুদান এল: মাস, ধরন, তহবিল বা অ্যাকাউন্ট ধরে।',
            'description_en' => 'Donations, zakat and grants by month, kind, fund or account.',
            'route_web' => 'panel.school_gifts.reports', 'sort' => 75,
        ]),
        $report([
            'key' => 'education.school.donors',
            'label_bn' => 'কোন দাতা কত দিয়েছেন', 'label_en' => 'Given by whom',
            'description_bn' => 'দাতা ধরে দান, যাকাত ও অনুদানের যোগফল। প্রতিষ্ঠানের নিজের জন্য, বাইরে দেখানোর জন্য নয়।',
            'description_en' => 'Donations, zakat and grants of each donor. For the institution itself, not to be shown outside.',
            'route_web' => 'panel.school_gifts.reports.donors', 'sort' => 76,
        ]),
    ],
];
