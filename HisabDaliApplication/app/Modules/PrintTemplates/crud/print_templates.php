<?php

// M12.08 Print templates and letterhead (প্রিন্ট টেমপ্লেট ও প্যাড) of one
// business: which paper, language, logo, address, phone, TIN/BIN, header,
// footer and signature lines a printed invoice, memo, receipt, quotation,
// challan or tax invoice uses (pages /panel/print-templates). Business
// panel, settings area.
// Generated with: php artisan hisab:crud print_templates. Hand-added after
// generating (keep when regenerating): logo upload (private disk, drawn
// inline so a shared signed link shows it too; size and type limits in
// PrintTemplateSettings), one default per doc type (saving a default clears
// the old one), a preview page, PrintLayout (contract 1 of batch 9: what
// every print page reads), the sheet layout print_templates::layouts.sheet,
// switch off instead of delete when the template is a default.

return [
    'model' => 'PrintTemplate',
    'table' => 'print_templates',
    'route' => 'print_templates',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.08',
    'permission' => 'core.business.print_template',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'doc_type' => ['type' => 'select', 'options' => ['all', 'invoice', 'memo', 'receipt', 'quotation', 'challan', 'tax_invoice'], 'required' => true, 'default' => 'all'],
        'paper' => ['type' => 'select', 'options' => ['a4', 'a5', 'thermal80'], 'required' => true, 'default' => 'a4'],
        'language' => ['type' => 'select', 'options' => ['bn', 'en'], 'required' => true, 'default' => 'bn'],
        'business_name' => ['type' => 'text', 'max' => 120, 'list' => false],
        'address' => ['type' => 'text', 'max' => 200, 'list' => false],
        'phone' => ['type' => 'text', 'max' => 40, 'list' => false],
        'tin' => ['type' => 'text', 'max' => 20, 'list' => false],
        'bin' => ['type' => 'text', 'max' => 20, 'list' => false],
        'header_text' => ['type' => 'longtext', 'max' => 300, 'list' => false],
        'footer_text' => ['type' => 'longtext', 'max' => 300, 'list' => false],
        'signature_labels' => ['type' => 'longtext', 'max' => 200, 'list' => false],
        'show_logo' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'show_signature' => ['type' => 'boolean', 'default' => true, 'list' => false],
        'is_default' => ['type' => 'boolean', 'default' => false],
        'active' => ['type' => 'boolean', 'default' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'প্রিন্ট টেমপ্লেট',
            'singular' => 'প্রিন্ট টেমপ্লেট',
            'fields' => [
                'name' => 'টেমপ্লেটের নাম',
                'doc_type' => 'কোন কাগজের জন্য',
                'paper' => 'কাগজের মাপ',
                'language' => 'ভাষা',
                'business_name' => 'প্যাডে ব্যবসার নাম',
                'address' => 'ঠিকানা',
                'phone' => 'ফোন',
                'tin' => 'টিআইএন (TIN)',
                'bin' => 'বিআইএন (BIN)',
                'header_text' => 'উপরের লেখা',
                'footer_text' => 'নিচের লেখা',
                'signature_labels' => 'সইয়ের ঘর (প্রতি লাইনে একটি)',
                'show_logo' => 'লোগো দেখাবে',
                'show_signature' => 'সইয়ের ঘর দেখাবে',
                'is_default' => 'এই কাগজের মূল টেমপ্লেট',
                'active' => 'চালু',
            ],
            'options' => [
                'doc_type' => ['all' => 'সব কাগজ', 'invoice' => 'ইনভয়েস', 'memo' => 'মেমো', 'receipt' => 'রসিদ', 'quotation' => 'কোটেশন', 'challan' => 'চালান', 'tax_invoice' => 'ট্যাক্স ইনভয়েস (মূসক)'],
                'paper' => ['a4' => 'A4', 'a5' => 'A5', 'thermal80' => '৮০ মিমি রসিদ (থার্মাল)'],
                'language' => ['bn' => 'বাংলা', 'en' => 'ইংরেজি'],
            ],
            'help' => [
                'business_name' => 'খালি রাখলে ব্যবসার নিজের নাম বসবে।',
                'address' => 'খালি রাখলে ব্যবসার প্রোফাইলের ঠিকানা বসবে।',
                'signature_labels' => 'যেমন: গ্রহীতার সই, বিক্রেতার সই',
                'is_default' => 'এই ধরনের কাগজ প্রিন্ট করলে এটিই আগে আসবে।',
            ],
        ],
        'en' => [
            'title' => 'Print templates',
            'singular' => 'Print template',
            'fields' => [
                'name' => 'Template name',
                'doc_type' => 'For which document',
                'paper' => 'Paper size',
                'language' => 'Language',
                'business_name' => 'Business name on the pad',
                'address' => 'Address',
                'phone' => 'Phone',
                'tin' => 'TIN',
                'bin' => 'BIN',
                'header_text' => 'Header text',
                'footer_text' => 'Footer text',
                'signature_labels' => 'Signature lines (one per line)',
                'show_logo' => 'Show logo',
                'show_signature' => 'Show signature lines',
                'is_default' => 'Default for this document',
                'active' => 'Active',
            ],
            'options' => [
                'doc_type' => ['all' => 'All documents', 'invoice' => 'Invoice', 'memo' => 'Memo', 'receipt' => 'Receipt', 'quotation' => 'Quotation', 'challan' => 'Challan', 'tax_invoice' => 'Tax invoice (VAT)'],
                'paper' => ['a4' => 'A4', 'a5' => 'A5', 'thermal80' => '80 mm receipt (thermal)'],
                'language' => ['bn' => 'Bangla', 'en' => 'English'],
            ],
            'help' => [
                'business_name' => 'Leave empty to use the business\'s own name.',
                'address' => 'Leave empty to use the address in the business profile.',
                'signature_labels' => 'For example: Receiver\'s signature, Seller\'s signature',
                'is_default' => 'Printing this kind of document picks this template first.',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'দোকানের প্যাড', 'doc_type' => 'all', 'paper' => 'a4', 'language' => 'bn', 'address' => 'বাজার রোড, সদর', 'phone' => '01711000000', 'tin' => '123456789012', 'footer_text' => 'কেনার জন্য ধন্যবাদ', 'signature_labels' => "গ্রহীতার সই\nবিক্রেতার সই"],
        ['name' => 'Receipt 80mm', 'doc_type' => 'memo', 'paper' => 'thermal80', 'language' => 'en', 'phone' => '01811000000', 'footer_text' => 'Thank you'],
    ],

    'menu' => false, // PanelMenu links "প্রিন্ট টেমপ্লেট" in the settings group (wiring C)
];
