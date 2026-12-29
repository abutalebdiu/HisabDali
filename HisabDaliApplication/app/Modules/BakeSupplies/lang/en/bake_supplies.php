<?php

// M67.04 Goods given to shops and own outlets, in English. Written by hand (batch 40).

return [
    'title' => 'Goods to shops', 'total' => 'Total', 'show' => 'Show', 'report' => 'Goods given to shops', 'save' => 'Save',
    'nav' => ['round' => 'Goods of today', 'outlets' => 'Shops and dues', 'money' => 'Money of today', 'report' => 'Sums'],
    'fields' => ['give' => 'Given', 'back' => 'Brought back', 'waste' => 'What came back is spoiled', 'good' => 'Good', 'note' => 'Anything to note', 'day' => 'Which day', 'word' => 'Why', 'paid' => 'How much you got', 'account_id' => 'Where', 'from_on' => 'From which day', 'price' => 'Price', 'override_reason' => 'Over the credit limit, why', 'outlet' => 'Shop', 'form_key' => 'Form'],
    'none' => 'First add the shops you give goods to each day, and your own outlets.', 'all_closed' => 'All shops are closed here.', 'all_done' => 'Every shop is written.', 'not_yet' => 'Not written yet', 'write' => 'Write goods', 'write_more' => 'Write more', 'more' => 'Other goods',
    'day_before' => 'Day before', 'day_after' => 'Day after', 'last_on' => 'Last time on :day', 'first_time' => 'First time', 'last_given' => 'last time :n', 'have' => ':n here', 'own' => 'Own outlet', 'ahead' => 'Paid ahead', 'owed_all' => 'All shops owe', 'pays_in' => 'Pays within :n days', 'no_days' => 'Days to pay are not written',
    'over' => ':n days over', 'late' => ':sum is over its time, :n days', 'there_now' => 'In the outlet now', 'there_nothing' => 'Nothing.', 'counter' => 'Outlets of the counter', 'by_good' => 'By good', 'by_day' => 'Day by day', 'taken_back_all' => 'Its papers were taken back.', 'undone' => 'Taken back: :word',
    'was' => ['given' => 'given :n', 'back' => 'came back :n', 'waste' => 'spoiled :n'],
    'help' => [
        'shop' => 'What you give is owed by the shop; what you bring back is taken off.', 'own' => 'The goods only change their place; nothing is owed.', 'own_sells' => 'Write the sales of the outlet on the counter or the sale page and choose the store of this outlet there.',
        'credit_days' => 'Left empty, no days over are counted.', 'sort' => 'In which order you go. Left empty: the last.', 'note' => 'It is shown on the page where goods are written.',
    ],
    'outlet' => ['add' => 'Add a shop', 'close' => 'Close', 'reopen' => 'Open again', 'delete' => 'Delete', 'party' => 'Page of the customer', 'open_only' => 'Open ones only', 'with_closed' => 'Show closed ones too'],
    'goods' => ['title' => 'Usual goods and prices', 'intro' => 'Tick what this shop takes each day. Write a price when it has its own, else leave it empty.', 'intro_own' => 'Tick what you send to this outlet each day.', 'common' => 'Common price :sum', 'no_common' => 'No common price written'],
    'money' => ['title' => 'Money of today', 'take' => 'Take money', 'save' => 'Save all', 'none' => 'No shop owes anything.'],
    'account' => ['title' => 'Account of these days', 'before' => 'Owed before', 'given' => 'Goods given', 'back' => 'Came back', 'paid' => 'Money got', 'other' => 'Other entries', 'after' => 'Owed at the end', 'none' => 'No entry in these days.'],
    'columns' => ['outlet' => 'Shop', 'good' => 'Good', 'given' => 'Given', 'back' => 'Came back', 'waste' => 'Spoiled', 'given_sum' => 'Given (taka)', 'back_sum' => 'Came back (taka)', 'net' => 'Less returns', 'share' => 'Share that came back', 'owed' => 'Owed', 'late' => 'Over its time', 'over' => 'Days over', 'day' => 'Date', 'what' => 'What', 'said' => 'Details', 'number' => 'Number', 'change' => 'Sum', 'left' => 'Owed'],
    'report_none' => 'No goods were given in these days.', 'report_help' => 'Sums are without VAT. Goods sent to your own outlets have no price here.',
    'papers' => ['title' => 'Its papers', 'gone' => 'Taken back', 'kinds' => ['sale' => 'Sale on credit', 'return' => 'Return of a sale', 'out' => 'Sent to the outlet', 'home' => 'Back from the outlet', 'waste' => 'Spoiled'], 'note' => 'Goods given to a shop: :name', 'back' => 'Not sold, brought back', 'waste' => 'Goods that came back spoiled: :name', 'undone' => 'Goods to a shop taken back, :name: :word'],
    'undo' => ['title' => 'Take this entry back', 'help' => 'Given, brought back and spoiled are taken back together.'],
    'done' => ['saved' => ':name: saved.', 'undone' => ':name: taken back.', 'taken' => 'Money of :n shops is written.', 'taken_before' => 'This money is written already.', 'opened' => ':name is open again.', 'closed' => ':name is closed.'],
    'message' => ['title' => 'To send to the shop', 'days' => ':from to :to', 'before' => 'Owed before: :sum', 'before_ahead' => 'Paid ahead before: :sum', 'given' => 'Goods: :sum', 'back' => 'Came back: :sum', 'other' => 'Other: :sum', 'paid' => 'Money got: :sum', 'after' => 'Owed now: :sum', 'after_ahead' => 'Paid ahead: :sum'],
    'audit' => ['outlet_created' => 'Shop added: :name', 'outlet_updated' => 'Shop changed: :name', 'outlet_opened' => 'Shop open again: :name', 'outlet_closed' => 'Shop closed: :name', 'outlet_deleted' => 'Shop deleted: :name', 'outlet_goods' => 'Usual goods or prices changed: :name', 'saved' => 'Goods to a shop written: :name, :day', 'undone' => 'Goods to a shop taken back: :name, :day', 'taken' => 'Money of :n shops written'],
    'errors' => [
        'taken' => ':name is there already.', 'store' => 'Write the name of the outlet, or choose a store.', 'store_name' => 'There is a store named :name already.', 'in_use' => 'Goods were given to :name, so it cannot be deleted. You can close it.', 'goods' => 'A good is not there. Choose it from the list again.', 'closed' => ':name is closed.',
        'nothing' => 'Write how much of which good you gave or brought back.', 'no_price' => ':item has no price. First write one on the page of the shop or of the good.', 'back_over' => ':item: no more than :n can come back.', 'undone' => ':name: this was taken back already.', 'limit' => ':name goes over its credit limit. Tell the owner or manager.',
        'no_money' => 'Write how much you got beside at least one shop.', 'paid_over' => ':name owes :sum. When it pays ahead, take the money on the page of the shop.', 'outlet' => 'A shop is not there. Open the page again.', 'day_old' => 'Goods of more than :n days ago cannot be written here.',
    ],
];
