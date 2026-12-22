<?php

// M26.10 Import from Excel or CSV (SRS R1 Part 7 §7.10): items with opening
// stock, parties with old dues, or account opening balances, brought in from
// a .csv or .xlsx file. Business panel /panel/imports.
// Generated with: php artisan hisab:crud imports (through the owner's
// generator script), then hand-edited: upload instead of a form (the file
// is read with App\Modules\Imports\Support\SheetReader, never executed),
// column matching, a preview of every row with its result, confirm with
// the preview token (all rows or none, one transaction), the batch record
// with the ids it made, undo within the configured days, template
// download (CSV and .xlsx with Bangla headers). No edit and no delete.
// Do not run "hisab:crud imports --force".

return [
    'model' => 'Import',
    'table' => 'imports',
    'route' => 'imports',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M26.10',
    'permission' => 'core.security.import',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'required' => true, 'options' => ['items_opening_stock', 'parties_opening_dues', 'account_opening_balances', 'listings']],
        'original_name' => ['type' => 'text', 'max' => 200, 'form' => false, 'searchable' => true],
        'opening_date' => ['type' => 'date', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['uploaded', 'previewed', 'done', 'undone'], 'form' => false],
        'row_count' => ['type' => 'integer', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'Excel বা CSV থেকে আনা',
            'singular' => 'আনা',
            'fields' => ['kind' => 'কী আনবেন', 'original_name' => 'ফাইল', 'opening_date' => 'শুরুর হিসাবের তারিখ', 'status' => 'অবস্থা', 'row_count' => 'সারি'],
            'options' => [
                'kind' => ['items_opening_stock' => 'পণ্য ও শুরুর মজুদ', 'parties_opening_dues' => 'পার্টি ও পুরনো বাকি', 'account_opening_balances' => 'হিসাবের শুরুর ব্যালেন্স', 'listings' => 'অনলাইনের পণ্য'],
                'status' => ['uploaded' => 'কলাম মেলানো বাকি', 'previewed' => 'দেখে নেওয়া হয়েছে', 'done' => 'আনা হয়েছে', 'undone' => 'ফেরত নেওয়া হয়েছে'],
            ],
        ],
        'en' => [
            'title' => 'Import from Excel or CSV',
            'singular' => 'Import',
            'fields' => ['kind' => 'What to import', 'original_name' => 'File', 'opening_date' => 'Opening date', 'status' => 'Status', 'row_count' => 'Rows'],
            'options' => [
                'kind' => ['items_opening_stock' => 'Items and opening stock', 'parties_opening_dues' => 'Parties and old dues', 'account_opening_balances' => 'Account opening balances', 'listings' => 'Online products'],
                'status' => ['uploaded' => 'Columns to match', 'previewed' => 'Previewed', 'done' => 'Imported', 'undone' => 'Undone'],
            ],
        ],
    ],

    'examples' => [
        ['kind' => 'items_opening_stock', 'original_name' => 'মালের-তালিকা.csv', 'opening_date' => '2026-11-30', 'status' => 'done', 'row_count' => 42],
        ['kind' => 'parties_opening_dues', 'original_name' => 'বাকির-খাতা.xlsx', 'opening_date' => '2026-11-30', 'status' => 'previewed', 'row_count' => 18],
    ],

    'menu' => false,
];
