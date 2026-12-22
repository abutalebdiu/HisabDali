<?php

// M32.11 Price rules: the monthly fee by business type and plan, a price for a
// module, and the trial days, each with the days it counts for. Generated
// with: php artisan hisab:crud billing_price_rules (by gen.php in the build
// box, which runs the same builder and stubs).
// Hand-added after generating (keep when regenerating): price kept in paisa;
// which fields each kind needs; one rule at a time for the same scope;
// a dearer price needs notice; a rule that has started only gets an end day;
// no delete (a rule not begun yet can be removed, a running one ends); the
// price calculator; every change audited.

return [
    'model' => 'BillingPriceRule',
    'table' => 'billing_price_rules',
    'route' => 'billing_price_rules',
    'area' => 'admin',
    'module' => 'M32.11',
    'permission' => 'admin.billing.plan',
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['fee', 'module', 'trial'], 'required' => true, 'default' => 'fee'],
        'business_type' => ['type' => 'code', 'max' => 40, 'required' => false],
        'plan_key' => ['type' => 'code', 'max' => 30, 'required' => false],
        'module_key' => ['type' => 'text', 'max' => 60, 'required' => false],
        'price' => ['type' => 'money_or_zero', 'required' => false, 'help' => true],
        'trial_days' => ['type' => 'integer', 'min' => 0, 'max' => 365, 'required' => false],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'ends_on' => ['type' => 'date', 'required' => false, 'help' => true],
        'note' => ['type' => 'text', 'max' => 200, 'required' => true, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'দামের নিয়ম',
            'singular' => 'দামের নিয়ম',
            'fields' => ['kind' => 'কীসের নিয়ম', 'business_type' => 'ব্যবসার ধরন', 'plan_key' => 'প্ল্যান', 'module_key' => 'মডিউল', 'price' => 'মাসিক দাম (৳)', 'trial_days' => 'ট্রায়াল কত দিন', 'starts_on' => 'কবে থেকে', 'ends_on' => 'কবে পর্যন্ত', 'note' => 'কেন'],
            'options' => ['kind' => ['fee' => 'মাসিক ফি', 'module' => 'মডিউলের আলাদা দাম', 'trial' => 'ট্রায়ালের মেয়াদ']],
            'help' => ['price' => 'বিনামূল্যে হলে ০।', 'starts_on' => 'ওই দিন বা তার পরে শুরু হওয়া মাসের বিলে খাটবে।', 'ends_on' => 'খালি রাখলে চলতে থাকবে।'],
        ],
        'en' => [
            'title' => 'Price rules',
            'singular' => 'Price rule',
            'fields' => ['kind' => 'Rule for', 'business_type' => 'Business type', 'plan_key' => 'Plan', 'module_key' => 'Module', 'price' => 'Monthly price (৳)', 'trial_days' => 'Trial days', 'starts_on' => 'From', 'ends_on' => 'Until', 'note' => 'Reason'],
            'options' => ['kind' => ['fee' => 'Monthly fee', 'module' => 'Price of a module', 'trial' => 'Trial days']],
            'help' => ['price' => '0 for free.', 'starts_on' => 'Counts for bills whose month begins on or after this day.', 'ends_on' => 'Leave empty to keep it running.'],
        ],
    ],

    'examples' => [
        ['kind' => 'fee', 'business_type' => 'farm', 'price' => '0', 'starts_on' => '2027-01-01', 'note' => 'কৃষকের নিজের হিসাব বিনামূল্যে'],
        ['kind' => 'trial', 'business_type' => 'mosque', 'trial_days' => 90, 'starts_on' => '2027-01-01', 'note' => 'রমজানের আগে বাড়তি সময়'],
    ],

    'menu' => false,
];
