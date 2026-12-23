<?php

// M43.03 The work of a laundry (/panel/laundry_work). Added by hand (batch 27).

return [
    'title' => 'Work board',
    'intro' => 'Which order is due when, and where the clothes are now. One press moves the whole order one step on.',
    'nav' => ['board' => 'Board', 'scan' => 'By tag', 'uncollected' => 'Not collected', 'print' => 'Print', 'report' => 'Report', 'settings' => 'Steps of the work'],
    'groups' => ['late' => 'Late', 'today' => 'Due today', 'tomorrow' => 'Tomorrow', 'later' => 'Later', 'ready' => 'Ready to collect'],
    'states' => ['planned' => 'Taken in', 'active' => 'In work', 'ready' => 'Ready', 'delivered' => 'Handed over', 'cancelled' => 'Cancelled'],
    'steps' => ['marks' => 'Stain removal', 'wash' => 'Washing', 'dry' => 'Drying', 'iron' => 'Ironing', 'pack' => 'Folding and packing'],
    // Where a piece is now.
    'at' => ['marks' => 'Stain removal', 'wash' => 'Being washed', 'dry' => 'Drying', 'iron' => 'Being ironed', 'pack' => 'Being packed'],
    'pieces' => ['in' => 'Not started', 'working' => 'In work', 'done' => 'Ready', 'given' => 'Handed over', 'missing' => 'Not found so far', 'damaged' => 'Something is wrong'],
    // Buttons.
    'press' => ['marks' => 'To stain removal', 'wash' => 'To washing', 'dry' => 'To drying', 'iron' => 'To ironing', 'pack' => 'To packing', 'ready' => 'All ready', 'missing' => 'Cannot find it', 'damaged' => 'Something is wrong', 'found' => 'Found, or it is fine'],
    // What was done, in the history.
    'went' => ['marks' => 'went to stain removal', 'wash' => 'went to washing', 'dry' => 'went to drying', 'iron' => 'went to ironing', 'pack' => 'went to packing'],
    'kinds' => ['ready' => 'ready', 'give' => 'handed over', 'missing' => 'not found so far', 'damaged' => 'something is wrong', 'found' => 'in order again'],
    'express' => 'Express',
    'progress' => ':done of :all ready',
    'n_pieces' => ':n pieces',
    'ready_since' => 'Ready since :day',
    'days_ago' => ':n days ago',
    'order' => 'Order :n',
    'due' => 'Due: :when',
    'money_due' => 'Total :total, still to pay :due',
    'money_none' => 'Total :total, nothing left to pay',
    'look' => 'Look',
    'call' => 'Call',
    'bring' => 'Put on the delivery list',
    'order_page' => 'Page of the order',
    'steps_page' => 'All steps and what happened when',
    'new_order' => 'Take in clothes',
    'back_to_board' => 'Work board',
    'empty' => 'There are no clothes here now. Orders show here as soon as clothes are taken in.',
    'empty_part' => 'There is no order in this part now.',
    'all_of_part' => 'See all :count',

    'marked' => ['title' => 'To look for or talk about', 'help' => 'These pieces cannot be found so far, or something is wrong with them. The rest of the order can be handed over.', 'order_help' => 'When a piece is found or is fine, tick it above and press "Found, or it is fine". What the customer asks for goes on the page of claims.', 'claim' => 'Write down what the customer asks for :tag'],
    'each' => ['title' => 'Piece by piece', 'help' => 'Tick some of them and press a button below.', 'trouble' => 'Not found, or something is wrong'],
    'history' => ['title' => 'What happened when', 'none' => 'No step has begun yet.', 'undo' => 'Take this step back', 'undone' => 'Taken back by :name, :time', 'took' => 'collected by :name'],
    'scan' => ['title' => 'Move clothes on by tag', 'help' => 'Choose the step, then type or scan one tag after the other. The step stays.', 'tag_help' => 'For example 123-4. A barcode scanner works too.', 'example' => 'e.g. 123-4', 'button' => 'Move on', 'mine' => 'What you did last'],
    'uncollected' => ['short' => ':count orders have been ready for more than :days days.', 'help' => 'Ready for :days days or more and not collected yet. The oldest first.', 'none' => 'No order is waiting that long.'],
    'print' => ['title' => 'Work of today', 'button' => 'Print', 'empty' => 'No order is due today or tomorrow.', 'number' => 'Order', 'customer' => 'Customer', 'clothes' => 'Clothes', 'due' => 'When', 'done' => 'Ready'],
    'settings' => ['help' => 'Write the order of the steps your laundry has: 1, 2, 3. Leave a step empty if you do not have it.', 'save' => 'Save'],
    'fields' => ['tag' => 'Tag number', 'step' => 'Step', 'steps' => 'Steps', 'pieces' => 'Clothes', 'what' => 'What happened', 'note' => 'What happened (if you like)', 'person' => 'Who took them (if you like)', 'uncollected_days' => 'Days after which ready clothes count as not collected', 'trip_keep_months' => 'Months after which addresses of trips are deleted', 'new_name' => 'Name of the customer', 'new_mobile' => 'Mobile of the customer'],

    'give' => [
        'go' => 'Hand over', 'part' => 'Hand over some now', 'title' => 'Hand over: order :n', 'which' => 'Which clothes', 'none' => 'There is nothing here to hand over.',
        'not_done' => 'Please note: :where', 'missing' => 'Not found so far: :tags', 'person_help' => 'If somebody else comes for them, write the name.',
        'money' => 'Money', 'total' => 'Total', 'paid' => 'Paid before', 'credit' => 'The customer has with you', 'due' => 'To pay now', 'bill_now' => 'Handing over makes the bill of the whole order.', 'bill_page' => 'Go to the bill page for a discount or other details',
        'pay_help' => 'Left empty, all that is due is taken. Write 0 if nothing is paid now.',
        'trip' => 'These clothes are on the delivery list (:number). If the customer takes them here, cancel that first, so the delivery charge does not go on the bill.',
        'on_account' => 'If something stays unpaid', 'on_account_help' => 'To pay later, a name and a mobile are needed. Leave this empty if nothing stays unpaid.', 'button' => 'Handed over',
    ],

    'report' => [
        'by_word' => 'By', 'by' => ['day' => 'Day', 'step' => 'Step it is at now', 'member' => 'Who did it'],
        'cols' => ['taken' => 'Orders taken', 'pieces' => 'Pieces', 'ready' => 'Orders ready', 'in_time' => 'In time', 'late' => 'Late', 'share' => 'In time %', 'delivered' => 'All handed over', 'orders' => 'Orders', 'stepped' => 'Pieces moved to a step', 'done' => 'Pieces made ready', 'given' => 'Pieces handed over'],
        'help' => ['day' => 'Cancelled orders are left out. In time means ready by the time that was agreed.', 'step' => 'Clothes that are here now. Choosing other days does not change this list.', 'member' => 'By who pressed the button in the app, without steps that were taken back. No pay is worked out from this.'],
    ],
    'news' => ['title' => 'Work of the laundry today', 'today' => ':today orders are due today.', 'late' => ':late orders are over their day.', 'both' => ':today orders are due today, and :late are over their day.'],

    'done' => [
        'step' => 'Order :order :step.', 'ready' => 'Order :order is ready.', 'there' => 'Order :order was there already.', 'pieces' => ':count pieces: :what.', 'undone' => 'Taken back: :what.',
        'scanned' => ':tag :name: :what.', 'scan_there' => ':tag :name is at this step already.', 'given' => 'Order :order: some clothes were handed over, the others are still here.', 'given_all' => 'Order :order: all clothes were handed over.', 'settings' => 'The steps were saved.',
    ],
    'errors' => [
        'step' => 'This step is not on the list of your laundry now. Please open the page again.', 'given' => ':tag was handed over already.', 'damaged' => 'Something is written about :tag. If it is fine, press "Found, or it is fine" first.',
        'cancelled' => 'This order was cancelled.', 'none' => 'Tick at least one piece.', 'missing_first' => ':tag is written down as not found. If it is here again, write that first, then hand it over.', 'not_billed' => 'The bill comes first, then the clothes can be handed over.',
        'no_bill_right' => 'This order has no bill yet. Please ask somebody who can make bills.', 'already' => ':tag is written down like that already: :where.', 'not_marked' => 'Nothing is written about :tag.', 'nothing' => 'There is no step to take back.',
        'by_trip' => 'These clothes were delivered. To change that, use the page of the delivery.', 'changed' => 'Somebody changed something in the meantime. Look at the page and try again.', 'no_tag' => 'There is no tag ":tag". Write it like 123-4.',
        'no_steps' => 'Keep at least one step.', 'same_place' => 'Two steps have the same number.',
    ],
    // Audit log, in Bangla only.
    'audit' => ['given' => ':code: :count pieces handed over', 'missing' => ':code: :tag not found so far', 'damaged' => ':code: something is wrong with :tag', 'found' => ':code: :tag in order again', 'undone' => ':code: step taken back (:what)'],
];
