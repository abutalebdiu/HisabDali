<?php

// M82.02 Orders of a restaurant: words in English. Added by hand (batch 46).

return [
    'title' => 'Tables and orders',
    'one' => 'Order :n',
    'number' => 'Order number :n of all',
    'kinds' => ['table' => 'Table', 'parcel' => 'Parcel', 'delivery' => 'Delivery'],
    'states' => ['open' => 'Open', 'billed' => 'Billed', 'cancelled' => 'Called off'],
    'fields' => [
        'kind' => 'Kind of order', 'table_id' => 'Table', 'waiter_id' => 'Waiter', 'guests' => 'Guests', 'party_id' => 'Known customer', 'customer_name' => 'Name of a new customer', 'customer_mobile' => 'Mobile',
        'goes_to' => 'Who takes it or where it goes', 'note' => 'Anything to remember', 'qty' => 'How many', 'line_note' => 'Words for the cook', 'reason' => 'Why it is called off', 'into' => 'Order to put it together with', 'rows' => 'Food', 'form_key' => 'Form', 'cooked' => 'Cooked already',
    ],
    'floor' => [
        'busy' => 'Guests at :n of :all tables.', 'free' => 'Free', 'minutes' => ':n minutes', 'hours' => ':n hours', 'two' => ':n orders', 'ready' => 'Food is ready', 'unsent' => 'Not sent to the kitchen: :n', 'empty_order' => 'No food written yet',
        'away' => 'Parcels and deliveries', 'away_none' => 'No parcel or delivery at the moment.', 'paid' => 'Billed, not given yet', 'no_tables' => 'No table is written yet.', 'make_tables' => 'Make tables', 'other' => 'Another order',
        'new_parcel' => 'New parcel', 'new_delivery' => 'New delivery', 'day' => 'Orders of the day', 'kitchen' => 'Kitchen', 'settings' => 'Rules for orders', 'no_place' => 'Tables',
    ],
    'form' => [
        'new' => ['table' => 'New order at a table', 'parcel' => 'New parcel', 'delivery' => 'New delivery'], 'more' => 'More food', 'pick_table' => 'Pick a table',
        'find' => 'Find a dish', 'no_menu' => 'There is no food on the menu yet.', 'to_menu' => 'Write the menu', 'out' => 'Finished today', 'no_price' => 'No price written', 'plus' => 'One more', 'minus' => 'One less', 'line_note' => 'Add words', 'note_hint' => 'For example less hot',
        'sum' => 'Total', 'keep' => 'Keep it', 'send' => 'Send to the kitchen', 'send_bill' => 'Send and make the bill', 'who' => 'Customer and other words', 'customer_help' => 'If the customer is not in the list, write name and mobile: they are added to the customers.',
        'goes_to_hint' => 'For example Rahim the rider, Bazar Road. Do not write a mobile number here.', 'nothing_js' => 'Write a number beside the food you want.',
    ],
    'show' => [
        'food' => 'Food', 'no_food' => 'No food is written yet.', 'add' => '+ More food', 'send' => 'Send to the kitchen (:n)', 'bill' => 'Bill', 'split' => 'Split the bill', 'at_kitchen' => 'In the kitchen: :n', 'not_sent' => 'Not sent: :n', 'billed' => 'On a bill: :n', 'off' => 'Called off: :n',
        'change' => 'Change', 'save' => 'Save', 'change_help' => 'Not less than what went to the kitchen. For that press "Call off".', 'cancel' => 'Call off', 'cancel_help' => 'A slip tells the kitchen.', 'cooked' => 'It is cooked already', 'cooked_help' => 'Tick it if so: it goes to the food that was wasted.',
        'sum' => 'Total', 'owed' => 'Not billed yet', 'price_note' => 'Prices of the time of the order. VAT and service charge, if any, are added on the bill.', 'details' => 'Waiter, guests and customer', 'move' => 'Take it to another table', 'join' => 'Put it together with another order', 'join_help' => 'All food of this order goes to the order you pick, and this one is closed.', 'other_here' => 'Open another order at this table',
        'cancel_order' => 'Call off the whole order', 'cancel_order_help' => 'A whole order can be called off while nothing of it is on a bill.', 'slips' => 'Slips of the kitchen', 'no_slips' => 'No slip was sent yet.', 'print' => 'Print', 'served' => 'Given to the guest', 'opened' => 'Opened at :time', 'by' => 'Written by :name', 'joined' => 'Its food is on :order now.', 'why' => 'Why: :why', 'more' => 'More to do',
    ],
    'day' => ['title' => 'Orders of the day', 'see' => 'Show', 'none' => 'There is no order on this day.', 'day' => 'Day', 'joined' => 'Put together'],
    'settings' => ['title' => 'Rules for orders', 'help' => 'VAT and the service charge are set on a page of their own.', 'fields' => ['delivery_customer' => 'A delivery needs the name of the customer', 'print_slip' => 'Print the slip by itself after sending to the kitchen', 'slip_paper' => 'Paper of the slip'], 'print_help' => 'It works on the phone or computer that has the printer.', 'papers' => ['58' => '58 mm', '80' => '80 mm']],
    'done' => [
        'opened' => ':order was written.', 'added' => 'The food was added.', 'sent' => 'Sent to the kitchen, slip number :no.', 'nothing_new' => 'There is nothing new for the kitchen.', 'changed' => ':name was changed.', 'line_cancelled' => ':name was called off.',
        'cancelled' => ':order was called off.', 'details' => 'It was saved.', 'moved' => 'Now at :table.', 'joined' => 'All food is on :order now.', 'settings' => 'The rules were saved.',
    ],
    'errors' => [
        'kind' => 'Pick table, parcel or delivery.', 'table' => 'Pick a table that is on.', 'empty' => 'Write at least one dish.', 'dish' => 'One dish is not on the menu now. Please open the page again.', 'out' => ':name is finished today.', 'no_price' => ':name has no price. First write it on the menu.',
        'qty' => 'Write a number from 1 to :n.', 'lines_max' => 'An order can hold up to :n different dishes.', 'closed' => 'This order is not open any more.', 'sent' => ':n of :name went to the kitchen or are on a bill, so it cannot be less. To lower it, call it off.', 'reason' => 'Write in a few words why it is called off.',
        'cancel_much' => 'Up to :n of :name can be called off.', 'billed' => 'Some food of this order is on a bill already. First take that bill back.', 'not_at_table' => 'This is not an order at a table.', 'same' => 'Pick another open order.', 'line' => 'This dish is not on the order. Please open the page again.',
        'bill_much' => ':n of :name are not on a bill yet.', 'waiter' => 'Pick a waiter from the list.', 'guests' => 'Write 1 to :n guests.', 'customer' => 'Pick a customer from the list.', 'customer_name' => 'Write the name of the customer.', 'customer_there' => 'This mobile number belongs to :name. Pick that customer from the list.',
        'need_customer' => 'A delivery needs the name of the customer.', 'no_mobile' => 'Please do not write a mobile number here. It belongs in the field of the customer.',
    ],
    'audit' => [
        'line_cancelled' => 'Order :order: :n of :name called off after going to the kitchen', 'cancelled' => 'Order :order called off', 'moved' => 'Order :order: from table :from to :to', 'joined' => 'Order :order put together with order :into', 'party' => 'New customer from an order: :name', 'settings' => 'Rules for orders changed: :n',
    ],
];
