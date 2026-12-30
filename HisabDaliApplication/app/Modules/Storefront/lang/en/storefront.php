<?php

// M16.01 The shop's pages for visitors: words of the front page, the page of a seller's product and the bag. Added by hand (batch 12, 13).

return [
    'home' => [
        'banners' => 'Banners',
        'new' => 'New arrivals',
        'new_text' => 'The products sellers added last',
        'empty_title' => 'There are no products in the shop now',
        'empty_text' => 'Products show here as soon as sellers add them. If you have something to sell, you can start too.',
        'far_title' => 'No products reach :district now',
        'far_text' => 'Choose another district, or see all products together.',
        'see_all' => 'See all products',
        'sell' => 'Start selling',
    ],
    'none_in_category' => 'There are no products in this category now.',
    'scope_near' => 'In the seller\'s own area',
    'from' => 'from :price',
    'choose_row' => 'Choose one',
    'min_order_short' => 'At least :qty',

    'listing' => [
        'rows' => 'Which one',
        'photo' => ':name, photo :no',
        'stock_out' => 'Out of stock',
        'min' => 'At least :qty',
        'step' => 'In steps of :qty',
        'max' => 'At most :qty at a time',
        'wholesale' => 'Buy more, pay less',
        'tier' => 'From :qty',
        'tier_price' => ':price per :unit',
        'returns' => 'Returns',
        'return_always' => 'If the product is wrong or damaged, you can ask for a return within :days days of getting it.',
        'weight' => 'Weight',
        'weight_value' => ':weight kg',
        'sold' => 'Sold :count times so far',
        'none_left' => 'This product cannot be bought now.',
    ],

    // M16.06 The buyer's area.
    'area' => [
        'all' => 'All districts',
        'any_upazila' => 'All upazilas',
        'saved' => 'Now showing products that reach :place.',
        'cleared' => 'Showing products from all districts.',
        'shown' => 'Showing products that reach :place.',
        'not_here' => 'Does not reach your area',
        'not_reaching' => 'This product does not reach your area.',
        'try_other' => 'Look for the same product from a seller in your area.',
        'hidden' => ':count products do not reach your area (:place), so they are not shown.',
        'greyed' => 'Showing all products. :count of them do not reach your area (:place); those are grey.',
        'show_all' => 'Show all',
        'only_mine' => 'Only what reaches my area',
    ],

    // M16.02 The union under an upazila (batch 50).
    'union' => [
        'label' => 'Union or pourashava',
        'any' => 'All unions',
        'none' => 'Leave empty if you like',
        'after_save' => 'If you choose another upazila, its unions come after you save.',
        'after_upazila' => 'Choose an upazila and press ":button" to pick one of its unions too.',
        'only' => 'Only products of sellers in :union are shown (:count).',
        'nothing' => 'No seller in :union has anything like this now.',
        'whole' => 'See the whole of :upazila upazila (:count)',
    ],

    // M16.02 Filters and orders of the list.
    'filter' => [
        'on' => 'On',
        'from_district' => 'Seller\'s district',
        'from_upazila' => 'Seller\'s upazila',
        'from_union' => 'Union of the seller',
        'kind' => 'Kind of seller',
        'near' => 'Nearest first',
    ],

    // M16.03 The goods themselves.
    'facts' => [
        'harvested' => 'Harvested :date (:days days ago)',
        'harvested_yesterday' => 'Harvested yesterday (:date)',
        'harvested_today' => 'Harvested today',
        'expires' => 'Best before :date',
        'left' => 'Only :qty left',
    ],
    'ways' => [
        'title' => 'How you get it',
        'send' => 'Delivered',
        'send_to' => 'Delivery to :place',
        'not_sent' => 'This product is not sent; you collect it from the seller.',
        'free_from' => 'Delivery is free when you buy :amount or more from this seller.',
        'pickup' => 'Collect it yourself',
        'no_charge' => 'No charge',
        'ready_hours' => 'The seller may need up to :count hours to get it ready.',
        'ready_days' => 'The seller may need up to :count days to get it ready.',
    ],

    'bag' => [
        'no_way' => 'This seller cannot get these goods to your district. Choose another district or take them out.',
        'choose' => 'Choose which one you want first.',
        'stock_out' => 'This product is out of stock.',
        'stock_less' => 'There is not that much; you can take up to :qty now.',
        'min' => 'You must take at least :qty.',
        'max' => 'You can take at most :qty at a time.',
        'step' => 'Take it in steps of :qty.',
        'price' => 'This product has no price now.',
        'wholesale' => 'Wholesale price',
        'gone' => ':count products are no longer sold, so they were taken out of your bag.',
        'problems' => 'The quantity of :count products needs a change.',
    ],
];
