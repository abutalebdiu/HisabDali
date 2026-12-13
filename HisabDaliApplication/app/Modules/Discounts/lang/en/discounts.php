<?php

// M12.05 Discount: words in English. Added by hand.
// msg.over_amount is MSG-M12.05-02 (key core.sales.discount.over_amount in the SRS); MSG-M12.05-01
// (core.sales.discount.over_role_limit) is sales.errors.discount_over_limit in the Sales module.

return [
    'title' => 'Discounts',
    'menu' => 'Discounts',
    'intro' => 'How much discount was given on sales in a period, by whom, and their discount limit. Discount lowers sales income; it is not a separate expense.',
    'from' => 'From',
    'to' => 'To',
    'person' => 'Given by',
    'all_people' => 'Everyone',
    'show' => 'Show',
    'system' => 'System',
    'sales_count' => 'Sales',
    'discounted_count' => 'Sales with discount',
    'discount_total' => 'Total discount',
    'discount_percent' => 'Discount as % of sales',
    'by_person' => 'Discount by person',
    'sales_list' => 'Sales with discount',
    'empty' => 'No sale had a discount in this period.',
    'limit' => 'Limit',
    'highest' => 'Highest on one sale',
    'over_limit' => 'Above today\'s limit',
    'percent' => ':value%',
    'cols' => [
        'number' => 'Number',
        'date' => 'Date',
        'party' => 'Buyer',
        'by' => 'Given by',
        'subtotal' => 'Before discount',
        'discount' => 'Discount',
        'percent' => '%',
        'sales' => 'Sales',
    ],
    'cash_buyer' => 'Cash buyer',
    'owner_role' => 'Owner',
    'owner_fixed' => ':limit% (always, cannot change)',
    'msg' => [
        'over_amount' => 'The discount cannot be more than the price',
        'server_computed' => 'The total discount is worked out by the server; do not send it.',
    ],
];
