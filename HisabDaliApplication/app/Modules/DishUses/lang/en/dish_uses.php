<?php

/** Raw material used by recipe (M82.03). Added by hand (batch 46). */
return [
    'title' => 'Raw material by recipe',
    'intro' => 'When food is sold, its raw material leaves the stock by the recipe. What could not leave it stands here. A bill is never held up by this.',
    'waits' => ['title' => 'Not in the stock, but sold', 'none' => 'Nothing is waiting.', 'help' => 'If market buying is still to be written, write it first, then press "Take it out now".', 'sales' => 'In :n bills, since :day', 'have' => ':qty in the stock'],
    'why' => ['stock' => 'There was not enough in the stock', 'lot' => 'The end date or the lot does not fit', 'books' => 'The books of that day are closed', 'recipe' => 'A unit in the recipe has changed. Write that quantity again in the recipe'],
    'cut' => ['button' => 'Take it out now', 'button_all' => 'Take all out now', 'all' => 'All raw material is out of the stock.', 'some' => 'What the stock had is taken out. :n lines still wait.', 'none' => 'There is still not enough in the stock, so nothing was taken out.'],
    'leave' => 'Leave it out', 'leave_help' => '"Leave it out" takes the thing off this list; nothing is written in the stock or the costs. Use it when that buying was written as a cost directly.', 'left' => 'Taken off the list.',
    'market' => 'Write market buying',
    'without' => ['title' => 'Sold without a recipe', 'none' => 'All that was sold in the last month has a recipe.', 'help' => 'These :n dishes were sold in the last month and have no recipe. So their raw material did not leave the stock.', 'sold' => ':n plates or pieces'],
    'setting' => ['title' => 'Raw material goes with a sale', 'on_help' => 'This is on now. For a dish without a recipe nothing goes down.', 'off_help' => 'This is off now. Food is sold and the raw material in the stock stays as it is.', 'off_now' => 'Taking out raw material with a sale is off now.', 'turn_off' => 'Turn off', 'turn_on' => 'Turn on', 'is_on' => 'From now on raw material goes down with a sale.', 'is_off' => 'From now on raw material does not go down with a sale.'],
    'returns' => 'When a bill is taken back, its raw material comes back to the stock. When food is given back it does not, because it was cooked.',
    'for_sale' => 'Sale :number',
    'reason_sale' => 'Sale :number was taken back',
    'reason_voucher' => ':number was taken back',
    'reason_waste' => 'Food thrown away, taken back: :reason',
    'errors' => [
        'stock_line' => 'Item, store and quantity are needed',
        'from_sale' => 'This raw material went out with a sale. Take back the sale and it comes back by itself.',
    ],
    'audit' => ['left' => 'Raw material waiting by recipe was left out', 'on' => 'Taking out raw material with a sale was turned on', 'off' => 'Taking out raw material with a sale was turned off'],
];
