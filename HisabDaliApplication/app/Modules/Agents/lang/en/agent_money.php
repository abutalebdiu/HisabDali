<?php

// M19.07 Money between delivery agents and sellers: words in English. Added by hand (batch 17).

return [
    'title' => 'Money and fees of agents',
    'intro' => 'What delivery agents took from your buyers, and the fees you owe them. HisabDali holds no money.',
    'states' => [
        'cash' => ['waiting' => 'The seller has to confirm', 'confirmed' => 'The seller has it', 'refused' => 'The seller says it did not come', 'withdrawn' => 'Taken back', 'taken_back' => 'Taken out of the books'],
        'fee' => ['waiting' => 'The agent has to confirm', 'confirmed' => 'The agent has it', 'refused' => 'The agent says it did not come', 'withdrawn' => 'Taken back', 'taken_back' => 'Taken out of the books'],
    ],
    'kinds' => ['cash' => 'Buyers\' money', 'fee' => 'The agent\'s fees'],
    'ways' => ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'bank' => 'Bank'],
    'fields' => ['way' => 'How', 'reference' => 'Reference or TrxID', 'paid_on' => 'When', 'account_id' => 'Which account', 'came' => 'What really came', 'fee_category_id' => 'Expense heading of the fees', 'reason' => 'If less, why', 'jobs' => 'Orders', 'fees' => 'Fees'],
    'reference_needed' => 'Write the reference or TrxID when it is not cash.',
    'number' => 'Number', 'who' => 'With whom', 'state' => 'State', 'order' => 'Order', 'since' => 'Since', 'amount' => 'Amount', 'fee' => 'Fee', 'sum' => 'Total', 'late' => 'Late', 'less' => ':amount less', 'why' => 'Reason: :why',
    'orders' => ':count orders',
    'fee_off' => 'Fees taken off', 'net' => 'Handed over',
    'agent' => [
        'title' => 'Money', 'intro' => 'What buyers paid you is the seller\'s money. Hand it over in time, or no new jobs come.', 'cash' => 'Sellers\' money in hand', 'fees' => 'Fees to get', 'limit' => 'Limit :limit', 'none' => 'You have nobody\'s money in hand.', 'by_seller' => 'Whose money', 'give' => 'I gave the money', 'waiting' => 'The seller has to confirm :amount',
        'list' => 'Given and got', 'no_list' => 'Nothing written yet.', 'withdraw' => 'A mistake, take it back', 'got' => 'I have the fee', 'not_got' => 'It did not come', 'not_got_do' => 'It did not come, tell them',
        'hand_title' => 'Money for :seller', 'hand_help' => 'Write it after you gave the money. When the seller has counted and confirmed it, you have that much less in hand.', 'pick' => 'Money of which orders', 'pick_fees' => 'Fees you kept', 'pick_fees_help' => 'This seller lets you keep your fees. Give the rest after the fees you tick.', 'no_set_off' => 'This seller pays fees apart. Give the whole amount.', 'send' => 'I gave it, tell the seller',
    ],
    'income' => ['title' => 'My income', 'intro' => 'Fees of finished jobs, by day and month.', 'month' => 'Month', 'day' => 'Day', 'jobs' => 'Jobs', 'earned' => 'Fees', 'paid' => 'Paid', 'left' => 'Not yet', 'none' => 'No job was finished in this month.', 'days' => 'Days of :month', 'months' => 'By month'],
    'csv' => ['Day', 'Order', 'Seller', 'From and to', 'State', 'Money of the buyer', 'Fee', 'State of the fee'],
    'panel' => [
        'nobody' => 'No agent has money of yours and no fee is due.', 'held' => 'Your money', 'oldest' => 'Oldest :day', 'due' => 'Fees to pay', 'receive' => 'I got money', 'pay' => 'Pay fees', 'list' => 'Given and got',
        'set_off' => 'Agents may keep their fees from the money', 'set_off_help' => 'On: agents keep their fee when they hand over buyers\' money. Off: they give all of it and you pay the fees apart.', 'save' => 'Save',
        'receive_title' => 'Money from :agent', 'receive_help' => 'You can write it here when the agent did not. It goes into the books at once.', 'keep_fees' => 'Fees the agent kept',
        'fees_title' => 'Fees of :agent', 'fees_help' => 'Write it after you paid. It is an expense in your books, and settled when the agent confirms.', 'pick_fees' => 'Which fees you paid', 'fees_do' => 'I paid the fees',
        'confirm_title' => 'Did the money come?', 'confirm_help' => 'The agent wrote that you got :amount. Count it and write what came. If it is less, the older orders are settled first and the rest stays with the agent.', 'confirm_do' => 'It came', 'refuse' => 'No money came', 'refuse_do' => 'It did not come, tell them', 'withdraw' => 'A mistake, take it back', 'withdraw_help' => 'The agent has not confirmed yet. Taking it back also takes the expense out of the books.',
        'remit' => 'In the books: :number', 'remit_help' => 'A mistake can be taken back there.', 'voucher' => 'Expense voucher :number', 'said' => 'Said', 'came' => 'Came',
    ],
    'done' => [
        'handed' => 'The seller is told that you gave :amount.', 'withdrawn' => ':number is taken back.', 'fees_got' => ':number: the fee is written as paid.', 'fees_not_got' => ':number: not come, the seller is told.',
        'set_off' => 'Saved.', 'confirmed' => ':number: the money is in the books and the agent is told.', 'refused' => ':number: not come, the agent and HisabDali are told.', 'fees_paid' => ':number: the fees are an expense now, the agent will confirm.',
    ],
    'books' => ['remit' => 'Money of an agent :number', 'fee' => 'Delivery fees :number, :agent', 'back' => ':number taken back: :why', 'withdrawn' => ':number was written by mistake'],
    'audit' => [
        'handed' => 'An agent wrote that money was given: :number', 'withdrawn' => ':number taken back', 'confirmed' => 'Money of an agent written in the books: :number', 'refused' => 'Money of an agent did not come: :number', 'taken_back' => 'Money of an agent taken out of the books: :number', 'fees_paid' => 'Fees paid to an agent: :number', 'fees_got' => 'The agent has the fees: :number', 'fees_not_got' => 'The agent says the fees did not come: :number',
        'set_off_on' => 'Agents may keep fees from the money', 'set_off_off' => 'Agents may not keep fees from the money',
    ],
];
