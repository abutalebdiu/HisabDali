<?php

// M14.05 Shifts / daily closing (দিনের হিসাব মেলানো) of one outlet's cash
// drawer (pages /panel/pos_shifts). Batch 10 (MS5, R2). Business panel,
// shop area. Generated with: php artisan hisab:crud pos_shifts (by
// php /tmp/w/gen.php in the build box). Hand-added after generating (keep
// when regenerating): a shift is opened and closed through PosShifts, never
// edited or deleted; money kept in paisa; expected cash worked out from the
// books of the outlet's cash account; the difference posted through
// CashCounts (M13.02) and the hand-over through an account_transfer voucher;
// closing sheet to print; reopening with its own permission and a reason.

return [
    'model' => 'PosShift',
    'table' => 'pos_shifts',
    'route' => 'pos_shifts',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M14.05',
    'permission' => 'commerce.pos.shift',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'pos_outlet_id' => ['type' => 'relation', 'model' => 'Outlet', 'table' => 'pos_outlets', 'label' => 'name', 'required' => true, 'editable' => false],
        'opening_cash' => ['type' => 'money_or_zero', 'required' => true, 'editable' => false],
        'counted_cash' => ['type' => 'money_or_zero', 'editable' => false],
        'reason' => ['type' => 'text', 'min' => 10, 'max' => 250, 'searchable' => true],
        'status' => ['type' => 'select', 'options' => ['open', 'closed'], 'form' => false, 'default' => 'open'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'দিনের ক্যাশ মেলানো',
            'singular' => 'শিফট',
            'fields' => ['pos_outlet_id' => 'দোকান / শাখা', 'opening_cash' => 'শুরুর নগদ', 'counted_cash' => 'গুনে পাওয়া নগদ', 'reason' => 'কারণ', 'status' => 'অবস্থা'],
            'options' => ['status' => ['open' => 'চলছে', 'closed' => 'বন্ধ হয়েছে']],
        ],
        'en' => [
            'title' => 'Daily closing',
            'singular' => 'Shift',
            'fields' => ['pos_outlet_id' => 'Shop / branch', 'opening_cash' => 'Opening cash', 'counted_cash' => 'Cash counted', 'reason' => 'Reason', 'status' => 'Status'],
            'options' => ['status' => ['open' => 'Open', 'closed' => 'Closed']],
        ],
    ],

    'examples' => [
        ['opening_cash' => '1000', 'counted_cash' => '14450', 'reason' => 'চা-নাস্তার খরচ লেখা হয়নি', 'status' => 'closed'],
        ['opening_cash' => '1500', 'counted_cash' => null, 'reason' => null, 'status' => 'open'],
    ],

    'menu' => false, // PanelMenu links the POS pages only when M14 is on (shared.md, batch 10)
];
