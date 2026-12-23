<?php

// M45.02 Costs of the sites of a contractor, in English. Added by hand (batch 28).

return [
    'title' => 'Costs of sites',
    'intro' => 'What each project cost: materials, wages, hired machines and the rest. Whatever page a cost was written on, it is here.',
    'new' => 'Record a cost',
    'total' => 'Total cost',
    'all_projects' => 'All projects',
    'none' => 'There is no project yet. Write down a project first, then you can record costs.',
    'new_project' => 'Write down a project',
    'over_note' => 'The project is :state. No new cost can be recorded.',
    'no_party' => 'No name written',
    'back_line' => 'Opposite entry of one taken back',
    'kinds' => ['materials' => 'Materials', 'wages' => 'Wages', 'hire' => 'Machines and transport', 'other' => 'Other', 'tax' => 'VAT and tax taken off bills', 'lost' => 'Security money not returned'],
    'pick' => ['hire' => 'Machine or vehicle', 'material' => 'Materials, used at once', 'other' => 'Other', 'heading' => 'Another heading'],
    'fields' => [
        'project_id' => 'Project', 'kind' => 'What kind of cost', 'account_id' => 'Heading', 'what' => 'What for', 'amount' => 'Amount in taka', 'paid' => 'Is it paid?', 'paid_now' => 'Paid now', 'payment_account_id' => 'Paid from', 'party_id' => 'To whom', 'party_name' => 'Not in the list? Write the name', 'day' => 'Date', 'note' => 'Note', 'receipt_no' => 'Receipt no.',
        'machine' => 'Which machine or vehicle', 'asset_id' => 'Choose it if it is your own', 'qty' => 'How long it worked', 'per' => 'Counted in', 'rate' => 'Rate', 'reason' => 'Reason', 'from' => 'From', 'to' => 'To',
    ],
    'columns' => ['day' => 'Date', 'kind' => 'Kind', 'heading' => 'Heading', 'said' => 'What for', 'party' => 'To whom', 'number' => 'Voucher', 'sum' => 'Amount'],
    'views' => ['lines' => 'All costs', 'month' => 'Month', 'party' => 'To whom', 'heading' => 'Heading', 'machine' => 'Machines'],
    'paid' => ['all' => 'All of it is paid', 'none' => 'It is owed', 'part' => 'Part of it is paid'],
    'per' => ['hour' => 'Hour', 'day' => 'Day', 'trip' => 'Trip', 'month' => 'Month'],
    'per_n' => ['hour' => ':n hours', 'day' => ':n days', 'trip' => ':n trips', 'month' => ':n months'],
    'form' => [
        'title' => 'Record a cost of a site', 'machine' => 'Machine and time', 'machine_help' => 'With the time and the rate the amount may stay empty; it is worked out. For your own machine the time alone is enough, and no cost is counted.',
        'who' => 'Paid to, or owed to', 'who_help' => 'A name is needed when something is owed. When all is paid it may stay empty.', 'more' => 'Receipt no., note', 'save' => 'Save the cost', 'latest' => 'Latest costs of this project', 'in_stock' => 'Materials that will lie on the site do not belong here: record the purchase from the page "Materials on sites"; they become a cost when they are used.',
        'wages' => 'To record wages by attendance', 'wages_link' => 'Attendance and wages of sites',
    ],
    'filter' => ['all_kinds' => 'All kinds', 'everybody' => 'Everybody', 'show' => 'Show'],
    'lines_none' => 'There is no cost here',
    'show' => [
        'title' => 'Cost :number', 'undone' => 'Taken back', 'undone_why' => 'Taken back by :name. Reason: :reason', 'due' => 'Owed', 'paid' => 'Paid', 'by' => 'Recorded by :name', 'voucher' => 'Open the voucher', 'time' => 'Time', 'rate' => 'Rate :rate per :per',
        'undo' => 'Take this cost back', 'undo_help' => 'The money and what is owed go back to where they were. The entry stays, marked as taken back.', 'undo_button' => 'Take back', 'not_whole' => 'This voucher holds costs of other work too, so it cannot be taken back here.',
    ],
    'machines' => ['title' => 'How long each machine worked', 'none' => 'No machine is recorded', 'own' => 'Own', 'unnamed' => 'No name written', 'times' => ':n times', 'own_days' => 'Days of own machines', 'own_help' => 'No cost is counted for these.', 'undo' => 'Take back'],
    'partial' => ['title' => 'Costs', 'none' => 'No cost is recorded yet', 'open' => 'All costs'],
    'done' => ['saved' => 'The cost is saved: :number', 'machine' => 'Saved: :machine', 'undone' => ':number is taken back', 'machine_undone' => 'It is taken back'],
    'audit' => ['machine' => 'Working time of :machine recorded on the site ":project"', 'machine_undone' => 'Working time of :machine taken back. Reason: :reason', 'party' => 'New name added with a cost of a site: :name'],
    'errors' => [
        'over' => 'The project ":project" is :state, so no cost can be recorded. Open the project again first.', 'day_ahead' => 'The date cannot be after today', 'amount' => 'Write the amount', 'amount_or_rate' => 'Write the amount, or both the time and the rate. If the machine is your own, choose it.', 'heading' => 'Choose the heading of the cost', 'paid_from' => 'Choose where the money came from',
        'paid_more' => 'More is paid than the whole amount', 'paid_now' => 'Write how much was paid now', 'owed_whom' => 'Choose who it is owed to, or write a name', 'party_there' => 'There is a ":name" in the list. If it is the same person, choose from the list; if not, add something to the name.', 'asset' => 'Choose your machine from the list', 'time' => 'Write how long it worked', 'not_whole' => 'Voucher :number holds costs of other work too, so it cannot be taken back here.',
    ],
];
