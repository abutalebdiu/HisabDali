<?php

// M04.02 / M09.01 Products and stock (SRS R1 Part 2a M04.02, M04.03; Part 3a M09.01).
// Business panel. Written by hand in the hisab:crud layout (artisan was not
// available where it was built); do not run "hisab:crud items --force".
// Hand parts: three kinds (goods, input, service), the pack unit with its
// guard ranges, stock state and value, the opening stock on the item row
// (BN-11), same-name and same-code checks, archive and restore (no delete).

return [
    'model' => 'Item',
    'table' => 'items',
    'route' => 'items',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'core.inventory.item',
    'module' => 'M09.01',
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'item_type' => ['type' => 'select', 'options' => ['goods', 'input', 'service'], 'required' => true, 'default' => 'goods'],
        'name' => ['type' => 'text', 'min' => 1, 'max' => 120, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'category_id' => ['type' => 'relation', 'model' => 'ProductCategory', 'table' => 'product_categories', 'required' => true],
        'code' => ['type' => 'text', 'max' => 40, 'unique' => true, 'searchable' => true],
        'base_unit_id' => ['type' => 'relation', 'model' => 'Unit', 'table' => 'units', 'required' => true],
        'pack_unit_id' => ['type' => 'relation', 'model' => 'Unit', 'table' => 'units'],
        'pack_factor' => ['type' => 'quantity'],
        'buy_price' => ['type' => 'money_or_zero'],
        'sell_price' => ['type' => 'money_or_zero'],
        'track_stock' => ['type' => 'boolean', 'default' => true],
        'low_stock_qty' => ['type' => 'quantity'],
        'registration_no' => ['type' => 'text', 'max' => 60, 'list' => false],
        'opening_qty' => ['type' => 'quantity', 'editable' => false],
        'opening_rate' => ['type' => 'rate', 'editable' => false],
        'opening_date' => ['type' => 'date', 'editable' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    // Labels live in this module: lang/bn/items.php and lang/en/items.php.
    'menu' => false, // the panel menu (PanelMenu) links the business type's stock menu here
];
