<?php

// M57.03 Plans of vaccines and medicine of a poultry or dairy farm.
// Generated with: php artisan hisab:crud care_plans. Changed by hand after that (batch 35; keep when regenerating): a plan has its lines
// (care_plan_steps) on the same form, the list is at /panel/care_plans/plans, and /panel/care_plans shows what is due (Support\CareTasks).

return [
    'model' => 'CarePlan',
    'table' => 'care_plans',
    'route' => 'care_plans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M57.03',
    'permission' => 'agri.livestock.plan',
    'menu' => false,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'required' => true, 'max' => 120, 'searchable' => true],
        'used_for' => ['type' => 'select', 'required' => true, 'options' => ['broiler', 'layer', 'sonali', 'duck', 'breeder', 'cow', 'calf', 'other']],
        'is_usual' => ['type' => 'boolean'],
        'source' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'টিকা ও ওষুধের তালিকা', 'singular' => 'তালিকা', 'fields' => ['name' => 'তালিকার নাম', 'used_for' => 'কাদের জন্য', 'is_usual' => 'সাধারণত এটাই চলে', 'source' => 'কোথা থেকে নেওয়া'], 'options' => ['used_for' => ['broiler' => 'ব্রয়লার', 'layer' => 'লেয়ার', 'sonali' => 'সোনালি', 'duck' => 'হাঁস', 'breeder' => 'ব্রিডার', 'cow' => 'গরু', 'calf' => 'বাছুর', 'other' => 'অন্য']]],
        'en' => ['title' => 'Plans of vaccines and medicine', 'singular' => 'Plan', 'fields' => ['name' => 'Name of the plan', 'used_for' => 'For', 'is_usual' => 'Usual plan', 'source' => 'Where it comes from'], 'options' => ['used_for' => ['broiler' => 'Broiler', 'layer' => 'Layer', 'sonali' => 'Sonali', 'duck' => 'Duck', 'breeder' => 'Breeder', 'cow' => 'Cow', 'calf' => 'Calf', 'other' => 'Other']]],
    ],

    'examples' => [
        ['name' => 'ব্রয়লারের টিকা', 'used_for' => 'broiler', 'is_usual' => true],
        ['name' => 'গরুর টিকা', 'used_for' => 'cow', 'is_usual' => false],
    ],
];
