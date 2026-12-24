<?php

// M48.04 Costs of a mosque, building and repair (batch 30).
return [
    'title' => 'Costs of the mosque',
    'intro' => 'Press the button of the cost, write the sum, save.',
    'nav' => ['index' => 'Costs of the month', 'projects' => 'Building and repair'],
    'write' => 'What was paid for',
    'kinds' => ['electricity' => 'Electricity', 'water' => 'Water', 'repair' => 'Repairs', 'cleaning' => 'Cleaning', 'gathering' => 'Gathering', 'help' => 'Zakat or help given', 'building' => 'Building', 'other' => 'Another cost'],
    'before' => 'Month before', 'after' => 'Next month', 'total' => 'All costs', 'last' => ':sum the month before', 'this_month' => 'This month', 'month_before' => 'Month before',
    'by_heads' => 'By heading', 'by_funds' => 'By fund', 'list' => 'Costs written down', 'none' => 'No cost has been written for this month yet.',
    'undo' => 'Take it back', 'taken_back' => 'taken back',
    'no_name' => 'Do not write the name of the person you helped. How many people and what for is enough, for example: 3 families, for treatment.',
    'people_words' => ':n people',
    'bills' => ['title' => 'Regular bills', 'none' => 'No regular bill has to be paid now.', 'last' => 'Last day :day', 'pay' => 'Pay', 'add' => 'Add a regular bill', 'all' => 'All regular bills'],
    'fields' => [
        'amount' => 'How much', 'day' => 'Date', 'account_id' => 'Paid from', 'fund_id' => 'Which fund', 'heading_id' => 'Which heading', 'words' => 'What for', 'words_help' => 'What for, not to whom', 'people' => 'How many people', 'party_id' => 'Shop or craftsman (if you like)', 'project_id' => 'For which building or repair (if you like)',
        'why' => 'Why you take it back', 'name' => 'Name of the work', 'budget' => 'Budget', 'starts_on' => 'Begins on', 'ends_on' => 'Planned to end on', 'notes' => 'Anything else', 'started' => 'The work has begun', 'on' => 'Date', 'reason' => 'Why', 'to' => 'Step', 'kind' => 'What was paid for',
    ],
    'help' => ['words' => 'For example: bill of November, tap in the washing place', 'words_help' => 'For example: for treatment, winter clothes. Write no name.', 'name' => 'For example: roof of the first floor', 'budget' => 'Leave it empty when nothing was set.'],
    'projects' => [
        'intro' => 'See in one place what a big work has cost, what was given for it and what is left.',
        'new' => 'New work', 'edit' => 'Change :name', 'none' => 'No building or repair has been written down yet.', 'not_found' => 'Nothing was found with this name.', 'search' => 'Name or number', 'look' => 'Search',
        'spent' => 'Spent', 'given' => 'Given for this work', 'left' => 'Left of the budget of :budget', 'over' => 'More than the budget of :budget', 'in_fund' => 'In :fund now',
        'cost' => 'Write a cost', 'print' => 'Print for the committee', 'no_costs' => 'No cost has been written for this work yet.', 'day' => 'From :from', 'days' => ':from to :until', 'next' => 'Change how the work stands', 'sure' => 'Yes, cancel it all the same',
    ],
    'steps' => [
        'planned' => ['active' => 'The work has begun', 'cancelled' => 'Cancel this work'],
        'active' => ['planned' => 'It has not begun, put it back', 'paused' => 'The work has stopped for now', 'completed' => 'The work is finished', 'cancelled' => 'Cancel this work'],
        'paused' => ['active' => 'It goes on again', 'completed' => 'The work is finished', 'cancelled' => 'Cancel this work'],
        'completed' => ['active' => 'Open it again'], 'cancelled' => ['planned' => 'Undo the cancelling'],
    ],
    'done' => ['written' => 'A cost of :sum was written. Number :number.', 'undone' => ':number was taken back; the money is where it was.', 'moved' => ':name: :state.'],
    'errors' => [
        'project' => 'This work was not found or has been cancelled.', 'party' => 'Choose a shop or craftsman from the list.', 'heading' => 'Choose from the list what the cost was for.',
        'fund' => 'This fund was not found or is not in use.', 'days' => 'The last day cannot be before the first.', 'day_late' => 'A day to come cannot be used here.', 'day_early' => 'The work began on :date. Choose that day or a later one.',
        'over' => 'This work now stands at: :state. Open it again first, then change it.', 'step' => 'It stands at ":from" now; this step is not possible from there.', 'reason' => 'Write in a few words why.',
        'booked' => 'Costs or gifts are written for this work. They stay in the accounts when it is cancelled.',
    ],
    'audit' => ['created' => 'New building or repair: :name', 'updated' => 'Building or repair changed: :name'],
];
