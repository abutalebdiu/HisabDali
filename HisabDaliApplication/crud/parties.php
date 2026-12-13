<?php

// M10.01 Parties and dues (SRS R1 Part 3b M07.01, Part 4a M10.01, M10.04).
// Business panel. Written by hand in the hisab:crud layout (artisan was not
// available where it was built); do not run "hisab:crud parties --force".
// Hand parts: roles in party_roles (several per person, offered by module),
// the earlier balance on the party row (BN-09), totals and due filters,
// archive and restore, Owner-only delete.

return [
    'model' => 'Party',
    'table' => 'parties',
    'route' => 'parties',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'core.party.party',
    'module' => 'M10.01',
    'per_page' => 20,
    'order_by' => ['name' => 'asc'],

    'fields' => [
        'name' => ['type' => 'name', 'required' => true, 'searchable' => true],
        'mobile' => ['type' => 'mobile', 'unique' => true, 'searchable' => true],
        'village' => ['type' => 'text', 'max' => 100],
        'trade_name' => ['type' => 'text', 'max' => 100],
        'address' => ['type' => 'text', 'max' => 250, 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'opening_side' => ['type' => 'select', 'options' => ['receive', 'pay'], 'editable' => false],
        'opening_amount' => ['type' => 'money_or_zero', 'editable' => false],
        'opening_date' => ['type' => 'date', 'editable' => false],
        'opening_note' => ['type' => 'text', 'max' => 200, 'editable' => false, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['active', 'archived'], 'form' => false, 'default' => 'active'],
    ],

    // Labels live in lang/bn/parties.php and lang/en/parties.php.
    'menu' => false, // the panel menu (PanelMenu) already lists it
];
