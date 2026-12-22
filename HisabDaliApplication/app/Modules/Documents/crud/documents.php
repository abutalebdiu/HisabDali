<?php

// M34.01 Documents and photos (SRS R1 Part 3a M34.01, Part 3b M05.04):
// a photo or PDF of a paper, kept for the business, an asset, a party or a
// staff member. Business panel /panel/documents (PG-A64).
// Generated with: php artisan hisab:crud documents (through the owner's
// generator script), then hand-edited: one file per row on the private
// "local" disk under the business's folder, upload with type and size
// limits from config, the owner record (documentable) checked to be in the
// open business, files served only through a permission-checked controller,
// remove = archive with restore within the configured days, audit events,
// and the partial "documents::partials.attached" other modules include.
// Batch 11 added by hand: renewing, reminders and the expiry page (see Support/ and routes/panel/documents.php).
// Do not run "hisab:crud documents --force".

return [
    'model' => 'Document',
    // Every module shows the documents of its records, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'documents',
    'route' => 'documents',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M34.01',
    'permission' => 'core.document.document',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['land_deed', 'khatian', 'porcha', 'mutation', 'land_tax_receipt', 'lease_agreement', 'borga_agreement', 'trade_license', 'other', 'photo'], 'default' => 'other'],
        'title' => ['type' => 'text', 'min' => 2, 'max' => 100, 'searchable' => true],
        'number' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'taken_on' => ['type' => 'date'],
        'expires_on' => ['type' => 'plan_date', 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কাগজপত্র ও ছবি',
            'singular' => 'কাগজ',
            'fields' => ['kind' => 'কাগজের ধরন', 'title' => 'নাম', 'number' => 'নম্বর', 'taken_on' => 'তারিখ', 'expires_on' => 'মেয়াদ শেষ', 'notes' => 'নোট'],
            'options' => ['kind' => ['land_deed' => 'দলিল', 'khatian' => 'খতিয়ান', 'porcha' => 'পর্চা', 'mutation' => 'নামজারি', 'land_tax_receipt' => 'খাজনার রসিদ', 'lease_agreement' => 'লিজ চুক্তি', 'borga_agreement' => 'বর্গা চুক্তি', 'trade_license' => 'ট্রেড লাইসেন্স', 'other' => 'অন্যান্য', 'photo' => 'ছবি']],
        ],
        'en' => [
            'title' => 'Documents and photos',
            'singular' => 'Document',
            'fields' => ['kind' => 'Document type', 'title' => 'Title', 'number' => 'Number', 'taken_on' => 'Date', 'expires_on' => 'Expires on', 'notes' => 'Note'],
            'options' => ['kind' => ['land_deed' => 'Land deed', 'khatian' => 'Record of rights', 'porcha' => 'Porcha', 'mutation' => 'Mutation', 'land_tax_receipt' => 'Land tax receipt', 'lease_agreement' => 'Lease agreement', 'borga_agreement' => 'Sharecropping agreement', 'trade_license' => 'Trade licence', 'other' => 'Other', 'photo' => 'Photo']],
        ],
    ],

    'examples' => [
        ['kind' => 'land_deed', 'title' => 'উত্তরের জমির দলিল', 'number' => '4567/2019'],
        ['kind' => 'trade_license', 'title' => 'ট্রেড লাইসেন্স ২০২৬', 'number' => 'TL-889'],
    ],

    'menu' => false,
];
