<?php

/** What is out of date and what soon will be, in a feed shop (M60.04). Written by hand (batch 37). */
return [
    'title' => 'Soon out of date',
    'which' => 'Which ones',
    'tabs' => ['over' => 'Out of date', 'within' => 'Within :n days'],
    'none' => 'Nothing in the shop goes out of date in this time.',
    'none_over' => 'There is nothing out of date in the shop.',
    'over_help' => 'Keep these apart. Medicine, vaccines and vitamins are no longer sold from these lots. Give them back to the company, or write that they were thrown away.',
    'law' => 'Drugs and Cosmetics Act 2023, section 40: medicine that is out of date may not be sold, or kept or shown for sale. Medicine for animals counts too (source: bdlaws.minlaw.gov.bd). Please ask a lawyer or the office what the rule means for you.',
    'other_goods' => 'Other goods',
    'paid' => 'Bought for :sum',
    'give_back' => 'Back to the company',
    'this_lot' => 'It goes back from lot :no. This lot holds :qty.',
    'in_days' => ':n days left',
    'ended' => 'Ended :n days ago',
    'last_day' => 'Today is the last day',
    'total' => 'Total',
    'away' => ['title' => 'Thrown away', 'why' => 'Out of date', 'help' => 'The stock goes down by what you write, and what it cost becomes the cost of spoilt goods. A mistake can be taken back on the next page.', 'done' => ':item, lot :lot: :qty taken off.'],
    'fields' => ['store_id' => 'From which place', 'qty' => 'How much', 'reason' => 'Why', 'done_on' => 'Which day'],
    'days' => [
        'title' => 'How long before to tell me', 'help' => 'So many days before the day on the packet you get a word in the app. With 0 there is none for that kind. For one product with days of its own, write them on the page of that product.',
        'again' => 'Once more before the end, how many days before', 'saved' => 'The days are saved.',
    ],
    'knowingly' => ['said' => 'Sold knowingly, out of date: :why', 'tick' => 'Sold knowingly', 'note' => 'Why you sell it', 'example' => 'Such as: the buyer knows and pays less'],
    'notice' => [
        'title' => 'Please look at the expiry of goods', 'soon' => 'Lots that will soon be out of date: :n.', 'over' => 'Lots that are out of date: :n.',
        'sold_title' => 'Goods that are out of date were sold', 'sold' => ':item, lot :lot: a sale was written after its last day. Please look at the bill and tell the buyer if needed.',
    ],
    'errors' => [
        'never' => ':item: what is in the shop went out of date on :date (lot :lot). Medicine, vaccines or vitamins that are out of date cannot be sold. Please keep them apart.',
        'never_left' => ':item: :left is still good. The rest went out of date on :date (lot :lot) and cannot be sold.',
        'ask' => ':item: what is in the shop went out of date on :date (lot :lot). To sell it all the same, tick "Sold knowingly" on the sale form and write why.',
        'ask_left' => ':item: :left is still good. The rest went out of date on :date (lot :lot). To sell it all the same, tick "Sold knowingly" on the sale form and write why.',
        'not_yours' => ':item: selling goods that are out of date knowingly needs the right to correct the stock. Please ask the owner.',
    ],
    'columns' => ['expiry' => 'Out of date on', 'days' => 'Days left', 'name' => 'Name', 'kind' => 'What it is', 'company' => 'Company', 'lot' => 'Lot', 'left' => 'Left', 'cost' => 'Bought for', 'supplier' => 'Bought from', 'source' => 'Came from'],
    // Batch 45 (M78): what a vet clinic reads instead.
    'clinic' => ['none_over' => 'There is nothing out of date in the clinic.', 'none' => 'Nothing in the clinic goes out of date in this time.', 'errors' => [
        'never' => ':item: what is in the clinic went out of date on :date (lot :lot). Medicine, vaccines or vitamins that are out of date cannot be sold, not on the bill of a visit either. Please keep them apart.',
        'ask' => ':item: what is in the clinic went out of date on :date (lot :lot). To sell it all the same, tick "Sold knowingly" on the sale form and write why.',
    ]],
    // Batch 46 (M83): what a pharmacy reads instead.
    'pharmacy' => [
        'columns' => ['name' => 'Medicine', 'lot' => 'Batch'],
        'law' => 'Drugs and Cosmetics Act 2023, section 40: medicine that is out of date may not be sold, kept for sale or shown (source: bdlaws.minlaw.gov.bd, looked up on 26 December 2026). Ask a lawyer or the office what the rule means for you.',
        'over_help' => 'Keep these apart. Nothing more is sold out of these batches. Press "Give back" if that is agreed with the company, else write that they were thrown away.',
        'none_over' => 'There is no medicine in the shop that is out of date.', 'none' => 'No medicine goes out of date in this time.', 'give_back' => 'Return on its purchase',
        'errors' => ['never' => ':item: what is in the shop went out of date on :date (batch :lot). Medicine that is out of date cannot be sold. Keep it apart.', 'never_left' => ':item: :left is still good. The rest went out of date on :date (batch :lot) and cannot be sold.'],
    ],
    'audit' => ['days' => 'The days before the end at which a word comes were changed'],
];
