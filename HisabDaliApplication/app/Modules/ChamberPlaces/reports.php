<?php

use App\Modules\ChamberPlaces\Support\Places;

/* M76.04 Accounts by chamber in the list of reports, only for a doctor with several chambers ("when"). Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 45). */
return [
    'module' => 'health.chamber',
    'reports' => [[
        'module' => 'health.chamber', 'key' => 'health.chamber.places', 'label_bn' => 'চেম্বার ধরে হিসাব', 'label_en' => 'Accounts by chamber', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
        'description_bn' => 'কোন চেম্বারে কতজন রোগী, কত ফি, কত খরচ আর হাতে কত থাকল, পাশাপাশি।', 'description_en' => 'Patients, fees, costs and what is left, side by side for each chamber.',
        'permission' => 'health.chamber.income.view', 'money_permission' => 'health.chamber.income.view', 'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx'], 'route_web' => 'panel.chamber_places.report',
        'requires_modules' => ['health.chamber'], 'business_types' => ['doctor'], 'offline' => 'none', 'sort' => 63, 'when' => [Places::class, 'on'],
    ]],
    'cards' => [],
];
