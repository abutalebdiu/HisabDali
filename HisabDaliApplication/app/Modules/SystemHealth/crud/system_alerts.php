<?php

// M26.03 System alerts (SRS R1 Part 5b M26.03, data dictionary
// "system_alerts", admin page PG-D23 "সতর্কতা"). One open row per rule and
// scope (for example queue.oldest_age for queue "default"); a repeat breach
// updates the open row (occurrences, last value) instead of adding one.
// Raised and cleared by the evaluator (App\Modules\SystemHealth\Support
// \AlertService); an admin acknowledges, silences or resolves with a note.
// Rows hold counts, durations and labels only: never a business's amounts,
// a name or a number.
// Generated with the hisab:crud generator (artisan was not available where
// it was built: php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): no add, edit or delete page; value and threshold as
// numeric(18,4); the acknowledge, silence and resolve actions with the
// row's version (VERSION_CONFLICT on a stale one); status tabs.

return [
    'model' => 'SystemAlert',
    'table' => 'system_alerts',
    'route' => 'system_alerts',
    'area' => 'admin',
    'module' => 'M26.03',
    'permission' => 'admin.report',
    'menu' => false,
    'order_by' => ['last_seen_at' => 'desc'],

    'fields' => [
        'rule_key' => ['type' => 'code', 'max' => 60, 'required' => true, 'searchable' => true],
        'scope_key' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true],
        'severity' => ['type' => 'select', 'required' => true, 'options' => ['warning', 'critical'], 'default' => 'warning'],
        'status' => ['type' => 'select', 'required' => true, 'options' => ['firing', 'acknowledged', 'resolved'], 'default' => 'firing'],
        'value' => ['type' => 'rate', 'required' => true],
        'threshold' => ['type' => 'rate', 'required' => true],
        'unit' => ['type' => 'select', 'required' => true, 'options' => ['pct', 'ms', 's', 'count', 'days', 'usd'], 'default' => 'count'],
        'occurrences' => ['type' => 'integer', 'min' => 1, 'max' => 2147483647, 'default' => 1],
    ],

    'labels' => [
        'bn' => [
            'title' => 'সতর্কতা',
            'singular' => 'সতর্কতা',
            'fields' => [
                'rule_key' => 'নিয়ম',
                'scope_key' => 'কোথায়',
                'severity' => 'গুরুত্ব',
                'status' => 'অবস্থা',
                'value' => 'মাপা মান',
                'threshold' => 'সীমা',
                'unit' => 'একক',
                'occurrences' => 'কতবার দেখা গেছে',
            ],
            'options' => [
                'severity' => ['warning' => 'সতর্কতা', 'critical' => 'জরুরি'],
                'status' => ['firing' => 'চালু', 'acknowledged' => 'দেখা হচ্ছে', 'resolved' => 'বন্ধ'],
                'unit' => ['pct' => '%', 'ms' => 'মি.সে.', 's' => 'সেকেন্ড', 'count' => 'বার', 'days' => 'দিন', 'usd' => 'USD'],
            ],
        ],
        'en' => [
            'title' => 'Alerts',
            'singular' => 'Alert',
            'fields' => [
                'rule_key' => 'Rule',
                'scope_key' => 'Where',
                'severity' => 'Severity',
                'status' => 'Status',
                'value' => 'Measured value',
                'threshold' => 'Threshold',
                'unit' => 'Unit',
                'occurrences' => 'Times seen',
            ],
            'options' => [
                'severity' => ['warning' => 'Warning', 'critical' => 'Critical'],
                'status' => ['firing' => 'Firing', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'],
                'unit' => ['pct' => '%', 'ms' => 'ms', 's' => 'seconds', 'count' => 'times', 'days' => 'days', 'usd' => 'USD'],
            ],
        ],
    ],

    'examples' => [
        ['rule_key' => 'queue.oldest_age', 'scope_key' => 'queue:default', 'severity' => 'warning', 'status' => 'firing', 'value' => '312', 'threshold' => '300', 'unit' => 's', 'occurrences' => 4],
        ['rule_key' => 'disk.usage', 'scope_key' => 'disk:app', 'severity' => 'critical', 'status' => 'acknowledged', 'value' => '91.5', 'threshold' => '90', 'unit' => 'pct', 'occurrences' => 12],
    ],
];
