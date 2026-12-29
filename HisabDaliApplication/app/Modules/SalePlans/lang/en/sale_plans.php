<?php

// M63.05 Selling by instalments: words in English. Added by hand (batch 38).

return [
    'title' => 'Selling by instalments', 'new' => 'Sell by instalments', 'one' => 'Instalments: sale :number', 'nav' => ['label' => 'Pages of instalments', 'list' => 'List of instalments', 'report' => 'Taken and open'],
    'search' => 'Name of the customer or number of the sale', 'found' => 'Found for ":q"', 'left' => ':sum left',
    'tabs' => ['due' => 'Today and late', 'soon' => 'Next 7 days', 'active' => 'All running', 'done' => 'Finished'],
    'none' => ['due' => 'No instalment is due today or late.', 'soon' => 'No instalment in the next 7 days.', 'active' => 'No instalments are running now.', 'done' => 'No instalments are finished yet.'], 'not_found' => 'No such instalments were found.',
    'states' => ['active' => 'Running', 'done' => 'All paid', 'ended' => 'Ended'],
    'row_states' => ['paid' => 'Paid', 'late' => ':n days late', 'today' => 'Today', 'soon' => 'Soon', 'coming' => 'Later'],
    'sums' => ['late' => 'Late', 'today' => 'Due today', 'soon' => 'In the next 7 days', 'open' => 'Open in all'],
    'nth' => 'Instalment :no of :of',
    'fields' => [
        'party_id' => 'Customer', 'name' => 'Name, if new', 'mobile' => 'Mobile', 'items' => 'Goods', 'number' => 'IMEI or serial number', 'item_id' => 'Or choose the goods', 'qty' => 'How many', 'price' => 'Price by instalments (for one)', 'cash_price' => 'What it would cost in cash', 'down' => 'Paid now', 'account_id' => 'Where it came', 'override_reason' => 'Why over the credit limit',
        'count' => 'How many instalments', 'freq' => 'How often', 'first_on' => 'Day of the first instalment', 'rows' => 'List of instalments', 'due_on' => 'Day', 'row_amount' => 'Sum', 'remind_days' => 'Remind so many days before', 'note' => 'Note', 'guarantor' => 'Guarantor', 'guarantor_name' => 'Name of a new guarantor', 'guarantor_mobile' => 'Mobile of the guarantor', 'amount' => 'How much', 'word' => 'Why you change it', 'form_key' => 'Form', 'sale_id' => 'Sale',
    ],
    'freqs' => ['monthly' => 'Every month', 'weekly' => 'Every week'],
    'form' => [
        'who' => 'Customer', 'goods' => 'What the customer takes', 'goods_help' => 'With the IMEI the goods are known by themselves. The price you write here is the price of the sale.', 'goods_help_furniture' => 'The price you write here is the price of the sale.', 'more_goods' => 'More goods', 'cash_help' => 'Only to look at beside it, it is not kept anywhere.',
        'down' => 'Paid now', 'days' => 'Instalments', 'days_help' => 'Every month means the same day as the first instalment. In a month without the 31st it is the last day.', 'sale' => 'Sale :number, :name. :sum is open and will be divided into instalments.',
        'show' => 'Show the instalments', 'show_again' => 'Divide again', 'rows' => 'How much on which day', 'rows_help' => 'You can change days and sums. Together they must be exactly what is open.', 'rows_sum' => 'Together :sum', 'save' => 'Save the sale by instalments', 'save_plan' => 'Save the instalments', 'more' => 'Guarantor, reminder, note',
        'guarantor_help' => 'Not needed. Write somebody down only when they know of it.',
    ],
    'figures' => ['sale' => 'Price of the sale', 'down' => 'Paid at the start', 'total' => 'By instalments', 'paid' => 'Instalments paid', 'open' => 'Open', 'late' => 'Late'],
    'show' => [
        'pay' => 'Take an instalment', 'pay_help' => 'You can take one instalment, a part of it, several, or all that is open. Whoever pays early pays just what is open.', 'pay_save' => 'Money taken', 'pay_all' => 'All that is open: :sum', 'rows' => 'How much on which day', 'edit' => 'Change days or sums', 'card' => 'Print the card', 'sale' => 'Paper of the sale', 'remind' => 'Send an SMS about dues', 'papers' => 'What was paid', 'receipt' => 'Receipt', 'gone' => 'Taken back',
        'text' => 'Copy and send', 'more' => 'Guarantor, reminder, note', 'more_save' => 'Save', 'history' => 'What was changed', 'before' => 'It was', 'ended' => 'The sale went back, so these instalments ended.', 'guarantor' => 'Guarantor', 'remind_days' => 'Reminds :n days before',
        'kinds' => ['person' => 'Changed', 'goods' => 'Goods or money went back, the rest was divided again', 'ended' => 'The sale went back, instalments ended'],
    ],
    'edit' => ['title' => 'Change the instalments', 'help' => 'What was paid stays as it is. Divide the open :sum again.', 'save' => 'Keep the new instalments'],
    'card' => ['title' => 'Card of instalments', 'of' => 'Instalments, sale :number', 'customer' => 'Customer', 'goods' => 'Goods', 'no' => 'No', 'day' => 'Day', 'sum' => 'Sum', 'left' => 'Left', 'papers' => ['a5' => 'Small paper (A5)', 'thermal80' => 'Receipt paper (80 mm)', 'a4' => 'Large paper (A4)']],
    'receipt' => ['title' => 'Receipt of an instalment', 'got' => 'Received', 'left_now' => 'Open now', 'next' => 'Next instalment'],
    'report' => ['title' => 'Instalment sales: taken and open', 'by_word' => 'Show by', 'by' => ['sale' => 'Sale', 'customer' => 'Customer', 'month' => 'Month'], 'cols' => ['n' => 'How many', 'sold' => 'Sold', 'taken' => 'Taken', 'open' => 'Open', 'late' => 'Late'], 'help' => 'What was sold by instalments in this time, as it stands today. Returns are taken off.'],
    'on_sale' => ['make' => 'Divide into instalments', 'see' => 'See the instalments'],
    'done' => ['created' => 'The instalments are saved.', 'paid' => ':sum was taken.', 'changed' => 'The instalments are changed.', 'details' => 'Saved.'],
    'notice' => ['title' => 'Instalments to collect', 'today' => ':n instalments are due today.', 'late' => ':n instalments are past their day.', 'soon' => ':n instalments come soon.'],
    'errors' => [
        'goods' => 'Choose the goods.', 'nothing_open' => 'Nothing is open that could be divided into instalments.', 'sale' => 'This sale was not found, or it has no customer.', 'has_plan' => 'This sale has instalments already.', 'amount' => 'Write how much you took.', 'over_open' => ':left is open, you cannot take more.', 'not_active' => 'These instalments are not running any more.',
        'no_rows' => 'Write at least one instalment.', 'too_many' => 'At most :n instalments can be kept.', 'no_day' => 'Write the day of instalment :n.', 'days' => 'The day of instalment :n must come after the one before.', 'sum' => 'The instalments make :sum, but :left is open. Make them equal.', 'same_guarantor' => 'The customer cannot be the own guarantor.', 'count' => 'Write how many instalments.', 'first_on' => 'Write the day of the first instalment.',
    ],
    'audit' => ['created' => 'Instalments made: sale :number, :n of them', 'changed' => 'Instalments changed: sale :number', 'details' => 'Details of instalments changed: sale :number'],
];
