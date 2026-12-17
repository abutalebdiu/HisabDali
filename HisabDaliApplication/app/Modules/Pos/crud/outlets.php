<?php

// M14.04 Shops / branches (outlets, দোকান ও শাখা) of one business for the
// POS counter: which store the goods leave, the money account a cash bill
// goes to, the default price list and price kind (M14.03), the receipt
// paper and print template (M14.02), and which staff may sell there
// (pages /panel/outlets). Business panel, shop area. Batch 9 (MS5, R2).
// Generated with: php artisan hisab:crud outlets. Hand-added after
// generating (keep when regenerating): relations to Stock, Ledger and
// PriceLists models (not App\Models), staff per outlet on the outlet page
// (pos_outlet_staff), status active / closed instead of delete once the
// outlet has bills, the module:M14 gate on every route.

return [
    'model' => 'Outlet',
    'table' => 'pos_outlets',
    'route' => 'outlets',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M14.04',
    'permission' => 'commerce.pos.outlet',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'text', 'min' => 2, 'max' => 80, 'required' => true, 'searchable' => true],
        'address' => ['type' => 'text', 'max' => 200, 'list' => false],
        'phone' => ['type' => 'mobile', 'list' => false],
        'stock_location_id' => ['type' => 'relation', 'model' => 'StockLocation', 'table' => 'stock_locations', 'label' => 'name', 'required' => true],
        'payment_account_id' => ['type' => 'relation', 'model' => 'Account', 'table' => 'accounts', 'label' => 'name_bn', 'required' => true, 'list' => false],
        'price_list_id' => ['type' => 'relation', 'model' => 'PriceList', 'table' => 'price_lists', 'label' => 'name', 'list' => false],
        'price_kind' => ['type' => 'select', 'options' => ['retail', 'wholesale'], 'required' => true, 'default' => 'retail'],
        'receipt_paper' => ['type' => 'select', 'options' => ['thermal80', 'a5', 'a4'], 'required' => true, 'default' => 'thermal80', 'list' => false],
        'receipt_template_id' => ['type' => 'text', 'max' => 36, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'closed'], 'required' => true, 'default' => 'active'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'দোকান ও শাখা',
            'singular' => 'দোকান / শাখা',
            'fields' => [
                'name' => 'দোকান বা শাখার নাম',
                'address' => 'ঠিকানা',
                'phone' => 'ফোন',
                'stock_location_id' => 'কোন গুদাম থেকে মাল যাবে',
                'payment_account_id' => 'নগদ টাকা কোন হিসাবে',
                'price_list_id' => 'মূল দামের তালিকা',
                'price_kind' => 'সাধারণত কোন দাম',
                'receipt_paper' => 'রসিদের কাগজ',
                'receipt_template_id' => 'রসিদের নকশা',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'price_kind' => ['retail' => 'খুচরা', 'wholesale' => 'পাইকারি'],
                'receipt_paper' => ['thermal80' => '৮০ মিমি থার্মাল', 'a5' => 'A5', 'a4' => 'A4'],
                'status' => ['active' => 'চালু', 'closed' => 'বন্ধ'],
            ],
            'help' => [
                'price_list_id' => 'খালি রাখলে ব্যবসার মূল খুচরা বা পাইকারি তালিকা থেকে দাম বসবে',
                'receipt_template_id' => 'খালি রাখলে ব্যবসার মূল রসিদের নকশা',
            ],
        ],
        'en' => [
            'title' => 'Shops and branches',
            'singular' => 'Shop / branch',
            'fields' => [
                'name' => 'Shop or branch name',
                'address' => 'Address',
                'phone' => 'Phone',
                'stock_location_id' => 'Store the goods leave from',
                'payment_account_id' => 'Cash goes to',
                'price_list_id' => 'Main price list',
                'price_kind' => 'Usual price',
                'receipt_paper' => 'Receipt paper',
                'receipt_template_id' => 'Receipt design',
                'status' => 'Status',
            ],
            'options' => [
                'price_kind' => ['retail' => 'Retail', 'wholesale' => 'Wholesale'],
                'receipt_paper' => ['thermal80' => '80 mm thermal', 'a5' => 'A5', 'a4' => 'A4'],
                'status' => ['active' => 'Open', 'closed' => 'Closed'],
            ],
            'help' => [
                'price_list_id' => 'Leave empty to use the business\'s main retail or wholesale list',
                'receipt_template_id' => 'Leave empty for the business\'s main receipt design',
            ],
        ],
    ],
    'examples' => [
        ['name' => 'মূল দোকান', 'address' => 'বাজার রোড, সাভার', 'phone' => '01711000001', 'price_kind' => 'retail', 'receipt_paper' => 'thermal80', 'status' => 'active'],
        ['name' => 'হাটের শাখা', 'address' => '', 'phone' => '', 'price_kind' => 'wholesale', 'receipt_paper' => 'a5', 'status' => 'active'],
    ],

    'menu' => false, // PanelMenu links the POS pages only when M14 is on (wiring A.md)
];
