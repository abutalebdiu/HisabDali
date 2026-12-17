<?php

// M12.09 Delivery challan (চালান) of one business (Plan v4.3 M12.09; pages
// /panel/challans). Business panel, trade area.
// Generated with: php artisan hisab:crud challans. Hand-added after generating
// (keep when regenerating; do not run with --force): made from a posted sale
// (its item lines read through SalesBook) or from an M12.07 sales order; lines
// in challan_lines without prices; partial delivery (never more than the
// sale/order quantity minus earlier challans that are not cancelled); number
// DC- per business; prepared → delivered / cancelled; the receiver's signature
// or photo on the private disk; print through the M12.08 layout (doc type
// "challan", no prices). A challan never moves stock: the sale already did.

return [
    'model' => 'Challan',
    'table' => 'challans',
    'route' => 'challans',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.09',
    'permission' => 'core.sales.challan',
    'order_by' => ['challan_date' => 'desc'],

    'fields' => [
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'challan_date' => ['type' => 'date', 'required' => true],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name', 'form' => false],
        'delivered_to_name' => ['type' => 'text', 'max' => 100, 'required' => true, 'searchable' => true],
        'delivered_to_mobile' => ['type' => 'mobile', 'searchable' => true],
        'delivered_to_address' => ['type' => 'longtext', 'max' => 300, 'list' => false],
        'vehicle_note' => ['type' => 'text', 'max' => 150, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['prepared', 'delivered', 'cancelled'], 'required' => true, 'default' => 'prepared', 'form' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'চালান',
            'singular' => 'চালান',
            'fields' => [
                'number' => 'চালান নম্বর',
                'challan_date' => 'তারিখ',
                'party_id' => 'গ্রাহক',
                'delivered_to_name' => 'যাঁর কাছে পৌঁছাবে',
                'delivered_to_mobile' => 'মোবাইল',
                'delivered_to_address' => 'ঠিকানা',
                'vehicle_note' => 'গাড়ি ও চালক',
                'status' => 'অবস্থা',
                'notes' => 'নোট',
            ],
            'options' => [
                'status' => ['prepared' => 'তৈরি', 'delivered' => 'পৌঁছে গেছে', 'cancelled' => 'বাতিল'],
            ],
        ],
        'en' => [
            'title' => 'Delivery challans',
            'singular' => 'Delivery challan',
            'fields' => [
                'number' => 'Challan no.',
                'challan_date' => 'Date',
                'party_id' => 'Customer',
                'delivered_to_name' => 'Deliver to',
                'delivered_to_mobile' => 'Mobile',
                'delivered_to_address' => 'Address',
                'vehicle_note' => 'Vehicle and driver',
                'status' => 'Status',
                'notes' => 'Note',
            ],
            'options' => [
                'status' => ['prepared' => 'Prepared', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'],
            ],
        ],
    ],
    'examples' => [
        ['challan_date' => '2026-12-10', 'delivered_to_name' => 'রহিম স্টোর', 'delivered_to_mobile' => '01712345678', 'vehicle_note' => 'পিকআপ ঢাকা মেট্রো ন-১২'],
        ['challan_date' => '2026-12-11', 'delivered_to_name' => 'Karim Traders', 'delivered_to_mobile' => '01812345678', 'vehicle_note' => 'Van'],
    ],

    'menu' => false, // PanelMenu links "চালান" in the trade group (wiring B)
];
