<?php

// M67.05 What the shop pays a maker: by quantity, by batch or by day he worked. Definition for: php artisan hisab:crud baker_wage_rates.
// Changed by hand after that (batch 40; keep when regenerating): written by Support\Rates (a rate that was reckoned with stays), the good and the
// maker are picked, no page of its own.

return [
    'model' => 'BakerWageRate',
    'table' => 'baker_wage_rates',
    'route' => 'baker_wage_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M67.05',
    'permission' => 'commerce.bakery.wage',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'basis' => ['type' => 'select', 'options' => ['qty', 'batch', 'day'], 'required' => true, 'default' => 'qty'],
        'per_qty' => ['type' => 'quantity', 'help' => true],
        'rate' => ['type' => 'money', 'required' => true, 'list' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'note' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মজুরির হার',
            'singular' => 'মজুরির হার',
            'fields' => ['basis' => 'কীসের হিসাবে', 'per_qty' => 'কতটায়', 'rate' => 'মজুরি', 'starts_on' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['basis' => ['qty' => 'কত বানালেন তার হিসাবে', 'batch' => 'প্রতি দফায়', 'day' => 'কাজের দিন হিসাবে']],
            'help' => ['per_qty' => 'যেমন ১০০ পিসে বা ১ কেজিতে। শুধু পরিমাণের হিসাবে লাগে।', 'starts_on' => 'এই দিন থেকে বানানো জিনিসে এই হার। আগের হিসাব বদলায় না।'],
        ],
        'en' => [
            'title' => 'Wage rates',
            'singular' => 'Wage rate',
            'fields' => ['basis' => 'Counted by', 'per_qty' => 'For how many', 'rate' => 'Wage', 'starts_on' => 'From which day', 'note' => 'Note'],
            'options' => ['basis' => ['qty' => 'By how much was made', 'batch' => 'For each batch', 'day' => 'For each day worked']],
            'help' => ['per_qty' => 'Such as for 100 pieces or 1 kilo. Only needed when counted by quantity.', 'starts_on' => 'For what is made from this day on. Earlier reckonings stay.'],
        ],
    ],

    'examples' => [
        ['basis' => 'batch', 'rate' => 0, 'starts_on' => '2027-01-01'],
        ['basis' => 'day', 'rate' => 0, 'starts_on' => '2027-01-02'],
    ],
];
