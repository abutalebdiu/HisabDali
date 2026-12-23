<?php

// M79.10 The rules of tax on salary for an income year (July to June): what
// is free of tax, the steps, the exempt part of a salary and the rebate for
// investments, with the source and whether a professional has confirmed them.
// Generated with: php artisan hisab:crud salary_tax_years. Hand-added after
// generating (keep when regenerating): money kept in paisa, the steps, who
// confirmed the figures and when, a new version instead of a change once a
// salary has used a year, a used year is not deleted, audit.

return [
    'model' => 'SalaryTaxYear',
    'table' => 'salary_tax_years',
    'route' => 'salary_tax_years',
    'area' => 'admin',
    'module' => 'M79.10',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['income_year' => 'desc'],

    'fields' => [
        'income_year' => ['type' => 'code', 'max' => 7, 'required' => true, 'searchable' => true, 'help' => true],
        'assessment_year' => ['type' => 'code', 'max' => 7, 'required' => true, 'searchable' => true, 'help' => true],
        'free_general' => ['type' => 'money', 'required' => true],
        'free_woman' => ['type' => 'money', 'required' => true, 'list' => false],
        'free_disability' => ['type' => 'money', 'required' => true, 'list' => false],
        'free_hero' => ['type' => 'money', 'required' => true, 'list' => false],
        'free_dependant' => ['type' => 'money_or_zero', 'required' => true, 'list' => false, 'help' => true],
        'exempt_divisor' => ['type' => 'integer', 'min' => 1, 'max' => 20, 'required' => true, 'default' => 3, 'list' => false, 'help' => true],
        'exempt_max' => ['type' => 'money_or_zero', 'required' => true, 'list' => false, 'help' => true],
        'rebate_income' => ['type' => 'percent', 'required' => true, 'list' => false, 'help' => true],
        'rebate_invest' => ['type' => 'percent', 'required' => true, 'list' => false],
        'rebate_max' => ['type' => 'money_or_zero', 'required' => true, 'list' => false],
        'source' => ['type' => 'longtext', 'max' => 600, 'required' => true, 'list' => false, 'help' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বেতনের করের বছর',
            'singular' => 'করের বছর',
            'fields' => [
                'income_year' => 'আয় বছর', 'assessment_year' => 'কর বছর', 'free_general' => 'করমুক্ত আয়: সাধারণ', 'free_woman' => 'করমুক্ত আয়: নারী বা ৬৫ বছর ও বেশি', 'free_disability' => 'করমুক্ত আয়: প্রতিবন্ধী বা তৃতীয় লিঙ্গ',
                'free_hero' => 'করমুক্ত আয়: গেজেটভুক্ত যুদ্ধাহত মুক্তিযোদ্ধা বা জুলাই যোদ্ধা', 'free_dependant' => 'প্রতিবন্ধী সন্তান বা পোষ্যের জন্য বাড়তি (প্রতিজন)', 'exempt_divisor' => 'বেতনের কত ভাগের এক ভাগ করের বাইরে', 'exempt_max' => 'করের বাইরে সর্বোচ্চ',
                'rebate_income' => 'বিনিয়োগের রেয়াত: করযোগ্য আয়ের শতকরা', 'rebate_invest' => 'বিনিয়োগের রেয়াত: বিনিয়োগের শতকরা', 'rebate_max' => 'বিনিয়োগের রেয়াত: সর্বোচ্চ', 'source' => 'কোথা থেকে নেওয়া',
            ],
            'options' => [],
            'help' => [
                'income_year' => 'জুলাই থেকে জুন। যেমন 2026-27।', 'assessment_year' => 'আয় বছরের পরের বছর। যেমন 2027-28।', 'free_dependant' => 'না থাকলে ০।', 'exempt_divisor' => '৩ লিখলে তিন ভাগের এক ভাগ।', 'exempt_max' => 'ভাগের হিসাব এর বেশি হলে এটুকুই করের বাইরে।',
                'rebate_income' => 'তিনটার মধ্যে সবচেয়ে ছোটটা রেয়াত হয়।', 'source' => 'আইন, পরিপত্র বা পাতার নাম আর দেখার তারিখ।',
            ],
        ],
        'en' => [
            'title' => 'Years of salary tax',
            'singular' => 'Tax year',
            'fields' => [
                'income_year' => 'Income year', 'assessment_year' => 'Assessment year', 'free_general' => 'Free of tax: general', 'free_woman' => 'Free of tax: women, or 65 and older', 'free_disability' => 'Free of tax: disability or third gender',
                'free_hero' => 'Free of tax: gazetted war-wounded freedom fighter or July warrior', 'free_dependant' => 'More for each child or dependant with a disability', 'exempt_divisor' => 'One part in how many of the salary is exempt', 'exempt_max' => 'Exempt at most',
                'rebate_income' => 'Rebate for investments: percent of taxable income', 'rebate_invest' => 'Rebate for investments: percent of the investment', 'rebate_max' => 'Rebate for investments: at most', 'source' => 'Where the figures come from',
            ],
            'options' => [],
            'help' => [
                'income_year' => 'July to June, for example 2026-27.', 'assessment_year' => 'The year after the income year, for example 2027-28.', 'free_dependant' => '0 when there is none.', 'exempt_divisor' => '3 means one third.', 'exempt_max' => 'When the part comes to more, only this much is exempt.',
                'rebate_income' => 'The rebate is the smallest of the three.', 'source' => 'The law, circular or page, and the day it was read.',
            ],
        ],
    ],

    'examples' => [
        ['income_year' => '2031-32', 'assessment_year' => '2032-33', 'free_general' => '400000.00', 'free_woman' => '450000.00', 'free_disability' => '525000.00', 'free_hero' => '550000.00', 'free_dependant' => '50000.00', 'exempt_divisor' => 3, 'exempt_max' => '500000.00', 'rebate_income' => '3.00', 'rebate_invest' => '10.00', 'rebate_max' => '750000.00', 'source' => 'নমুনা সূত্র'],
        ['income_year' => '2032-33', 'assessment_year' => '2033-34', 'free_general' => '410000.00', 'free_woman' => '460000.00', 'free_disability' => '535000.00', 'free_hero' => '560000.00', 'free_dependant' => '60000.00', 'exempt_divisor' => 4, 'exempt_max' => '510000.00', 'rebate_income' => '4.00', 'rebate_invest' => '11.00', 'rebate_max' => '760000.00', 'source' => 'নমুনা সূত্র ২'],
    ],
];
