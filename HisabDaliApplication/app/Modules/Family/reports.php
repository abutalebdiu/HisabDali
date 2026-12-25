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
        // Batch 33 (M53.03 to M53.05).
        [
            'key' => 'home.family.year', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'বছরের বাজেট', 'label_en' => 'Budget of the year',
            'description_bn' => 'সারা বছরের খরচের কোন খাতে কত শেষ, কত বাকি।',
            'description_en' => 'How much of the budget of a year is used and left, line by line.',
            'permission' => 'home.family.year.view', 'money_permission' => null, 'export_permission' => 'home.family.year.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.family'], 'offline' => 'none', 'route_web' => 'panel.family_year.index', 'sort' => 91,
        ],
        [
            'key' => 'home.family.remits', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'বিদেশ থেকে আসা টাকা', 'label_en' => 'Money from abroad',
            'description_bn' => 'কে কত পাঠালেন, আর সেই টাকা কোন কাজে লাগল।',
            'description_en' => 'Who sent how much, and what the money was good for.',
            'permission' => 'home.family.remit.view', 'money_permission' => null, 'export_permission' => 'home.family.remit.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.family'], 'offline' => 'none', 'route_web' => 'panel.family_remits.report', 'sort' => 92,
        ],
        [
            'key' => 'home.family.summary', 'kind' => 'report', 'scope' => 'business', 'group' => 'money',
            'label_bn' => 'মাস শেষের হিসাব', 'label_en' => 'The month of the family',
            'description_bn' => 'এক মাসের সব কথা এক পাতায়, যার যতটুকু দেখার।',
            'description_en' => 'A month on one page, for each as far as they may see.',
            'permission' => 'home.family.summary.view', 'money_permission' => null, 'export_permission' => 'home.family.summary.view', 'formats' => ['pdf', 'xlsx'],
            'requires_modules' => ['home.family'], 'offline' => 'none', 'route_web' => 'panel.family_summary.index', 'sort' => 93,
        ],
    ],
];
