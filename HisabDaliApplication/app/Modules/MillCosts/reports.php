<?php

/* M61.05 Costs of the mill and the storage in the list of reports. Read by App\Modules\Reports\Support\ReportRegistry. Added by hand (batch 37). */

return [
    'module' => 'agri.rice_mill',
    'reports' => [
        ['key' => 'agri.rice_mill.costs', 'label_bn' => 'মিল ও হিমাগারের খরচ', 'label_en' => 'Costs of the mill and the storage',
            'description_bn' => 'বিদ্যুৎ, শ্রমিক, মেরামত, জ্বালানি আর বস্তার খরচ, মিল ও হিমাগার আলাদা।', 'description_en' => 'Electricity, labour, repairs, fuel and sacks, the mill and the storage apart.',
            'route_web' => 'panel.mill_costs.index', 'kind' => 'report', 'scope' => 'business', 'group' => 'money', 'requires_modules' => ['agri.rice_mill'], 'business_types' => ['ricemill'], 'permission' => 'agri.rice_mill.cost.view', 'money_permission' => null,
            'export_permission' => 'core.report.report.export', 'formats' => ['pdf', 'xlsx', 'csv'], 'offline' => 'none', 'sort' => 95],
    ],
    'cards' => [],
];
