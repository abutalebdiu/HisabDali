<?php

use App\Modules\ChamberIncome\Support\ChamberCard;

/* M76.03 Income of a doctor's chamber in the list of reports, and the card of the first page. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 44). */
return [
    'module' => 'health.chamber',
    'reports' => [[
        'module' => 'health.chamber', 'key' => 'health.chamber.income', 'label_bn' => 'দিনের আয়', 'label_en' => 'Income of the day', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'কতজন রোগী দেখা হলো, কত ফি এল, খরচ কত আর হাতে কত থাকল। মাস বাছলে দিন ধরে দেখা যায়।', 'description_en' => 'How many were seen, what came in, what was spent and what is left. Choose a month to see it day by day.',
        'permission' => 'health.chamber.income.view', 'money_permission' => 'health.chamber.income.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.chamber_income.index',
        'requires_modules' => ['health.chamber'], 'business_types' => ['doctor'], 'offline' => 'none', 'sort' => 62,
    ]],
    'cards' => [[
        'module' => 'health.chamber', 'key' => 'health.chamber.day_card', 'label_bn' => 'আজকের চেম্বার', 'label_en' => 'The chamber today', 'permission' => 'health.chamber.serial.view', 'money_permission' => 'health.chamber.fee.view', 'requires_modules' => ['health.chamber'],
        'widget' => 'amount_rows', 'period_aware' => false, 'max_rows' => 5, 'empty' => 'hide', 'offline' => 'last_copy', 'route_web' => 'panel.chamber_serials.index', 'sort' => 1, 'provider' => ChamberCard::class,
    ]],
];
