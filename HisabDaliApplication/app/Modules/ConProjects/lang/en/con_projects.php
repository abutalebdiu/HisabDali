<?php

// M45.01 Projects of a contractor. Added by hand (batch 28).
return [
    'title' => 'Projects and sites',
    'intro' => 'Each job by name, client, contract sum, start and end. Costs, wages, materials and bills of the site gather under it.',
    'new' => 'New project',
    'edit' => 'Change',
    'edit_title' => 'Change ":name"',
    'none' => 'No project is written yet. A name, a client and the day of the start are enough to begin; the rest can come later.',
    'none_here' => 'There is no project in this list.',
    'search' => 'Name, number, client or address',
    'nav' => ['projects' => 'Projects', 'progress' => 'Progress of work', 'profit' => 'Profit and loss', 'settings' => 'Rules'],
    'lists' => ['running' => 'Running', 'late' => 'Past the end date', 'planned' => 'Not started', 'handed' => 'Handed over', 'over' => 'Finished or cancelled'],
    'states' => ['planned' => 'Not started', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Handed over', 'closed' => 'Finished', 'cancelled' => 'Cancelled'],
    'late_mark' => 'Past the end date',
    'days_left' => ':n days left',
    'days_over' => ':n days past',
    'last_day' => 'Today is the last day',
    'no_end' => 'No end date written',
    'contract_open' => 'Not agreed yet',
    'government' => 'Government work',
    'private' => 'Private work',

    'fields' => [
        'name' => 'Name of the job', 'party_id' => 'Client', 'client_name' => 'Name of a new client', 'client_mobile' => 'Mobile', 'same_person' => 'Same person', 'site_address' => 'Address of the site', 'district' => 'District', 'upazila' => 'Upazila',
        'contract' => 'Contract sum in all', 'starts_on' => 'Start', 'ends_on' => 'To be finished by', 'started' => 'Work has already started', 'is_government' => 'Government work', 'tender_no' => 'Tender number', 'work_order_no' => 'Work order number',
        'retention' => 'Kept back from each bill (%)', 'defects_months' => 'Time for defects (months)', 'manager_membership_id' => 'Looks after the site', 'notes' => 'Note',
        'budget_materials' => 'Materials', 'budget_wages' => 'Wages', 'budget_hire' => 'Hired machines and transport', 'budget_other' => 'Other',
    ],
    'help' => [
        'name' => 'For example: primary school building, house of Mr Rahman',
        'client_name' => 'Not in the list? Write the name. The mobile may stay empty.',
        'contract' => 'Leave it empty while it is not agreed. Extra work is written separately later.',
        'started' => 'Tick it and the work counts as running from the day of the start.',
        'retention' => 'As your contract says. The tender document PW3 for government works names 5% of each bill (source: bppa.gov.bd, 26 October 2025); look at your own contract.',
        'defects_months' => 'Months after the handover in which defects have to be mended, as your contract says.',
        'manager' => 'Who looks after the site. That person may write the progress of the own site.',
        'budget' => 'Only if you like. Then you see how much of the budget is spent.',
    ],
    'form' => ['main' => 'The job', 'client' => 'Client', 'pick' => 'Pick from the list', 'new_client' => 'A new client', 'place' => 'Place of the site', 'papers' => 'Tender, retention and who looks after it', 'budget' => 'Budget', 'nobody' => 'Nobody', 'same_yes' => 'Yes, the same person'],

    'show' => [
        'contract' => 'Contract', 'first' => 'First agreed', 'extra' => 'Extra work', 'billed' => 'Billed', 'left_to_bill' => 'Left to bill', 'over_billed' => 'Billed above the contract', 'cost' => 'Spent', 'budget' => 'Budget', 'work' => 'Work done',
        'days' => 'Time gone', 'from_to' => ':from to :to', 'from' => 'From :from', 'handed' => 'Handed over on :date', 'defects' => 'Defects to be mended until :date', 'closed' => 'Finished on :date', 'retention' => ':percent% kept back from each bill',
        'call' => 'Call', 'client_page' => 'Account of the client', 'profit' => 'See profit and loss', 'papers' => 'Contract, work order, drawings', 'details' => 'About the job', 'manager' => 'Looks after the site', 'place' => 'Place',
    ],
    'kinds' => ['materials' => 'Materials', 'wages' => 'Wages', 'hire' => 'Hired machines and transport', 'other' => 'Other', 'tax' => 'VAT and tax taken off', 'lost' => 'Security money not returned'],

    'move' => [
        'title' => 'State of the work', 'active' => 'Work starts', 'resume' => 'Work goes on', 'planned' => 'Mark as not started', 'back_planned' => 'Open it again', 'paused' => 'Pause the work', 'completed' => 'Hand over', 'closed' => 'Finish the project', 'cancelled' => 'Cancel the project', 'back_active' => 'Work goes on again', 'back_completed' => 'Open it again',
        'fields' => ['on' => 'Day', 'reason' => 'Reason', 'defects_until' => 'Last day for defects', 'sure' => 'I know and go on'],
        'help' => [
            'completed' => 'The day the client took the work over. Bills, payments and costs can still be written.', 'closed' => 'When all bills and securities are settled. Nothing new can be written then; it can be opened again if needed.',
            'cancelled' => 'Costs and bills already written stay; nothing is deleted.', 'paused' => 'Costs and bills can still be written.', 'defects_until' => 'Empty: worked out from the months of the contract.',
        ],
        'still' => 'Still open:', 'sure' => 'Yes, go on and leave these open',
    ],
    'still' => ['due' => 'Bills the client still owes', 'retention' => 'Retention held by the client', 'security' => 'Security money given', 'advance' => 'Advance of the client not taken off the bills yet', 'stock' => 'Materials lying on the site', 'wages' => 'Wages owed to workers', 'labour_advance' => 'Advances of workers not taken off yet'],

    'extra' => [
        'title' => 'Extra work, or less', 'help' => 'When the work grows or shrinks after the contract, write it here. The contract sum follows.', 'add' => 'Write it', 'none' => 'Nothing written yet.', 'more' => 'More work', 'less' => 'Less work', 'take_back' => 'Take back', 'taken_back' => 'Taken back: :reason',
        'fields' => ['extra_way' => 'What happened', 'extra_day' => 'Day', 'extra_what' => 'Which work', 'extra_amount' => 'Sum', 'extra_paper' => 'Number of the paper'],
    ],

    'progress' => [
        'title' => 'Progress of work', 'intro' => 'Write how much of the work is done, in percent, as you see it. Beside it stands how much of the time, the bills and the cost has gone.',
        'fields' => ['percent' => 'Work done (%)', 'on_day' => 'Day', 'note' => 'What was done', 'reason' => 'Why it is less'],
        'work' => 'Work', 'days' => 'Time', 'billed' => 'Billed (of the contract)', 'cost' => 'Cost (of the budget)', 'not_yet' => 'Not written', 'no_budget' => 'No budget written', 'no_contract' => 'No contract sum written', 'no_end' => 'No end date', 'as_of' => 'Written for :date',
        'ahead' => ':cost% of the budget is spent, but :work% of the work is done. Please go over the costs once.', 'write' => 'Write progress', 'save' => 'Save', 'reason_help' => 'Needed when it is less than before.', 'entries' => 'Earlier entries', 'none' => 'There is no open project.', 'no_entries' => 'Nothing written yet.', 'remove' => 'Delete',
        'remove_sure' => 'Delete this entry?', 'help' => 'This is an estimate by eye. No bill and no profit is worked out from it.',
    ],

    'settings' => [
        'title' => 'Rules for contracting', 'intro' => 'For all projects of this business.', 'sites' => 'Projects and progress', 'own_sites' => 'Members see only the site they look after', 'own_sites_help' => 'When on, everybody except the owner sees only the own sites, the manager of the office too. Off at the start.',
        'progress_warn' => 'Points the cost may be ahead of the work before it is said', 'progress_warn_help' => 'With 10: work 40%, cost 51% of the budget, and the page says so.',
    ],

    'done' => [
        'created' => '":name" is written.', 'updated' => '":name" is changed.', 'moved' => '":name" is now: :state', 'extra' => 'Written. The contract sum has changed.', 'extra_back' => 'Taken back. The contract sum is as before.', 'settings' => 'Saved.',
        'progress' => '":name": :percent% of the work written.', 'progress_removed' => 'The entry is deleted.',
    ],
    'errors' => [
        'over' => 'This project is ":state" now. Open it again before you write anything.', 'step' => 'It cannot go straight from ":from" to ":to".', 'days' => 'The end cannot be before the start.', 'day_late' => 'A day after today cannot be given.', 'day_early' => 'The day cannot be before :date.',
        'defects_early' => 'The last day for defects cannot be before the handover.', 'reason' => 'Write a reason (3 letters at least).', 'still_open' => 'Some things are still open. Look at them below and tick the box.', 'client' => 'Pick a client, or write a name.', 'same_person' => 'This mobile stands under ":name". Tick the box if it is the same person.',
        'client_fixed' => 'Bills or money of ":name" are written in this project, so the client cannot be changed.', 'manager' => 'Pick a member of this business.', 'no_contract' => 'Write the contract sum first, then the extra work.', 'extras_bigger' => 'The work taken out would be as much as the contract or more.',
        'extras_stand' => 'Extra work is written, so the contract sum cannot be empty.', 'less' => ':percent% is written before. Write a reason too when it is less.',
    ],
    'audit' => [
        'created' => 'Project written: :name', 'updated' => 'Project changed: :name', 'client' => 'New client: :name', 'extra' => ':name: more or less work in the contract, :what', 'extra_back' => ':name: more or less work taken back, :what', 'progress' => ':name: work :percent%', 'progress_removed' => ':name: an entry of progress was deleted', 'settings' => ':count rules of contracting changed',
    ],
];
