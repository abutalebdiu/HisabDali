<?php

// M70.03, M71.03, M72.03 What a business pays for work, by the piece or by the day. Definition for: php artisan hisab:crud work_wage_rates.
// Changed by hand after that (batch 42; keep when regenerating): one set of pages under three route groups (WorkWages\Support\Trades), written by
// Support\Rates (a rate that was reckoned with stays), good, step and person are picked, no page of its own.

return [
    'model' => 'WorkWageRate',
    'table' => 'work_wage_rates',
    'route' => 'work_wage_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M70.03',
    'permission' => 'commerce.factory.wage',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'basis' => ['type' => 'select', 'options' => ['piece', 'day'], 'required' => true, 'default' => 'piece'],
        'step' => ['type' => 'text', 'max' => 40, 'searchable' => true, 'help' => true],
        'per_qty' => ['type' => 'quantity', 'help' => true],
        'rate' => ['type' => 'money', 'required' => true, 'list' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        'note' => ['type' => 'text', 'max' => 120, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মজুরির হার',
            'singular' => 'মজুরির হার',
            'fields' => ['basis' => 'কীসের হিসাবে', 'step' => 'কোন কাজ', 'per_qty' => 'কতটায়', 'rate' => 'মজুরি', 'starts_on' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['basis' => ['piece' => 'পিস হিসাবে', 'day' => 'দিন হিসাবে']],
            'help' => ['step' => 'যেমন ঢালাই বা পালিশ। খালি রাখলে সব কাজের জন্য।', 'per_qty' => 'যেমন ১ পিসে, ১ ডজনে বা ১০০০ ইটে।', 'starts_on' => 'এই দিন থেকে করা কাজে এই হার। আগের হিসাব বদলায় না।'],
        ],
        'en' => [
            'title' => 'Wage rates',
            'singular' => 'Wage rate',
            'fields' => ['basis' => 'Counted by', 'step' => 'Which step', 'per_qty' => 'For how many', 'rate' => 'Wage', 'starts_on' => 'From which day', 'note' => 'Note'],
            'options' => ['basis' => ['piece' => 'By the piece', 'day' => 'By the day']],
            'help' => ['step' => 'Such as moulding or polishing. Empty means every step.', 'per_qty' => 'Such as 1 piece, a dozen or 1000 bricks.', 'starts_on' => 'For work done from this day on. Earlier reckonings stay.'],
        ],
    ],

    'examples' => [
        ['basis' => 'piece', 'per_qty' => 1, 'rate' => 0, 'starts_on' => '2027-01-01'],
        ['basis' => 'piece', 'per_qty' => 12, 'rate' => 0, 'starts_on' => '2027-01-02'],
    ],
];
