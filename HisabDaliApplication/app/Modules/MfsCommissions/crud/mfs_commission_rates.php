<?php

// M65.03 The commission of an agent for a company and a kind of work, from a day on. Definition for: php artisan hisab:crud mfs_commission_rates.
// Changed by hand after that (batch 39; keep when regenerating): written by Support\Rates, the company is picked, the rate is typed as taka for
// every thousand or as percent and kept as parts of a million, how the commission comes is asked on the same form, no page of its own.

return [
    'model' => 'MfsCommissionRate',
    'table' => 'mfs_commission_rates',
    'route' => 'mfs_commission_rates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M65.03',
    'permission' => 'commerce.mfs_agent.commission',
    'menu' => false,
    'order_by' => ['starts_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['in', 'out', 'recharge'], 'required' => true, 'default' => 'in'],
        'basis' => ['type' => 'select', 'options' => ['thousand', 'percent'], 'required' => true, 'default' => 'thousand'],
        'rate' => ['type' => 'rate', 'required' => true, 'list' => true, 'help' => true],
        'starts_on' => ['type' => 'date', 'required' => true, 'help' => true],
        // The generator wants one field of words; it was taken out by hand (nothing of a customer can be written anywhere).
        'note' => ['type' => 'text', 'max' => 60, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কমিশনের হার',
            'singular' => 'কমিশনের হার',
            'fields' => ['kind' => 'কোন কাজে', 'basis' => 'কীভাবে লেখা', 'rate' => 'হার', 'starts_on' => 'কবে থেকে', 'note' => 'নোট'],
            'options' => ['kind' => ['in' => 'ক্যাশ ইন', 'out' => 'ক্যাশ আউট', 'recharge' => 'রিচার্জ'], 'basis' => ['thousand' => 'হাজারে কত টাকা', 'percent' => 'শতকরা কত (%)']],
            'help' => ['rate' => 'কোম্পানির সাথে আপনার চুক্তিতে যা লেখা আছে।', 'starts_on' => 'এই দিন থেকে এই হার ধরা হয়।'],
        ],
        'en' => [
            'title' => 'Commission rates',
            'singular' => 'Commission rate',
            'fields' => ['kind' => 'For which work', 'basis' => 'How it is written', 'rate' => 'Rate', 'starts_on' => 'From which day', 'note' => 'Note'],
            'options' => ['kind' => ['in' => 'Cash in', 'out' => 'Cash out', 'recharge' => 'Recharge'], 'basis' => ['thousand' => 'Taka for every thousand', 'percent' => 'Percent (%)']],
            'help' => ['rate' => 'What your contract with the company says.', 'starts_on' => 'This rate holds from this day on.'],
        ],
    ],

    'examples' => [
        ['kind' => 'in', 'basis' => 'thousand', 'rate' => 0, 'starts_on' => '2027-01-01'],
        ['kind' => 'out', 'basis' => 'percent', 'rate' => 0, 'starts_on' => '2027-01-01'],
    ],
];
