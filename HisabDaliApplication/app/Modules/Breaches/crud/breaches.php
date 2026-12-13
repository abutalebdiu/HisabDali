<?php

// M26.08 Data breach response and reporting to the authority (SRS R1 Part 5b
// M26.08, PG-D21 "ডেটা লঙ্ঘন", here /admin/breaches). One register of
// incidents with personal data: open, triage (severity, exposure, data,
// systems, people), contain (emergency actions), list the affected people,
// decide with the lawyer, notify them, record the report to the authority,
// close with the cause and lessons. Every change adds a row to the
// append-only breach_incident_events.
// Generated with: php artisan hisab:crud breaches. Hand-added after
// generating (keep when regenerating): no delete; reference BR-YY-NNNN;
// separate forms for triage, notes, decision, subjects, actions, notice,
// report and close (Support/Breaches); deadline clock and reminders.

return [
    'model' => 'BreachIncident',
    'table' => 'breach_incidents',
    'route' => 'breaches',
    'area' => 'admin',
    'module' => 'M26.08',
    'permission' => 'admin.audit',
    'per_page' => 25,
    'order_by' => ['detected_at' => 'desc'],

    'fields' => [
        'summary' => ['type' => 'longtext', 'min' => 10, 'max' => 500, 'required' => true, 'searchable' => true],
        'detection_source' => ['type' => 'select', 'options' => ['alert', 'support', 'devops', 'user_report', 'processor', 'other'], 'required' => true],
        'severity' => ['type' => 'select', 'options' => ['low', 'medium', 'high', 'critical']],
        'exposure' => ['type' => 'select', 'options' => ['possible', 'confirmed'], 'default' => 'possible'],
        'estimated_subjects' => ['type' => 'integer', 'min' => 0, 'max' => 10000000],
        'status' => ['type' => 'select', 'options' => ['open', 'contained', 'reported', 'closed'], 'form' => false, 'default' => 'open'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ডেটা লঙ্ঘন',
            'singular' => 'ঘটনা',
            'fields' => [
                'summary' => 'কী ঘটেছে',
                'detection_source' => 'কীভাবে জানা গেল',
                'severity' => 'মাত্রা',
                'exposure' => 'কতটা নিশ্চিত',
                'estimated_subjects' => 'আনুমানিক কতজন',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'detection_source' => ['alert' => 'সতর্কতা', 'support' => 'সাপোর্ট', 'devops' => 'সার্ভার দল', 'user_report' => 'ব্যবহারকারীর খবর', 'processor' => 'সেবাদাতা', 'other' => 'অন্য'],
                'severity' => ['low' => 'কম', 'medium' => 'মাঝারি', 'high' => 'বেশি', 'critical' => 'খুব বেশি'],
                'exposure' => ['possible' => 'সম্ভাব্য', 'confirmed' => 'নিশ্চিত'],
                'status' => ['open' => 'খোলা', 'contained' => 'থামানো হয়েছে', 'reported' => 'রিপোর্ট দেওয়া', 'closed' => 'বন্ধ'],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Data breaches',
            'singular' => 'Incident',
            'fields' => [
                'summary' => 'What happened',
                'detection_source' => 'How detected',
                'severity' => 'Severity',
                'exposure' => 'Exposure',
                'estimated_subjects' => 'Estimated people affected',
                'status' => 'Status',
            ],
            'options' => [
                'detection_source' => ['alert' => 'Alert', 'support' => 'Support', 'devops' => 'DevOps', 'user_report' => 'User report', 'processor' => 'Processor', 'other' => 'Other'],
                'severity' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'],
                'exposure' => ['possible' => 'Possible', 'confirmed' => 'Confirmed'],
                'status' => ['open' => 'Open', 'contained' => 'Contained', 'reported' => 'Reported', 'closed' => 'Closed'],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['summary' => 'জমির দলিলের ছবি লগইন ছাড়া খোলা যাচ্ছিল', 'detection_source' => 'user_report', 'severity' => 'high', 'exposure' => 'confirmed', 'estimated_subjects' => 2],
        ['summary' => 'অনুশীলন: অ্যাডমিন পাসওয়ার্ড ফাঁসের মহড়া', 'detection_source' => 'other', 'severity' => 'low', 'exposure' => 'possible', 'estimated_subjects' => 0],
    ],
];
