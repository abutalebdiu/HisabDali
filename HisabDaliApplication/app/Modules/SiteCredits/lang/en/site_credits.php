<?php

/** Dues by site of customers and contractors (M64.02). Written by hand (batch 38). */
return [
    'title' => 'Dues by site',
    'site' => 'Site', 'customer' => 'Customer', 'total' => 'Total',
    'none' => 'No site is written yet. Add the site of a customer or contractor whose work is going on, then give goods for that site. You will see what is owed for each site.',
    'intro' => 'Whose dues are the oldest comes first.',
    'add' => 'New site', 'all' => 'Show closed sites too', 'open_only' => 'Only open sites',
    'owed' => 'Owed', 'ahead' => 'Paid ahead', 'owed_all' => 'Owed in all', 'since' => 'since :day',
    'none_site' => 'No site told', 'none_help' => 'This is for no site: other sales, older dues, or money that is not set against any sale.',
    'is_closed' => 'Closed', 'no_sites' => 'This customer has no site.',
    'receives' => 'Receives the goods: :name', 'limit' => 'Most that may be owed for this site :sum',
    'sums' => ['given' => 'Goods given', 'back' => 'Came back', 'paid' => 'Paid and set off', 'left' => 'Owed'],
    'goods' => 'What went there so far (less returns)', 'goods_none' => 'No goods went there yet.', 'in_all' => ':name in all',
    'history' => 'Day by day', 'nothing_yet' => 'Nothing is written yet.', 'of_sum' => 'of :sum', 'untie' => 'Take off this site',
    'whats' => ['sale' => 'Goods given', 'sale_return' => 'Goods came back', 'collection' => 'Money received', 'other' => 'Set off'],
    'buttons' => ['give' => 'Give goods', 'take' => 'Take money for this site', 'take_any' => 'Take money', 'remind' => 'Remind', 'delivery' => 'Delivery', 'customer' => 'All sites of the customer', 'report' => 'By month'],
    'give' => [
        'title' => 'Goods for a site', 'goods' => 'Which goods', 'no_goods' => 'Add goods first.', 'usual' => 'Leave the price empty to use the selling price of the shop.', 'total' => 'Total', 'done' => 'Goods given were recorded, memo :number.',
        'fields' => ['what' => 'Goods and unit', 'qty' => 'How much', 'rate' => 'Price of one', 'buy' => 'Buying price of one', 'done_on' => 'Which day', 'paid' => 'Paid now', 'payment_account_id' => 'Where the money came in', 'note' => 'Note', 'override_reason' => 'Why more than the limit of the customer', 'over' => 'Why more than the limit of the site'],
        'deliver' => 'Save and write the delivery',
    ],
    'take' => ['title' => 'Money for this site', 'help' => 'The oldest dues of this site are paid first.', 'fields' => ['amount' => 'How much', 'payment_account_id' => 'How it was paid', 'done_on' => 'Which day', 'note' => 'Note'], 'done' => ':sum received was recorded, receipt :number.'],
    'untied' => ['title' => 'Sales that are for no site (:n)', 'help' => 'Tick them and choose the site. The sales stay as they are.', 'save' => 'Put to this site', 'done' => ':n sales were put to the site.', 'off' => 'The sale was taken off the site.'],
    'loose' => ['title' => 'Money for no site', 'help' => 'This money came in but is not set against any sale. Which site was it for?', 'line' => ':day, receipt :number: :sum', 'save' => 'Set against this site', 'done' => ':sum was set against the dues of :name.'],
    'close' => ['title' => 'Close the site', 'help' => 'Close it when the work is done. The account stays, and it can be opened again.', 'owes' => ':sum is still owed. To close it all the same, write why.', 'word' => 'Why', 'button' => 'Close', 'done' => ':name was closed.', 'reopen' => 'Open again', 'opened' => ':name is open again.'],
    'sale' => ['label' => 'For which site (if any)', 'help' => 'Choose a site of the same customer.', 'on' => 'Site: :name', 'tie' => 'Which site was it for?', 'tie_save' => 'Put to the site', 'over' => 'Why more than the limit of the site'],
    'message' => ['title' => 'Words to send to the customer', 'copy' => 'Copy', 'copied' => 'Copied', 'site' => ':name: goods :goods, received :paid, owed :left', 'none' => 'Owed on other accounts :sum', 'ahead_none' => 'Paid ahead on other accounts :sum', 'total' => 'Owed in all :sum', 'ahead' => 'You have paid ahead :sum'],
    'report' => ['title' => 'Goods and money by site and month', 'none' => 'No goods went to a site and no money came in during this time.', 'help' => 'Money is what was paid with the sale and what was later set against sales of the site, less money given back.', 'all' => 'All customers'],
    'columns' => ['customer' => 'Customer', 'site' => 'Site', 'goods' => 'Goods', 'paid' => 'Paid and set off', 'left' => 'Owed', 'since' => 'Since', 'day' => 'Date', 'what' => 'What', 'said' => 'Details', 'number' => 'Number', 'change' => 'Change', 'month' => 'Month', 'back' => 'Came back', 'cash' => 'Money received'],
    'errors' => [
        'site' => 'The site was not found.', 'party' => 'Choose a customer or write a new name.', 'name_taken' => ':party already has an open site called ":name".', 'receiver' => 'The person who receives the goods was not found on the list.', 'closed' => ':name is closed. Open it again first.',
        'owes' => 'There is still :sum on the account of this site. To close it all the same, write why.', 'has_sales' => 'Goods were given to :name, so it cannot be deleted. Close it when the work is done.', 'account' => 'Choose where the money came in.', 'nothing' => 'Nothing is owed for :name now.',
        'more' => 'What is owed for this site is :sum. Write the rest on the common page of collections.', 'sales' => 'Choose from the sales of this customer that are for no site yet.', 'money' => 'This money is no longer free.', 'on_delivery' => 'Goods of this sale are on a delivery, so it cannot be taken off the site.',
        'other_party' => 'The site :name is not of this customer.', 'limit' => 'Most that may be owed for :name is :limit. With this it would be :left. To give it all the same, write why.', 'qty' => 'Write how much you gave.',
    ],
    'audit' => [
        'created' => 'Site added: :name', 'updated' => 'Details of the site changed: :name', 'closed' => 'Site closed: :name', 'opened' => 'Site opened again: :name', 'deleted' => 'Site deleted: :name', 'party' => ':name was added to the parties',
        'sale' => 'Sale :number was put to the site :name', 'untied' => 'Sale :number was taken off the site :name', 'money' => 'Receipt :number was set against the site :name',
    ],
];
