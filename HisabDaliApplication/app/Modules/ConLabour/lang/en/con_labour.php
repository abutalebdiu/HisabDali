<?php

// M45.03 Attendance, wages and gangs of a contractor. Added by hand (batch 28).

return [
    'title' => 'Attendance and wages',
    'intro' => 'Who worked on the site, what the wages come to, and who was paid what.',
    'menu' => 'Attendance and wages',
    'nav' => ['index' => 'Attendance', 'pay' => 'Pay wages', 'workers' => 'Workers and gangs', 'jobs' => 'Fixed price work', 'payments' => 'Money paid', 'report' => 'Report'],
    'trades' => [
        'mason' => 'Mason', 'helper' => 'Helper', 'rod' => 'Rod binder', 'carpenter' => 'Carpenter', 'painter' => 'Painter', 'electrician' => 'Electrician', 'plumber' => 'Plumber',
        'tiles' => 'Tile layer', 'welder' => 'Welder', 'earthwork' => 'Earth worker', 'sardar' => 'Gang leader (brings a team)', 'general' => 'Other work',
    ],
    'marks' => ['absent' => 'Absent', 'full' => 'Full day', 'half' => 'Half day'],
    'overtime' => 'Overtime (per hour)',
    'elsewhere' => 'other work',
    'job_states' => ['open' => 'Running', 'done' => 'Finished', 'cancelled' => 'Cancelled', 'all' => 'All'],
    'fields' => [
        'project_id' => 'Site', 'day' => 'Date', 'from' => 'From', 'date_to' => 'Until', 'until' => 'For work up to', 'work' => 'What was done', 'name' => 'Name', 'mobile' => 'Mobile (if any)', 'trade' => 'Kind of work', 'rate' => 'Wage of a day (taka)',
        'overtime' => 'Overtime (hours)', 'overtime_rate' => 'Per hour (taka)', 'note' => 'Note', 'mark' => 'Attendance', 'leader' => 'Gang leader', 'party_id' => 'Gang leader', 'headcount' => 'How many people', 'gang_rate' => 'Per person a day (taka)', 'what' => 'What work',
        'unit' => 'Unit', 'quantity' => 'Quantity', 'job_rate' => 'Price of a unit (taka)', 'total' => 'Whole price (taka)', 'amount' => 'Taka', 'account_id' => 'Paid from', 'off' => 'Taken off the advance', 'reason' => 'Reason', 'over' => 'Why it is more', 'kind' => 'Rate for', 'pay' => 'Wages', 'form_key' => 'Form', 'to' => 'State', 'yes' => 'Yes',
    ],
    'buttons' => [
        'today' => 'Attendance of today', 'sheet' => 'Write attendance', 'open' => 'Open', 'copy' => 'Same as the last day', 'save' => 'Save attendance', 'save_yes' => 'Yes, save it', 'show' => 'Show', 'add_worker' => 'Add a worker', 'add' => 'Add', 'change' => 'Change', 'cancel_row' => 'Cancel this attendance', 'keep' => 'Save',
        'job' => 'Give fixed price work', 'job_save' => 'Save the work', 'work' => 'Write work done', 'job_done' => 'Work finished', 'job_open' => 'Open again', 'job_cancel' => 'Cancel the agreement', 'pay' => 'Pay wages', 'pay_now' => 'Paid, write it down', 'undo' => 'Written by mistake, take back', 'undo_all' => 'Take all of them back',
        'paper' => 'Wage sheet', 'archive' => 'No longer comes to work', 'restore' => 'Take on again', 'all_full' => 'Everybody full day', 'all_absent' => 'Nobody', 'gang_more' => 'Gangs',
    ],
    'here_today' => 'On site today', 'people_n' => ':n people', 'days_n' => ':n days', 'hours_n' => ':n hours', 'wage' => 'Wages', 'owed' => 'Wages owed', 'over_paid' => 'Paid too much', 'nothing_owed' => 'Nothing owed', 'wages' => 'Wages in all', 'per_day' => ':sum a day', 'no_rate' => 'No rate yet',
    'every_site' => 'Every site', 'every_trade' => 'Every kind', 'this_week' => 'In this time', 'none' => 'No attendance is written for this time.', 'no_site' => 'A running project is needed first.', 'to_projects' => 'Projects', 'no_workers' => 'No worker is on the list yet. Add the names first, then the attendance.',
    'sheet' => [
        'title' => 'Attendance', 'people' => 'Who came', 'others' => 'Other workers (:n)', 'more' => 'Rate and overtime', 'gangs' => 'Gangs', 'gangs_help' => 'Write how many people of each kind of work came. The wages go to the name of the leader.', 'total' => 'Total',
        'there' => 'Written for this day: :n people', 'there_link' => 'See what is written', 'before' => 'Those who were here in the last days are set to a full day. Press "Absent" for who did not come.', 'copied' => 'The attendance of :date is filled in. Check it and save.', 'is_there' => 'Already written', 'elsewhere' => 'Written at another site on this day',
        'warnings' => 'Please look at this once', 'yes' => 'Yes, it is right, save it', 'usual' => 'Usual rate :sum',
    ],
    'warnings' => ['there' => ':name is already written on :date at ":where": :days.', 'gang_there' => 'The gang of :name is already written on :date at ":where".'],
    'row' => ['title' => 'Change attendance', 'help' => 'The old wage is taken out and the new one put in. Money already paid stays as it is.', 'cancel_help' => 'Cancel it when it was written by mistake. The wage leaves the books.', 'cancelled' => 'Cancelled'],
    'day' => ['none' => 'No attendance is written for this day.', 'by' => 'Written by :name', 'gang' => 'Gang', 'measured' => 'Work done of a fixed price'],
    'workers' => [
        'title' => 'Workers and gang leaders', 'search' => 'Search by name', 'all' => 'Everybody', 'owed' => 'Owed', 'left' => 'No longer come', 'advance' => 'With an advance', 'advance_total' => 'Advances out in all', 'none' => 'Nobody here.', 'same' => 'Yes, add this person as a worker', 'rate_help' => 'Filled in on the attendance. A change leaves older entries as they are.', 'month' => 'This month', 'last' => 'Last work', 'jobs' => 'Fixed price work', 'payments' => 'What was paid',
        'rates' => 'Rates', 'rates_help' => 'What the gang asks for a person of each kind of work, and what an hour of overtime costs. Leave it empty to remove a rate.', 'change' => 'Change name and wage', 'no_mobile' => 'No mobile written', 'undone' => 'Taken back', 'total' => 'Owed to everybody',
    ],
    'jobs' => [
        'title' => 'Fixed price work of gangs', 'intro' => 'Work given for an agreed price. The leader is owed for as much as is done.', 'none' => 'No work here.', 'agreed' => 'Agreed price', 'done' => 'Work done', 'paid' => 'Paid', 'owed' => 'Still to pay', 'left' => 'Work left', 'over' => 'More than agreed',
        'price_help' => 'Give a quantity and the price of a unit, or only the whole price.', 'works' => 'Work done', 'no_works' => 'No work has been measured yet.', 'over_yes' => 'Yes, more work was done than agreed', 'order' => 'Money given counts for the oldest work first.', 'cancel_help' => 'An agreement can be cancelled while no work of it is written.', 'by_rate' => 'Worked out from the price of a unit: :sum',
        'units_hint' => 'For example: square feet, cubic feet, running feet', 'what_hint' => 'For example: brickwork of the first floor',
    ],
    'pay' => [
        'title' => 'Pay wages', 'help' => 'Leave the people you paid ticked, check the sums, then write it down.', 'none' => 'No wages are owed to anybody.', 'total' => 'Total', 'advance' => 'More than is owed cannot be written here. For money before the work, press "Give an advance" on the page of the worker; on the day of wages it can be taken off here.', 'off' => 'Advance left :sum, taken off now',
        'filter' => 'People of which site', 'pick' => 'Paid to :name',
    ],
    'payments' => ['title' => 'Money paid', 'none' => 'No wages have been written as paid yet.', 'one' => 'Wages paid', 'undo_help' => 'Take it back when it was written by mistake. The money returns to the account and the wages are owed again, and what was taken off advances stands as before.', 'from' => 'Paid from'],
    'advance' => [
        'title' => 'Advances', 'left' => 'Advance left', 'site' => 'Advances given for this site, not taken off yet', 'help' => 'Money given before the work. It can be taken off when wages are paid.', 'employee' => 'This is an employee with a salary. Advances are written on the page of employees.',
        'advance' => 'Give an advance', 'advance_press' => 'The advance is given, write it', 'advance_account' => 'Paid from', 'advance_back' => 'Take money back', 'advance_back_press' => 'The money came back, write it', 'advance_back_account' => 'Kept in', 'for_site' => 'For the work of which site', 'no_site' => 'No site in particular',
        'kinds' => ['given' => 'Advance given', 'taken' => 'Taken off wages', 'back' => 'Money given back'],
    ],
    'memo' => ['given' => 'Advance of a worker: :name', 'taken' => 'Advance taken off wages: :name', 'back' => 'Advance come back: :name'],
    'paper' => ['title' => 'Wage sheet', 'no' => 'No.', 'name' => 'Name', 'days' => 'Days', 'hours' => 'Overtime', 'jobs' => 'Fixed price', 'total' => 'Wages of this time', 'owed' => 'Owed until today', 'advance' => 'Advance left', 'sign' => 'Signature', 'sum' => 'Total', 'site' => 'Site', 'paid_by' => 'Paid by', 'seen_by' => 'Checked by', 'none' => 'No work is written for this time.'],
    'report' => ['by' => ['person' => 'By worker', 'project' => 'By site', 'month' => 'By month'], 'note' => 'The wages match the books. What is owed is of today, over all sites.'],
    'columns' => ['person' => 'Worker', 'project' => 'Site', 'month' => 'Month', 'days' => 'Days', 'hours' => 'Overtime hours', 'day_paisa' => 'Day wages', 'overtime_paisa' => 'Overtime', 'job_paisa' => 'Fixed price work', 'total' => 'Wages in all', 'advance' => 'Advance left', 'owed' => 'Owed today'],
    'done' => [
        'sheet' => 'Attendance saved: :count people, wages :sum.', 'changed' => 'Attendance changed.', 'cancelled' => 'Cancelled.', 'worker' => ':name is on the list.', 'saved' => 'Saved.', 'archived' => ':name is off the list.', 'restored' => ':name is on the list again.',
        'job' => 'The work is written down.', 'work' => 'Work done is written down.', 'job_done' => 'The work is finished.', 'job_open' => 'The work runs again.', 'job_cancelled' => 'The agreement is cancelled.', 'paid' => 'Written: :count people were paid :sum in all.', 'paid_off' => 'Taken off advances: :sum.', 'advance' => 'The advance is written.', 'advance_back' => 'The money that came back is written.', 'advance_undone' => 'This entry was taken back.', 'payment_undone' => 'Taken back. The wages are owed again.',
    ],
    'reasons' => ['changed' => 'Attendance changed'],
    'audit' => [
        'rate' => 'Rate of :name changed: :kind', 'worker_added' => 'Worker added: :name (:trade)', 'archived' => 'Worker off the list: :name', 'restored' => 'Worker on the list again: :name', 'sheet' => 'Attendance: :project, :date, :count people', 'changed' => 'Attendance changed: :name, :date', 'cancelled' => 'Attendance cancelled: :name, :date',
        'job' => 'Fixed price work given: :name, :what', 'work' => 'Work done: :name, :what, :date', 'work_over' => 'More work than agreed: :name, :what, :date', 'job_state' => 'Fixed price work :what: :state', 'paid' => 'Wages paid: :count people, :date', 'advance_given' => 'Advance to a worker: :name, :date', 'advance_back' => 'Advance of a worker came back: :name, :date', 'advance_undone' => 'Entry of an advance taken back: :name, :date', 'payment_undone' => 'Payment of wages taken back: :name',
    ],
    'errors' => [
        'nobody' => 'Nobody was marked as present.', 'project_over' => '":project" is :state, so nothing new can be written.', 'not_worker' => 'Somebody here is not on the list. Please open the page again.', 'no_rate' => 'No wage of a day is written for :name. Ask somebody who may set wages.', 'no_overtime_rate' => 'What an hour of overtime of :name costs is not written.',
        'no_gang_rate' => 'No rate is written for :trade in the gang of :name.', 'trade_missing' => 'Choose the kind of work.', 'row_cancelled' => 'This was cancelled already.', 'row_of_job' => 'This is part of fixed price work. Cancel it and write it again.',
        'already_worker' => ':name is on the list of workers already.', 'mobile_taken' => 'This number belongs to ":name". If it is the same person, tick below and save again.', 'mobile_taken_other' => 'This number belongs to ":name".', 'has_balance' => ':sum of :name is still to be settled. Settle it first.',
        'quantity_missing' => 'Write the quantity.', 'price_missing' => 'Write the whole price, or a quantity and the price of a unit.', 'job_closed' => 'This work is not running any more.', 'sum_missing' => 'Write how much work was done.', 'over_agreed' => 'This is :sum more than agreed. If more work was done, tick the box and write why.', 'job_step' => 'The state of this work has changed meanwhile. Please open the page again.', 'job_has_work' => 'Work of this agreement is written down, so it cannot be cancelled. You can write it as finished.',
        'nobody_paid' => 'Nobody was chosen to be paid.', 'more_than_owed' => ':name is owed :owed; more cannot be paid here. Write money before the work as an advance on the page of the worker.', 'has_advance' => ':name still has an advance of :sum. Settle it first.', 'more_than_advance' => 'On :date the advance left of :name is :left; more cannot be written.', 'is_employee' => ':name is an employee with a salary. Write the advance on the page of employees.', 'account' => 'Choose an account of cash, a bank or a mobile wallet.', 'worker_left' => ':name no longer comes to work. Put the name back on the list first.', 'advance_site' => 'Choose the site this money is for.', 'advance_undone' => 'This was taken back already.', 'advance_used' => 'Some of this advance of :name was taken off or came back meanwhile. Take that back first.', 'payment_undone' => 'This money was taken back already.', 'payment_linked' => 'This was paid with an attendance. Change it there.',
    ],
];
