<?php

// M50.04 Big repairs of a building, M51.03 projects and events of a club (batch 31).
return [
    'event' => 'Event', 'project' => 'Project',
    'given' => 'Came in for it', 'from_flats' => 'Paid by the flats', 'spent' => 'Spent', 'left' => 'Left of the budget of :budget', 'over' => 'More than the budget of :budget',
    'by_heads' => 'By heading', 'list' => 'Costs written down', 'undo' => 'Take it back', 'taken_back' => 'taken back',
    'no_name' => 'Do not write the name of a person you helped. How many people and what for is enough, for example: blankets for 40 people.',
    'fields' => ['amount' => 'How much', 'day' => 'Date', 'account_id' => 'Paid from', 'fund_id' => 'Out of which fund', 'heading_id' => 'Which heading', 'words' => 'What for', 'party_id' => 'Shop or craftsman (if you like)', 'why' => 'Why you take it back', 'name' => 'Name', 'is_event' => 'Kind', 'place' => 'Where (if you like)', 'budget' => 'Budget', 'starts_on' => 'Begins on', 'ends_on' => 'Planned to end on', 'notes' => 'Anything else', 'started' => 'It has begun', 'on' => 'Date', 'reason' => 'Why', 'to' => 'Step'],
    'help' => ['budget' => 'Leave it empty when nothing was set.'],
    'done' => ['written' => 'A cost of :sum was written. Number :number.', 'undone' => ':number was taken back; the money is where it was.', 'moved' => ':name: :state.'],
    'report' => ['title' => 'Accounts', 'columns' => ['state' => 'State', 'budget' => 'Budget', 'given' => 'Came in', 'spent' => 'Spent'], 'note' => 'What was written in this time, taken from the books. The budget is that of the whole work.'],
    'audit' => ['created' => 'New work: :name', 'updated' => 'Work changed: :name'],
    
    'edit' => 'Change :name', 'not_found' => 'Nothing was found with this name.', 'search' => 'Name or number', 'look' => 'Search',
    'in_fund' => 'In :fund now',
    'cost' => 'Write a cost', 'print' => 'Print for the committee', 'no_costs' => 'No cost has been written for this work yet.', 'day' => 'From :from', 'days' => ':from to :until', 'next' => 'Change how the work stands', 'sure' => 'Yes, cancel it all the same',
    'steps' => [
        'planned' => ['active' => 'The work has begun', 'cancelled' => 'Cancel this work'],
        'active' => ['planned' => 'It has not begun, put it back', 'paused' => 'The work has stopped for now', 'completed' => 'The work is finished', 'cancelled' => 'Cancel this work'],
        'paused' => ['active' => 'It goes on again', 'completed' => 'The work is finished', 'cancelled' => 'Cancel this work'],
        'completed' => ['active' => 'Open it again'], 'cancelled' => ['planned' => 'Undo the cancelling'],
    ],
    'errors' => [
        'project' => 'This work was not found or has been cancelled.', 'party' => 'Choose a shop or craftsman from the list.', 'heading' => 'Choose from the list what the cost was for.',
        'fund' => 'This fund was not found or is not in use.', 'days' => 'The last day cannot be before the first.', 'day_late' => 'A day to come cannot be used here.', 'day_early' => 'The work began on :date. Choose that day or a later one.',
        'over' => 'This work now stands at: :state. Open it again first, then change it.', 'step' => 'It stands at ":from" now; this step is not possible from there.', 'reason' => 'Write in a few words why.',
        'booked' => 'Costs or gifts are written for this work. They stay in the accounts when it is cancelled.',
    ],
    'types' => [
        'building_work' => ['title' => 'Big repairs', 'list' => 'List of repairs', 'one' => 'Repair', 'intro' => 'See in one place what a big work such as the lift, the roof, painting or the water tank has cost and what is left.', 'new' => 'New repair', 'none' => 'No big repair has been written down yet.', 'name_help' => 'For example: new lift, leaking roof', 'words_help' => 'For example: rod and cement, pay of the mason', 'no_work' => 'On no big repair'],
        'club_program' => ['title' => 'Projects and events', 'list' => 'List of projects and events', 'one' => 'Project or event', 'intro' => 'See for each project or event what came in, what was spent and what is left of the budget.', 'new' => 'New project or event', 'none' => 'No project or event has been written down yet.', 'name_help' => 'For example: winter clothes, yearly sports', 'words_help' => 'For example: 200 blankets, stage and microphones', 'no_work' => 'On no project or event'],
    ],
];
