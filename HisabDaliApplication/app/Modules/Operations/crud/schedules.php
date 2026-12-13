<?php

// M41.03 Schedule and reminder engine (SRS R1 Part 3a M41.03) with the
// "আজকের কাজ / সামনের কাজ" list (M06.04 agenda PG-A24). Business panel.
// App\Models\Schedule is shared (M13.05 loans, M13.13 regular bills and
// M33.03 service reminders use it), so the model and its migration live in
// app/Models and database/migrations.
// Generated with: php artisan hisab:crud schedules. Hand-added after
// generating (keep when regenerating; do not run --force): the rule is a
// JSONB object (freq, interval, offset_days, by_weekday, count, until)
// built from the form; dates are generated 60 days ahead into
// schedule_occurrences (UNIQUE schedule_id + due_on) on save and by the
// nightly job; pause, resume, complete and cancel instead of delete; skip
// and "হয়ে গেছে" on one date; crop tasks belong to a crop cycle and use
// the agri.crop_cycle.schedule keys, reminders the core.operation.reminder
// keys. A schedule never posts (FR-M41.03-06).

return [
    'model' => 'Schedule',
    'shared_model' => true,
    'table' => 'schedules',
    'route' => 'schedules',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M41.03',
    'permission' => 'core.operation.reminder',
    'order_by' => ['next_due_on' => 'asc'],

    'fields' => [
        'schedule_type' => ['type' => 'select', 'options' => ['crop_task', 'reminder'], 'required' => true, 'editable' => false, 'default' => 'reminder'],
        'title' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'operation_id' => ['type' => 'relation', 'model' => 'Operation', 'table' => 'operations'],
        'activity_type' => ['type' => 'select', 'options' => ['land_preparation', 'seedbed', 'sowing', 'transplanting', 'irrigation', 'fertilizer', 'pesticide', 'weeding', 'other'], 'list' => false],
        'freq' => ['type' => 'select', 'options' => ['once', 'daily', 'weekly', 'monthly', 'yearly', 'after_start'], 'required' => true, 'default' => 'once', 'help' => true],
        'interval' => ['type' => 'integer', 'min' => 1, 'max' => 365, 'list' => false],
        'starts_on' => ['type' => 'plan_date', 'required' => true],
        'ends_on' => ['type' => 'plan_date', 'list' => false],
        'remind_before_days' => ['type' => 'integer', 'min' => 0, 'max' => 30, 'required' => true, 'default' => 0, 'list' => false],
        'amount' => ['type' => 'money', 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'paused', 'completed', 'cancelled'], 'form' => false, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাজের পরিকল্পনা ও রিমাইন্ডার',
            'singular' => 'পরিকল্পনা',
            'fields' => [
                'schedule_type' => 'ধরন', 'title' => 'কী করতে হবে', 'operation_id' => 'কোন চক্র', 'activity_type' => 'কোন কাজ',
                'freq' => 'কতবার', 'interval' => 'প্রতি কত', 'starts_on' => 'কবে থেকে', 'ends_on' => 'কবে শেষ',
                'remind_before_days' => 'কত দিন আগে জানাবে', 'amount' => 'টাকার পরিমাণ', 'status' => 'অবস্থা',
            ],
            'options' => [
                'schedule_type' => ['crop_task' => 'ফসলের কাজ', 'reminder' => 'রিমাইন্ডার'],
                'activity_type' => [
                    'land_preparation' => 'জমি তৈরি', 'seedbed' => 'বীজতলা', 'sowing' => 'বপন', 'transplanting' => 'রোপণ',
                    'irrigation' => 'সেচ', 'fertilizer' => 'সার দেওয়া', 'pesticide' => 'বালাইনাশক দেওয়া', 'weeding' => 'নিড়ানি', 'other' => 'অন্যান্য কাজ',
                ],
                'freq' => ['once' => 'একবার', 'daily' => 'কয়েক দিন পরপর', 'weekly' => 'সপ্তাহে', 'monthly' => 'মাসে', 'yearly' => 'বছরে', 'after_start' => 'চক্র শুরুর কত দিন পর'],
                'status' => ['active' => 'চালু', 'paused' => 'থামানো', 'completed' => 'শেষ', 'cancelled' => 'বাদ'],
            ],
            'help' => [
                'freq' => 'একবার, নাকি নিয়ম করে বারবার।',
            ],
        ],
        'en' => [
            'title' => 'Task plans and reminders',
            'singular' => 'Plan',
            'fields' => [
                'schedule_type' => 'Kind', 'title' => 'What', 'operation_id' => 'Crop cycle', 'activity_type' => 'Expected work',
                'freq' => 'How often', 'interval' => 'Every', 'starts_on' => 'Starts on', 'ends_on' => 'Ends on',
                'remind_before_days' => 'Remind days before', 'amount' => 'Amount', 'status' => 'Status',
            ],
            'options' => [
                'schedule_type' => ['crop_task' => 'Crop task', 'reminder' => 'Reminder'],
                'activity_type' => [
                    'land_preparation' => 'Land preparation', 'seedbed' => 'Seedbed', 'sowing' => 'Sowing', 'transplanting' => 'Transplanting',
                    'irrigation' => 'Irrigation', 'fertilizer' => 'Fertiliser', 'pesticide' => 'Pesticide', 'weeding' => 'Weeding', 'other' => 'Other work',
                ],
                'freq' => ['once' => 'Once', 'daily' => 'Every few days', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly', 'after_start' => 'Days after the cycle starts'],
                'status' => ['active' => 'Active', 'paused' => 'Paused', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
            ],
            'help' => [
                'freq' => 'Once, or again and again by a rule.',
            ],
        ],
    ],

    // SRS samples: BR-M41.03-01 "সেচ দিন" every 10 days, and a personal reminder.
    'examples' => [
        ['schedule_type' => 'reminder', 'title' => 'বিদ্যুৎ বিল দিন', 'freq' => 'monthly', 'interval' => '1', 'starts_on' => '2026-12-20', 'remind_before_days' => '2'],
        ['schedule_type' => 'reminder', 'title' => 'পাম্পের তেল কিনুন', 'freq' => 'once', 'starts_on' => '2026-12-18', 'remind_before_days' => '0'],
    ],

    'menu' => false, // the lead's PanelMenu change links "আজকের কাজ" (panel.tasks.index) instead
];
