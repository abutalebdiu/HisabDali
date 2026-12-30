<?php

// M84.02 Job cards of a garage. Added by hand (batch 47).
return [
    'title' => 'Job cards',
    'new' => 'New job card',
    'one' => 'Job card :n',
    'search' => 'Card number, vehicle number, name or mobile',
    'found' => 'Found for ":q"',
    'none' => 'There is no job card here.',
    'late' => 'The promised day is over',
    'late_link' => ':n vehicles are past their promised day',
    'promised' => 'Promised for :day',
    'no_promise' => 'No day promised',
    'days' => ':n days in the garage',
    'came_back' => 'Earlier work came back',
    'free' => 'Under warranty',
    'refused' => 'The customer did not want the work',
    'look_line' => 'Fee for looking at the vehicle',

    'nav' => ['label' => 'Pages of the garage', 'jobs' => 'Job cards', 'work' => 'Work today', 'vehicles' => 'Vehicles', 'works' => 'Usual work', 'settings' => 'Rules'],
    'tabs' => ['open' => 'In work', 'ready' => 'Ready', 'today' => 'Came today', 'delivered' => 'Handed back', 'cancelled' => 'Cancelled'],
    'steps' => ['taken' => 'Taken in', 'looking' => 'Being looked at', 'waiting_yes' => 'Waiting for the customer', 'working' => 'Being worked on', 'waiting_parts' => 'Waiting for parts', 'ready' => 'Ready', 'delivered' => 'Handed back', 'cancelled' => 'Cancelled'],
    'next' => ['looking' => 'Start looking', 'waiting_yes' => 'The customer was told', 'working' => 'Start the work', 'working_again' => 'Parts are here, go on', 'ready' => 'All work done, vehicle ready', 'back' => 'One step back', 'yes_first' => 'Write that the customer agrees before the work starts.', 'yes_office' => 'It is not written yet whether the customer agrees. Tell the office.', 'ready_help' => 'If something was not done, write "Not done" there first. All other work counts as done.', 'parts' => 'Parts needed'],
    'kinds' => ['labour' => 'Labour', 'part' => 'Part from the stock', 'outside' => 'Part from another shop', 'own' => 'Part the customer brought'],
    'how' => ['here' => 'In person', 'phone' => 'By phone', 'message' => 'By message', 'paper' => 'On signed paper'],
    'problem_states' => ['open' => 'To do', 'done' => 'Done', 'not_done' => 'Not done'],

    'fields' => [
        'km' => 'Km on the meter', 'km_ok' => 'The meter was changed or is not right', 'fuel' => 'Fuel or charge left', 'inside' => 'What was left in the vehicle', 'marks' => 'Marks or damage seen on it', 'taken_on' => 'Day it came', 'taken_time' => 'Time', 'promised_on' => 'Promised for', 'note' => 'Note',
        'problem' => 'Problem', 'words' => 'Problem, in the words of the customer', 'found' => 'What the mechanic found', 'reason' => 'Reason', 'works' => 'Usual work',
        'kind' => 'What', 'name' => 'Name', 'work_id' => 'Work from the list', 'item_id' => 'Part from the stock', 'qty' => 'How many or how much', 'unit' => 'Unit', 'price' => 'Price of one (taka)', 'problem_id' => 'For which problem',
        'agreed' => 'Agreed sum (taka)', 'how' => 'How it was said', 'said_by' => 'Who said it', 'said_on' => 'Day it was said', 'yes_words' => 'Anything else that was said', 'why' => 'Why not', 'fee' => 'Fee for looking (taka)', 'wait_words' => 'Which parts are needed',
        'given_on' => 'Day it went back', 'taken_by' => 'Who took it', 'free' => 'This is warranty work',
    ],

    'form' => [
        'vehicle' => 'Which vehicle', 'find' => 'Vehicle number (the last four digits are enough), name or mobile', 'nobody' => 'No such vehicle was found. Write a new one below.', 'other' => 'Another vehicle', 'new_vehicle' => 'New vehicle', 'owner' => 'Customer',
        'in_garage' => 'A job on this vehicle is still open:', 'warranty_new' => 'When earlier work comes back, open the new card from that card.',
        'problems' => 'What is wrong', 'problem_n' => 'Problem :n', 'more_problems' => 'More problems', 'works_help' => 'Tick what has to be done. Leave it empty if you do not know yet.',
        'last_km' => 'Last time it was :km km (:day).', 'came' => 'When it is taken in', 'more' => 'It came on an earlier day, note', 'inside_help' => 'For example: helmet, file of papers. Leave it empty when there is nothing.', 'save' => 'Open the job card', 'again' => 'The work of card :n came back.',
    ],

    'show' => [
        'print_slip' => 'Slip for the customer', 'print_estimate' => 'Paper of the estimate', 'change' => 'Change the card', 'work' => 'Page of the work', 'bill' => 'Bill and hand back', 'again' => 'This work came back', 'vehicle' => 'Page of the vehicle', 'customer' => 'Page of the customer', 'call' => 'Call',
        'problems' => 'Problems', 'add_problem' => 'Write another problem', 'found' => 'Found: :words', 'not_done' => 'Not done: :reason', 'taken' => 'Taken in on :day at :time', 'inside' => 'Left inside', 'marks' => 'Marks or damage', 'fuel' => 'Fuel or charge', 'earlier' => 'Earlier card :n', 'later' => 'Came back: card :n',
        'waits_for' => 'Needed: :words', 'steps' => 'What happened when', 'undone' => 'taken back', 'by_whom' => 'Opened by :name', 'why' => 'Reason: :reason', 'delivered' => 'Handed back on :day', 'taken_by' => 'Taken by: :name', 'owner_now' => 'The vehicle has another owner now. This card stays in the name of the earlier customer.',
        'due' => 'Still owed: :sum', 'paid' => 'Paid', 'text' => 'Text for the customer', 'text_help' => 'Copy it and send it from your own phone.',
    ],

    'lines' => [
        'title' => 'Work and parts', 'none' => 'No work and no parts are written yet.', 'sum' => 'Estimate', 'vat' => 'VAT', 'labour' => 'Labour', 'parts' => 'Parts', 'open' => ':n have no price yet', 'no_price' => 'No price yet', 'own' => 'The customer brought it', 'added' => 'added later', 'done' => 'done', 'dropped' => 'dropped',
        'add' => 'Add work or parts', 'add_labour' => 'Work (labour)', 'add_part' => 'Part from the stock', 'add_other' => 'Part from outside or from the customer', 'or_name' => 'Or in your own words', 'save' => 'Add', 'change' => 'Change', 'drop' => 'Drop', 'back' => 'Take it back in', 'here' => ':qty there', 'short' => 'In the stock: :qty',
        'price_help_work' => 'Left empty, the price of the list is used.', 'price_help_part' => 'Left empty, the selling price of the product is used.', 'price_help' => 'Leave it empty if you do not know it yet.', 'who' => 'Who does it',
        'stock_help' => 'Parts leave the stock when the bill is made.',
    ],

    'yes' => [
        'title' => 'Consent of the customer', 'waits' => 'It is not written yet whether the customer agrees.', 'more' => 'The customer agreed to up to :agreed. Now it is :sum. Ask again before the bill.', 'given' => ':day, :how: agreed to :sum', 'given_by' => 'said by :name', 'save' => 'The customer agrees', 'start' => 'Start the work', 'help' => 'Usually the same as the estimate. If the customer said something else, write that.', 'help_vat' => 'All the customer will pay, VAT with it. If the customer said something else, write that.', 'no_vat' => 'without VAT',
        'said_by_help' => 'Leave it empty when it was the customer.', 'no_title' => 'The customer does not want the work', 'no_help' => 'The vehicle goes back as it came. The work and parts on the card are dropped.', 'no' => 'Does not agree', 'fee_help' => 'Write what you take for looking at it, or leave it empty.',
    ],

    'give' => ['title' => 'Hand the vehicle back', 'nothing' => 'There is nothing to bill on this card.', 'bill_there' => 'The bill is made. Write here when the vehicle is taken.', 'save' => 'The vehicle was handed back', 'undo' => 'It was not handed back, written by mistake', 'taken_by_help' => 'Leave it empty when it was the customer.'],

    'work' => [
        'title' => 'Work today', 'none' => 'There is no work left now.', 'mine' => 'My work', 'others' => 'Other work', 'all' => 'All work', 'line_done' => 'Work done', 'line_undo' => 'Not finished', 'found_save' => 'Write it down', 'more' => 'There are :n more.', 'wait_save' => 'Wait for parts', 'open' => 'Open', 'not_done_save' => 'This was not done',
    ],

    'edit' => ['title' => 'Change job card :n'],
    'cancel' => ['title' => 'Cancel the card', 'help' => 'Cancel a card that was opened by mistake. When the customer does not want the work, press "Does not agree".', 'save' => 'Cancel the card'],

    'slip' => ['title' => 'Slip of the vehicle', 'customer' => 'Customer', 'vehicle' => 'Vehicle', 'kind' => 'Kind', 'km' => 'Meter', 'km_value' => ':km km', 'taken' => 'Taken in', 'problems' => 'Problems', 'inside' => 'Left inside', 'marks' => 'Marks or damage', 'fuel' => 'Fuel or charge', 'promised' => 'Promised for', 'estimate' => 'Estimate', 'estimate_open' => 'some prices are not known yet', 'keep' => 'Please bring this slip when you collect the vehicle.', 'papers' => ['a5' => 'A5 paper', 'thermal80' => '80 mm paper', 'thermal58' => '58 mm paper']],
    'estimate' => ['title' => 'Estimate', 'what' => 'Work and parts', 'qty' => 'Quantity', 'price' => 'Price', 'sum' => 'Taka', 'later' => 'To be told later', 'total' => 'Estimated total', 'vat' => 'VAT', 'vat_in' => 'VAT in it :sum', 'help' => 'This is not a bill. If more work is found once the vehicle is open, you will be told first.', 'help_free' => 'This is not a bill, only an idea of the cost.'],
    'text' => ['hello' => 'From :business', 'job' => 'Job card :n, vehicle :vehicle', 'line' => ':name: :sum', 'later' => 'price to be told later', 'vat' => 'VAT: :sum', 'total' => 'Estimated total: :sum', 'ask' => 'Please tell us whether we may do the work.', 'ready' => 'The vehicle is ready. You can collect it.', 'promised' => 'Promised for: :day'],

    'settings' => [
        'title' => 'Rules of the garage', 'ask_yes' => 'No work starts before the consent of the customer is written', 'more_title' => 'When the work gets more after the customer agreed', 'more' => ['any' => 'Ask again for any increase', 'taka' => 'No need to ask up to so many taka more', 'percent' => 'No need to ask up to so many percent more'], 'more_value' => 'How much (taka or percent)', 'more_help' => 'Leave it empty with the first choice.',
        'look_words' => 'Name of the fee for looking, when the work is not wanted', 'look_help' => 'Left empty it reads "Fee for looking at the vehicle". You write the sum each time.', 'slip_words' => 'Your own words at the bottom of the slip', 'slip_help' => 'For example: within how many days the vehicle has to be collected.',
    ],
    'works' => ['all_kinds' => 'All vehicles', 'kinds' => 'For which vehicles', 'kinds_help' => 'With none chosen it is for all vehicles.', 'none' => 'No work is written yet. Write once what you do again and again.', 'usual' => 'Add with one press', 'usual_help' => 'You put in the price yourself later.', 'off' => 'not in use', 'show_off' => 'Show work not in use (:n)', 'show_on' => 'Show work in use', 'turn_off' => 'Take off the list', 'turn_on' => 'Put into use again', 'no_price' => 'No price written', 'price' => 'Labour (taka)'],
    'usual' => ['Engine oil change', 'Brake shoe change', 'Puncture repair', 'Tuning', 'Clutch repair', 'Chain and sprocket change', 'Battery change', 'Headlight and wiring', 'Suspension work', 'Wash and cleaning'],

    'done' => ['created' => 'Job card :n is open.', 'changed' => 'The card was changed.', 'step' => 'Card :n: :step.', 'agreed' => 'The consent of the customer is written.', 'refused' => 'Written. The vehicle is ready to go back.', 'line' => ':name was added.', 'line_changed' => ':name was changed.', 'line_dropped' => ':name was dropped.', 'line_back' => ':name is back in.', 'line_done' => ':name is done.', 'line_undone' => ':name is not finished yet.', 'problem' => 'The problem is written.', 'delivered' => 'Card :n: the vehicle was handed back.', 'undelivered' => 'Card :n is "ready" again.', 'cancelled' => 'Card :n was cancelled.', 'settings' => 'The rules were saved.', 'work' => ':name was saved.'],

    'errors' => [
        'form' => 'Please open the page again and try once more.', 'vehicle' => 'The vehicle was not found. Please choose again.', 'parent' => 'A card can be opened this way only from work whose vehicle was handed back.', 'no_parent' => 'Warranty can be said only for work that came back.', 'problem' => 'Please write what is wrong.', 'many_problems' => 'One card holds at most :n problems.',
        'taken_on' => 'Choose today or one of the last :n days.', 'promised_on' => 'The promised day is the day it came or later, within a year.', 'given_on' => 'Choose a day from when it came until today.', 'not_ready' => 'The vehicle is not at "ready" yet.', 'bill_first' => 'Make the bill first, then write that the vehicle went back.',
        'state' => 'This card is at ":state" now and cannot be changed.', 'refused' => 'It is written that the customer did not want the work. To change it go one step back.', 'billed' => 'This card has a bill. To change it take the bill back first.', 'reason' => 'Please write a reason.', 'advance' => 'Money of the customer lies on this card. Give it back or settle it first.', 'outside' => 'Parts were bought elsewhere for this card. Write first that they went back or were cancelled.',
        'moved' => 'Somebody moved the card on in the meantime. Look at the page and press again.', 'yes_first' => 'Write the consent of the customer first.', 'nothing_back' => 'There is no step to take back.', 'wait_words' => 'Please write which parts are needed.',
        'agreed' => 'Please write the agreed sum.', 'how' => 'Please choose how it was said.', 'said_on' => 'Choose a day from when it came until today.',
        'kind' => 'Choose labour or parts.', 'line_name' => 'Please write the name of the work or part.', 'part' => 'Please choose a part from the stock.', 'work' => 'Please choose a work from the list.', 'qty' => 'Please write the quantity correctly.', 'price' => 'Please write the price correctly.', 'many_lines' => 'One card holds at most :n lines.', 'line_gone' => 'The line changed in the meantime. Please look at the page again.', 'not_done_reason' => 'Please write why it was not done.',
        'name_used' => '":name" is in the list already.', 'many_works' => 'The list holds at most :n kinds of work.', 'more_value' => 'Write up to how much. A percent is at most 100.',
    ],
    'audit' => ['created' => 'Job card opened: :code', 'updated' => 'Job card changed: :code', 'agreed' => 'Consent of the customer: :code (:how)', 'refused' => 'The customer did not want the work: :code', 'free' => 'Counted as warranty work: :code', 'not_free' => 'Not warranty work: :code', 'delivered' => 'Vehicle handed back: :code', 'undelivered' => 'Handing back undone: :code', 'cancelled' => 'Job card cancelled: :code', 'settings' => 'Rules of the garage changed (:count)', 'work' => 'List of work: :name', 'work_on' => 'Work in use again: :name', 'work_off' => 'Work taken off the list: :name'],
    'papers' => ['operation' => 'Job card :n'],
];
