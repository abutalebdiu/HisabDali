<?php

/*
 * M53.02 The costs of a family in the list of reports: common ones and those of
 * each member, as far as the reader may see (Family\Support\FamilyRights is asked
 * on the page itself). Read by App\Modules\Reports\Support\ReportRegistry with
 * every other module's reports.php. Added by hand (batch 32).
 */

return [
    'module' => 'home.family',
    'reports' => [
        [
            'key' => 'home.family.costs', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'পরিবারের খরচ', 'label_en' => 'Costs of the family',
            'description_bn' => 'মাস ধরে যৌথ খরচ, কার নিজের কত খরচ আর কে কত দিলেন।',
            'description_en' => 'Common costs of a month, what each member spent and who gave how much.',
            'permission' => 'home.family.spend.view', 'money_permission' => null, 'export_permission' => 'home.family.spend.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.family'], 'offline' => 'none', 'route_web' => 'panel.family_costs.index', 'sort' => 90,
        ],
    ],
];
