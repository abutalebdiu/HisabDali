<?php

// M15.01 Seller verification and M24.05 seller approval: one application
// per business (farmer or person: the short NID step; shop, supplier,
// factory: papers and a trade licence too). The seller fills it in at
// /panel/seller; this definition made the admin queue /admin/sellers.
// Generated with: php artisan hisab:crud sellers. Hand-added after
// generating (keep when regenerating): the encrypted columns (name, NID,
// mobile, address), consent, decision fields; no add, edit or delete by
// the admin; decisions with a reason, papers, step-up reveal.

return [
    'model' => 'SellerProfile',
    'table' => 'seller_profiles',
    'route' => 'sellers',
    'area' => 'admin',
    'module' => 'M24.05',
    'permission' => 'admin.seller',
    'order_by' => ['submitted_at' => 'asc'],

    'fields' => [
        'application_no' => ['type' => 'text', 'max' => 20, 'required' => true, 'unique' => true, 'searchable' => true, 'editable' => false],
        'business_id' => ['type' => 'relation', 'model' => 'Business', 'table' => 'businesses', 'required' => true, 'editable' => false],
        'seller_kind' => ['type' => 'select', 'options' => ['farmer', 'person', 'shop', 'supplier', 'factory'], 'required' => true, 'default' => 'shop'],
        'status' => ['type' => 'select', 'options' => ['draft', 'submitted', 'more_info', 'approved', 'rejected', 'suspended'], 'required' => true, 'default' => 'draft', 'form' => false],
        'submitted_at' => ['type' => 'plan_date', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বিক্রেতা যাচাই',
            'singular' => 'বিক্রেতার আবেদন',
            'fields' => ['application_no' => 'আবেদন নম্বর', 'business_id' => 'ব্যবসা', 'seller_kind' => 'কেমন বিক্রেতা', 'status' => 'অবস্থা', 'submitted_at' => 'জমা দেওয়ার তারিখ'],
            'options' => [
                'seller_kind' => ['farmer' => 'কৃষক', 'person' => 'ব্যক্তি', 'shop' => 'দোকান', 'supplier' => 'সাপ্লায়ার বা ডিলার', 'factory' => 'কারখানা'],
                'status' => ['draft' => 'খসড়া', 'submitted' => 'যাচাইয়ের অপেক্ষায়', 'more_info' => 'আরও তথ্য লাগবে', 'approved' => 'যাচাই হয়েছে', 'rejected' => 'গ্রহণ হয়নি', 'suspended' => 'সাময়িক বন্ধ'],
            ],
        ],
        'en' => [
            'title' => 'Seller verification',
            'singular' => 'Seller application',
            'fields' => ['application_no' => 'Application no.', 'business_id' => 'Business', 'seller_kind' => 'Kind of seller', 'status' => 'Status', 'submitted_at' => 'Sent on'],
            'options' => [
                'seller_kind' => ['farmer' => 'Farmer', 'person' => 'Person', 'shop' => 'Shop', 'supplier' => 'Supplier or dealer', 'factory' => 'Factory'],
                'status' => ['draft' => 'Draft', 'submitted' => 'Waiting for review', 'more_info' => 'More details needed', 'approved' => 'Verified', 'rejected' => 'Not accepted', 'suspended' => 'Suspended'],
            ],
        ],
    ],

    'examples' => [
        ['seller_kind' => 'farmer'],
        ['seller_kind' => 'shop'],
    ],

    'menu' => false, // AdminMenu links it with its own permission (shared.md)
];
