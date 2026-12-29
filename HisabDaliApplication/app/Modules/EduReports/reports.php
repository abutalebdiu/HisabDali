<?php

use App\Modules\EduReports\Support\CoachingFeesCard;
use App\Modules\EduReports\Support\SchoolFeesCard;

/*
 * M73.06 Fees by class (school and madrasa) and by batch (coaching centre) in
 * the list of reports, and the card of the first page. Read by
 * App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 43).
 */

$one = fn (string $area, string $type, string $bn, string $en, string $about, string $aboutEn, int $sort) => [
    'module' => $area, 'key' => $area.'.fees', 'label_bn' => $bn, 'label_en' => $en, 'description_bn' => $about, 'description_en' => $aboutEn,
    'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'permission' => $area.'.report.view', 'money_permission' => $area.'.report.view',
    'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.'.$type.'_report.index',
    'requires_modules' => [$area], 'business_types' => [$type], 'offline' => 'none', 'sort' => $sort,
];
$card = fn (string $area, string $type, string $provider) => [
    'module' => $area, 'key' => $area.'.fees_card', 'label_bn' => 'ফি: এই মাসে ও এখন', 'label_en' => 'Fees: this month and now',
    'permission' => $area.'.fee.view', 'money_permission' => $area.'.fee.view', 'requires_modules' => [$area],
    'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 3, 'empty' => 'hide', 'offline' => 'last_copy',
    'route_web' => 'panel.'.$type.'_fees.index', 'sort' => 1, 'provider' => $provider,
];

return [
    'module' => 'education.school',
    'reports' => [
        $one('education.school', 'school', 'ক্লাস ধরে আয় ও বাকি', 'Income and dues by class', 'ক্লাস, মাস ও ফির ধরন ধরে কত চাওয়া হয়েছে, কত এসেছে আর এখন কত বাকি।', 'By class, month and kind of fee: what was asked, what came in and what is owed now.', 60),
        $one('education.coaching', 'coaching', 'ব্যাচ ধরে আয় ও বাকি', 'Income and dues by batch', 'ব্যাচ, মাস ও ফির ধরন ধরে কত চাওয়া হয়েছে, কত এসেছে আর এখন কত বাকি।', 'By batch, month and kind of fee: what was asked, what came in and what is owed now.', 61),
        // Batch 44 (M75).
        $one('education.tutor', 'tutor', 'আয় ও বাকি', 'Income and dues', 'জায়গা, মাস ও ছাত্র ধরে কত বেতন চাওয়া হয়েছে, কত এসেছে আর এখন কত বাকি।', 'By place, month and student: what was asked, what came in and what is owed now.', 62),
    ],
    'cards' => [
        $card('education.school', 'school', SchoolFeesCard::class),
        $card('education.coaching', 'coaching', CoachingFeesCard::class),
    ],
];
