<?php

// M57.04 Sales of a poultry farm. Added by hand (batch 35).

return [
    'title' => 'Sales',
    'intro' => 'Eggs, birds, litter and empty bags sold, and who still owes how much, in one place.',
    'whats' => ['eggs' => 'Eggs', 'birds' => 'Birds', 'litter' => 'Poultry litter', 'bags' => 'Empty bags', 'other' => 'Something else'],
    'new' => ['eggs' => 'Sell eggs', 'birds' => 'Sell birds', 'litter' => 'Sell litter', 'bags' => 'Sell empty bags', 'other' => 'Sell something else'],
    'n_birds' => ':n birds', 'birds_sold' => ':list', 'ducks_sold' => 'Ducks: :list', 'n_kg' => ':n kg',
    'hand' => 'By the records :n in hand',
    'none' => 'No sales are written in this time.',
    'sum' => 'Sold in this time', 'n_sales' => ':n times',
    'due_here' => ':due on credit', 'no_name' => 'No name written',
    'debtors' => 'Who owes how much', 'debtors_help' => 'What is owed now, less what they have paid.', 'all_dues' => 'See all dues', 'more_debtors' => ':n more',
    'collect' => 'Money came',

    'parts' => ['what' => 'How much', 'price' => 'Price', 'pay' => 'Money', 'extra' => 'Commission, carriage and more', 'wait' => 'Days after a medicine'],
    'fields' => [
        'done_on' => 'Date', 'what' => 'What was sold', 'of' => 'Of which flock', 'count' => 'How much', 'count_unit' => 'Measure', 'loose' => 'And loose eggs', 'name' => 'What it is', 'heads' => 'How many', 'kg' => 'Whole weight (kg)', 'rate' => 'Price (৳)', 'price_by' => 'Price of what', 'cut_kg' => 'Taken off the weight (kg)',
        'cut' => 'Taken off the price (৳)', 'cut_note' => 'Why it was taken off', 'shared_from' => 'Eggs picked up since', 'more_ok' => 'The records show fewer, write it all the same', 'party_id' => 'To whom', 'party_name' => 'Name of a new buyer', 'pay' => 'Money', 'paid' => 'How much came (৳)', 'payment_account_id' => 'Where the money came',
        'commission' => 'Commission kept back (৳)', 'transport' => 'Carriage I paid (৳)', 'wait_ok' => 'I know this and write it all the same', 'wait_reason' => 'Why', 'note' => 'Note', 'form_key' => 'Form', 'reason' => 'Why it is taken back',
    ],
    'egg_units' => ['tray' => 'trays', 'dozen' => 'dozens', 'hali' => 'hali (4)', 'hundred' => 'hundreds', 'piece' => 'pieces'],
    'price_units' => ['tray' => 'one tray', 'dozen' => 'one dozen', 'hali' => 'one hali (4)', 'hundred' => '100 eggs', 'piece' => 'one piece', 'kg' => 'one kg', 'unit' => 'each of the measure', 'all' => 'all together'],
    'rate_said' => ':unit :rate',
    'all_flocks' => 'All flocks together', 'no_flock' => 'On no flock',
    'help' => [
        'eggs' => 'If you count in trays, write the trays and the loose eggs. A tray is :n eggs.', 'all_flocks' => 'When eggs of all flocks are sold together, the money is shared by how many eggs each flock gave.', 'since' => 'Left empty, it is taken from the last sale on (from :day).',
        'cut' => 'If birds died on the way or weight was taken off, write it. Else leave it empty.', 'kg' => 'To sell by the kilo the weight is needed. With the weight, the average weight and the feed work out too.', 'party' => 'A name is needed when something is owed.', 'commission' => 'Money that never came to you: the arat or the buyer kept it.',
        'transport' => 'Carriage out of your own money. It counts as a cost.', 'cull' => 'Hens that have stopped laying are sold here too.', 'undo' => 'Money, birds and eggs go back to what they were.',
    ],
    'one_egg' => 'One egg comes to', 'total' => 'Total',
    'pays' => ['now' => 'All the money came', 'part' => 'Some came', 'due' => 'All of it is owed'],
    'no_flocks' => 'No flock is running that could be sold from.',
    'save' => 'Save the sale', 'done' => 'The sale is written.', 'undone' => 'Taken back. Money, birds and eggs are as before.',
    'wait' => 'The days after a medicine are not over: :who. It is better to wait until the days on the packet or the paper of the vet are over. To sell from this flock all the same, tick below and write why.', 'wait_one' => ':name, until :day',

    'show' => [
        'rate' => 'Price', 'cut' => 'Taken off', 'avg' => 'Average weight', 'one_egg' => 'One egg', 'total' => 'Whole price', 'kept' => 'Commission kept', 'paid' => 'Came in', 'due' => 'Owed on this sale', 'transport' => 'Carriage', 'party_due' => ':name owes :due in all now',
        'by' => 'Written by :name', 'shared' => 'How much to which flock', 'not_shared' => 'No eggs were written for a flock in these days, so the money stands on no flock.', 'since' => 'Shared by eggs picked up from :from to :to', 'receipt' => 'Receipt', 'again' => 'Another sale', 'undo' => 'Take the sale back',
        'undone' => 'Taken back on :day by :name: :reason', 'waited' => 'The days after a medicine would have ended on :day. Reason: :reason', 'dealer' => 'This is a feed dealer. Settle the accounts', 'details' => 'Voucher :number', 'message' => 'Text to send to the buyer', 'message_help' => 'Copy the text and paste it where you want to send it.', 'copy' => 'Copy', 'copied' => 'Copied',
    ],
    'message' => ['day' => 'Date: :day', 'cut' => 'Taken off: :cut', 'total' => 'Total: :total', 'due' => 'Owed on this sale: :due', 'paid' => 'Paid in full'],
    'receipt' => ['title' => 'Sale receipt', 'buyer' => 'Buyer', 'cancelled' => 'Taken back', 'seller' => 'Written by', 'thanks' => 'Thank you'],
    'errors' => [
        'flock' => 'Choose the flock the birds are from.', 'count' => 'Write how much.', 'kg' => 'To sell by the kilo, write the whole weight.', 'cut_kg' => 'The weight taken off has to be less than the whole weight.', 'rate' => 'Write the price.', 'cut' => 'What is taken off has to be less than the price (:total).',
        'hand' => 'By the records :n eggs are in hand. If there are more, tick below, and put the number right on the page of eggs later.',
    ],
];
