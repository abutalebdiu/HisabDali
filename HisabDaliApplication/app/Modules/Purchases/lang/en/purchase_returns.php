<?php

// M11.03 Purchase returns: words in English. Written by hand (batch 4, Agent B); messages from the SRS (MSG-M11.03-01..09).
// Same keys as lang/bn/purchase_returns.php.

return [
    'title' => 'Purchase returns',
    'singular' => 'Purchase return',
    'new' => 'Return goods',
    'save' => 'Record the return',
    'intro' => 'Goods of purchase :number from :party going back. Their value comes off what you owe the supplier; with nothing owed, take money back.',
    'list_intro' => 'Goods given back to suppliers, newest first. To return goods, open the purchase and press "Return goods".',
    'none' => 'No goods have been returned yet.',
    'bought_line' => 'Bought :qty at :rate per unit · returned before :returned · can still return :left',
    'max_help' => 'At most :qty',
    'all_returned' => 'All of it was already returned',
    'value' => 'Return value',
    'total_value' => 'Total return value',
    'owed_now' => 'Owed to :party now: :amount',
    'nothing_owed' => 'Nothing is owed to :party now, so take money back',
    'reason_placeholder' => 'For example: torn bags, past expiry',
    'from_purchase' => 'Original purchase',
    'money_back' => 'Money back',
    'lines' => 'Goods returned',
    'stock_out' => 'Taken out of stock',

    'fields' => [
        'voucher_date' => 'Return date',
        'qty' => 'Quantity returned',
        'qty_in' => 'Quantity returned (:unit)',
        'store_id' => 'From store',
        'settle_due' => 'Taken off what is owed',
        'refund_account_id' => 'Where the money came back',
        'reason' => 'Reason for the return',
    ],

    'help' => [
        'settle_due' => 'Empty: as much as is owed comes off, the rest is money back',
        'refund' => 'When the return is worth more than what is owed, the extra money comes here',
    ],

    'messages' => [
        'saved' => 'Return :number saved: :amount',
        'more_than_returnable' => 'At most :qty of ":item" can be returned (bought :bought, already returned :returned)',
        'refund_too_much' => 'The money back (:refund) cannot be more than the value of the goods returned (:amount)',
        'settle_too_much' => 'The amount taken off what is owed cannot be more than the return value (:amount)',
        'original_reversed' => 'The original purchase :number has been reversed, so no return can be recorded against it',
        'original_missing' => 'The original purchase was not found',
        'refund_only' => 'This purchase has no supplier, so only money back is possible',
        'reverse_confirm' => 'Reverse return :number? The goods come back into stock and the supplier\'s account goes back as before.',
        'only_stocked' => 'Only stocked items can be returned; if another line is wrong, reverse the whole purchase',
        'party_mismatch' => 'The supplier of the return must be the supplier of the purchase',
        'bad_line' => 'A return line does not match a line of the purchase',
        'no_qty' => 'Enter the quantity returned of at least one item',
        'nothing_left' => 'All goods of this purchase were already returned',
        'date_before_purchase' => 'The return date cannot be before the purchase date',
    ],

    'memo' => [
        'voucher' => 'Purchase return :number (:original)',
        'line' => 'Return: :item :qty :unit',
        'due' => 'Return :number: off what is owed',
        'difference' => 'Return :number: average cost difference',
    ],
];
