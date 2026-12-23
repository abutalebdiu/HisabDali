<?php

// M46.04 Paper and ink of a printing press, and what jobs cost. Added by hand (batch 29).

return [
    'title' => 'Paper and ink',
    'number' => 'Paper and ink entry :n',
    'nav' => ['list' => 'What is there', 'uses' => 'What was used', 'report' => 'Report', 'costs' => 'Cost of jobs', 'prices' => 'Rates of papers'],
    'kinds' => ['paper' => 'Paper', 'ink' => 'Ink', 'plate' => 'Plates', 'chemical' => 'Chemicals', 'other' => 'Other goods'],
    'units' => ['kg' => 'Kilogram', 'litre' => 'Litre', 'piece' => 'Piece'],
    'use_button' => 'Write what a job used',
    'none' => 'No paper or ink is kept in the stock yet. First add the goods below, then write a purchase or the opening stock.',
    'short_line' => ':n goods will not be enough for the jobs in hand.',
    'pack_line' => 'one :pack = :n :unit',
    'need' => 'Jobs in hand still need :qty.',
    'short' => 'Short by :qty.',
    'low' => 'Running low',
    'worth' => 'Worth all together',
    'buy' => 'Write a purchase',
    'opening' => 'Opening stock',
    'count' => 'Count',
    'card' => 'In and out',
    'of_voucher' => 'The paper and ink entry of this voucher',
    'papers' => [
        'title' => 'Papers of the price list that are not in the stock yet', 'help' => 'Check how many sheets a ream holds and press the button. Then the paper is counted in reams and sheets.', 'who' => 'To keep these in the stock you need the permission to add products.',
        'make' => 'Keep in stock', 'new' => 'New paper',
    ],
    'good' => [
        'title' => 'Add ink, plates or chemicals', 'name_help' => 'For example: :names', 'low_help' => 'Below this the list says "Running low". It may stay empty.',
        'other' => 'Already in the list of products?', 'other_help' => 'If you choose one, the name and the unit above are not needed.',
    ],
    'prices' => [
        'title' => 'Rates of papers after the last purchase', 'help' => 'The ticked papers get the new rate. Carriage that was added to the cost of the goods is in it. Estimates that are there keep their old rates.',
        'none' => 'No rate to change. Once a paper is bought at another price it shows here.', 'old' => 'Written now', 'new' => 'After the last purchase', 'day' => 'Bought: :date', 'take' => 'Take the ticked rates',
    ],
    'pick' => ['title' => 'Which job was it for?', 'none' => 'No job has been written yet.'],
    'form' => [
        'no_stock' => 'There is no paper or ink in the stock. If the customer brought the paper, write it below; else write the stock first:', 'from_estimate' => 'The sheets of the estimate stand here as a start. Write what was really used.', 'type' => 'Write only in the boxes of what was used.',
        'there' => ':qty there', 'more' => ':n more goods', 'spoilt' => 'Was some of it spoilt?', 'spoilt_words' => 'Why, for example: colours did not match', 'spoilt_help' => 'The spoilt ones are part of the quantity above.',
        'details' => 'Paper of the customer, or a note', 'own_help' => 'If the customer gave the paper, write in words what and how much. Nothing is taken out of the stock.', 'save' => 'Save',
    ],
    'uses' => [
        'none' => 'Nothing has been written yet.', 'of_job' => ':job: what was used', 'own' => 'Paper of the customer: :words', 'undone' => 'Taken back', 'spoilt' => 'spoilt :qty', 'worth' => 'Worth', 'voucher' => 'Voucher :number', 'by' => 'Written by :name, :time', 'undone_by' => 'Taken back by :name, :time. Reason: :reason',
        'undo' => 'Written wrongly, or paper came back?', 'undo_help' => 'Taking it back puts the paper and ink into the stock again. Then write it anew with the right quantity.', 'undo_button' => 'Take the entry back', 'again' => 'Correct and write again',
    ],
    'job' => ['title' => 'Paper and ink', 'plan' => 'Reckoned', 'used' => 'Used', 'own' => 'Paper of the customer', 'no_item' => 'This paper is not kept in the stock yet', 'none' => 'Nothing has been written yet.'],
    'cost' => [
        'title' => 'What this job cost', 'reckoned' => 'Reckoned', 'real' => 'Really', 'rows' => ['paper' => 'Paper and ink', 'outside' => 'Work done outside (reckoned: work after the printing)', 'other' => 'Other expenses (reckoned: plates, printing, wages and so on)', 'cost' => 'Total'],
        'price' => 'Price of the job, without VAT', 'left' => 'Left', 'not_in' => 'Salaries, rent and the cost of the machines of the press are not in this. Only what was written on this job counts.', 'other_qty' => 'The estimate was for :n pieces.', 'expense' => 'Write another expense of this job',
        'help' => 'Jobs taken in this time. The price is without VAT, the costs are read from the books. Salaries, rent and the cost of the machines of the press are not in them. A job without a price is not counted in the total of "Left".',
    ],
    'report' => ['by_word' => 'By', 'by' => ['job' => 'Job', 'item' => 'Month and item'], 'help_job' => 'Every job that used something in this time, with all it used. Sheets are of paper only.', 'help_item' => 'How much of each item was used in each month of this time.'],
    'columns' => ['job' => 'Job', 'reckoned' => 'Sheets reckoned', 'sheets' => 'Sheets used', 'spoilt' => 'Spoilt', 'percent' => 'Spoilt, percent', 'value' => 'Worth', 'month' => 'Month', 'item' => 'Item', 'used' => 'Used',
        'price' => 'Price, without VAT', 'paper' => 'Paper and ink', 'outside' => 'Work done outside', 'other' => 'Other expenses', 'cost' => 'Total cost', 'left' => 'Left', 'reckoned_cost' => 'Cost reckoned'],
    'fields' => ['kind' => 'Kind', 'item' => 'Item', 'item_id' => 'Item', 'name' => 'Name', 'unit' => 'Measured in', 'low' => 'Say so below', 'low_reams' => 'Say so below (reams)', 'ream' => 'Sheets in a ream', 'packs' => 'Reams', 'qty' => 'Quantity', 'spoilt' => 'Spoilt', 'spoilt_words' => 'Why spoilt',
        'own_words' => 'Paper the customer gave', 'note' => 'Note', 'store_id' => 'Store', 'day' => 'Day', 'reason' => 'Reason', 'job_id' => 'Job', 'paper_id' => 'Paper'],
    'done' => ['good' => ':name is on the list now. Next write a purchase or the opening stock.', 'paper' => ':name can now be counted in reams and sheets. Next write a purchase or the opening stock.', 'prices' => 'The rates of :n papers were changed.', 'used' => ':use was written.', 'undone' => ':use was taken back. The paper and ink are in the stock again.'],
    'errors' => [
        'form' => 'Open the page again and try once more.', 'day_ahead' => 'A day ahead cannot be used.', 'no_rows' => 'Write the quantity of at least one item, or the paper of the customer.', 'item' => 'This item is not in the stock.', 'same_item' => ':item is written twice. Write it in one place.',
        'whole' => ':item is counted in whole numbers. Write whole :unit.', 'spoilt_more' => ':item: more cannot be spoilt than was used.', 'spoilt_alone' => ':item: write how much was used in all too. The spoilt ones are part of it.', 'too_much' => ':item: the number is very large. Please check it.', 'store' => 'The store was not found.',
        'undone' => ':use was taken back already.', 'job_needed' => 'A voucher of paper and ink needs a printing job.', 'bad_line' => 'The store or the quantity is not right.', 'ream' => 'Write 1 to 1000 sheets for a ream.', 'name' => 'Write a name.', 'unit' => 'Choose what it is measured in.',
        'name_other' => 'There is another item called ":item" that is kept in another unit. Give another name, or choose that item on the page of the paper.', 'none_picked' => 'Tick at least one paper.', 'price_moved' => 'The price has changed again meanwhile. Look at the new rate and press again.',
    ],
    'audit' => ['used' => ':use: :n goods for job :job', 'undone' => ':use taken back: :reason', 'item' => 'Item of the press added: :name'],
];
