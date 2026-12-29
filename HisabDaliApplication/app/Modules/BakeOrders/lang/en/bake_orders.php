<?php

// M67.03 Orders for events at a bakery, in English. Started from "php artisan hisab:crud bake_orders", then hand-edited (batch 40).

return [
    'title' => 'Orders for events', 'singular' => 'Order', 'add' => 'New order', 'save' => 'Save the order', 'change' => 'Change the day or words', 'report' => 'Sums of orders for events', 'total' => 'Total',
    'nav' => ['orders' => 'Orders', 'to_make' => 'What to make', 'report' => 'Sums'],
    'tabs' => ['open' => 'To hand over', 'done' => 'Handed over', 'off' => 'Called off'],
    'states' => ['new' => 'Not handed over', 'part' => 'Part handed over', 'done' => 'All handed over', 'ended' => 'Rest called off', 'cancelled' => 'Called off'],
    'spans' => ['today' => 'Today', 'tomorrow' => 'Tomorrow', 'week' => 'Seven days'],
    'fields' => [
        'party_name' => 'Name', 'party_mobile' => 'Mobile', 'party_id' => 'A customer you have', 'occasion' => 'Occasion', 'needed_on' => 'Needed on', 'needed_at' => 'At what time', 'given_how' => 'How it is handed over', 'place' => 'Where to take it', 'carry' => 'Cost of taking it there',
        'cake_words' => 'Words on the cake', 'packing' => 'How to pack', 'good' => 'Good', 'qty' => 'How much', 'rate' => 'Price', 'discount_value' => 'Discount', 'discount_type' => 'Discount in', 'advance' => 'Paid now', 'paid' => 'Paid', 'paid_now' => 'Paid now',
        'account_id' => 'Where', 'note' => 'Anything else', 'day' => 'Handed over on', 'word' => 'Why', 'back' => 'Given back', 'keep' => 'Kept', 'override_reason' => 'Over the credit limit, why', 'form_key' => 'Form', 'lines' => 'Goods',
    ],
    'options' => [
        'occasion' => ['wedding' => 'Wedding', 'holud' => 'Gaye holud', 'birthday' => 'Birthday', 'milad' => 'Milad', 'office' => 'Office', 'other' => 'Other'],
        'given_how' => ['fetch' => 'Fetched from the shop', 'take' => 'Taken to the customer'],
        'discount_type' => ['percent' => 'Percent', 'amount' => 'Taka'],
    ],
    'parts' => ['who' => 'Who orders', 'when' => 'When and where', 'goods' => 'What and how much', 'money' => 'Money', 'papers' => 'Money and memos'],
    'help' => [
        'place' => 'Area or house. It is kept secret.', 'carry' => 'It is added to the order.', 'packing' => 'Such as: 40 boxes of 1 kilo', 'goods' => 'Write how much only beside the goods that are needed.', 'limit' => 'You may give at most :n% off.', 'note' => 'It is printed on the paper.',
        'change' => 'Goods and prices stay as agreed. When more is needed write another order; when less, hand over less and call off the rest.', 'keep' => 'When it was agreed so, it is written as an income. With nothing written the money stays for the customer.', 'owed' => 'What is left stays owed by the customer.',
    ],
    'sums' => ['total' => 'Total', 'paid' => 'Paid', 'due' => 'Left', 'over' => 'Customer gets back'],
    'columns' => ['number' => 'Order', 'customer' => 'Customer', 'occasion' => 'Occasion', 'day' => 'When', 'state' => 'State', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Left', 'good' => 'Good', 'qty' => 'Needed', 'orders' => 'Orders', 'have' => 'In the shop', 'month' => 'Month'],
    'late' => 'Past its day', 'soon' => 'Soon', 'have' => ':n there', 'line' => 'Ordered :n, handed over :given', 'more' => 'Goods not on this list', 'discount_in' => 'Discount already taken off: :sum',
    'none' => 'No order yet. When an order for a wedding, a birthday or a milad comes, write it here: when it is needed, what, how much is paid ahead.', 'none_here' => 'No order here.', 'no_goods' => 'First put what you make on the list.', 'to_goods' => 'List of goods',
    'first_at' => 'the first at :hour', 'of_orders' => ':n orders', 'nothing_to_make' => 'No order for these days.', 'materials' => 'Needed by the recipes', 'materials_help' => 'For all orders above, together.', 'no_recipe' => 'No recipe written: :goods', 'today_needs' => 'Orders need today: :goods.',
    'hand' => ['title' => 'Hand over', 'intro' => 'Write as much as you hand over. A memo is made and what was paid ahead is taken off.', 'left' => ':n left', 'carry' => ':name :sum goes on this memo.', 'paid_before' => '(paid before: :sum)', 'save' => 'Handed over'],
    'money' => ['take' => 'Take money'],
    'off' => ['title' => 'Call off the order', 'title_rest' => 'Call off the rest', 'save' => 'Call off', 'money' => 'Money of the customer', 'there' => 'The customer has :sum with you.', 'why' => 'Called off because: :word', 'rest' => 'The rest was called off on :day: :word', 'resume' => 'The rest is wanted again'],
    'rows' => ['taken' => 'Money taken', 'back' => 'Money given back', 'kept' => 'Money kept'],
    'papers' => ['back' => 'Order :number called off, money given back', 'kept' => 'Order :number called off, money kept', 'kept_line' => 'Money kept of an order that was called off', 'bill' => 'Memo', 'came_back' => ':sum came back'],
    'print' => ['slip' => 'Paper for the customer', 'kitchen' => 'Paper for the kitchen', 'left' => 'To make', 'vat' => 'VAT'],
    'report_none' => 'No order in these days.', 'report_help' => 'By the day the goods are needed. Orders called off before anything was handed over are left out.',
    'news' => ['title' => 'Orders for events', 'today' => ':n orders to hand over today.', 'tomorrow' => ':n orders for tomorrow.'],
    'done' => ['made' => ':name: order :number is written.', 'changed' => 'Order :number is changed.', 'given' => 'Handing over is written, the memo is made.', 'money' => 'The money is written.', 'off' => 'It is written as called off.', 'settled' => 'The money of the customer is settled.', 'resumed' => 'Order :number goes on.'],
    'audit' => ['party' => 'Customer added: :name', 'created' => 'Order for an event :number: :name', 'updated' => 'Order for an event :number changed', 'off' => 'Order for an event :number called off', 'resumed' => 'Order for an event :number goes on', 'back' => 'Order :number: :sum taka given back', 'kept' => 'Order :number: :sum taka kept'],
    'errors' => [
        'no_lines' => 'Write how much is needed beside at least one good.', 'goods' => 'A good is not there. Choose it from the list again.', 'party' => 'Write the name of the customer, or choose one from the list.', 'same_name' => 'There is somebody named :name. Choose them from the list below, or write a mobile when it is somebody else.',
        'paid_over' => ':sum is left; no more than that can be taken.', 'amount' => 'Write how much money.', 'back_over' => 'The customer has :sum with you; given back and kept together cannot be more.', 'off' => 'Order :number is called off.', 'all_given' => 'All goods of order :number are handed over.', 'none' => 'Write how much of which good you hand over.',
        'rate' => 'Write the price.', 'past' => 'Not a day before today.', 'far' => 'Look at the year, the day is far away.', 'place' => 'Write where to take it.', 'number_in_words' => 'No mobile number here; write it in the field of the customer.', 'given_back' => 'This money was given back to the customer or kept. Take that entry back first.',
    ],
];
