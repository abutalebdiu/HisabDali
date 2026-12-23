<?php

// M47.01 Clients and projects of a freelancer or an IT agency. Added by hand (batch 29).
return [
    'title' => 'Projects',
    'intro' => 'The name, client, price and days of each piece of work. Hours, invoices, costs and pay of the team are kept under it.',
    'new' => 'New project',
    'edit' => 'Change',
    'edit_title' => 'Change ":name"',
    'none' => 'No project yet. A name, a client and a start date are enough; the price can come later.',
    'none_here' => 'No project in this list.',
    'search' => 'Name, number or client',
    'nav' => ['clients' => 'Clients', 'projects' => 'Projects', 'time' => 'Hours', 'profit' => 'Profit', 'settings' => 'Settings'],
    'lists' => ['running' => 'Running', 'late' => 'Late', 'bill' => 'To invoice', 'planned' => 'Being agreed', 'handed' => 'Handed over', 'cancelled' => 'Cancelled'],
    'states' => ['planned' => 'Being agreed', 'active' => 'Running', 'paused' => 'Paused', 'completed' => 'Handed over', 'cancelled' => 'Cancelled'],
    'kinds' => ['fixed' => 'One price for the whole work', 'hourly' => 'By the hour', 'monthly' => 'A fixed sum each month'],
    'per' => ['hourly' => '/ hour', 'monthly' => '/ month'],
    'sources' => ['direct' => 'Direct', 'upwork' => 'Upwork', 'fiverr' => 'Fiverr', 'other' => 'Other'],
    'months' => [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'],
    'late_mark' => 'Late',
    'days_left' => ':n days left',
    'days_over' => ':n days over',
    'last_day' => 'Last day today',
    'price_open' => 'No price agreed yet',
    'first_price' => 'First price',

    'fields' => [
        'name' => 'Name of the work', 'party_id' => 'Client', 'client_name' => 'Name of the new client', 'client_mobile' => 'Mobile in Bangladesh', 'same_person' => 'Same client', 'email' => 'E-mail', 'country' => 'Country',
        'kind' => 'How it is priced', 'currency' => 'Currency', 'price' => 'Price', 'cap' => 'Most hours agreed', 'source' => 'Where the work came from', 'source_words' => 'Where from (own words)', 'starts_on' => 'Start date', 'ends_on' => 'Date to finish', 'started' => 'The work has started',
        'members' => 'Members (with a login)', 'people' => 'Others in the team', 'notes' => 'Notes',
    ],
    'help' => [
        'name' => 'For example: website of an online shop, logo design',
        'client_name' => 'Write the name when it is not in the list. A client abroad needs no mobile.',
        'price' => 'Of the whole work, of an hour or of a month, as picked above. Leave empty while it is not agreed.',
        'price_fixed' => 'An agreed price is changed on the page of the project, with a reason.',
        'cap' => 'Write it when it was agreed. For work with a sum each month these are the hours of a month.',
        'started' => 'Ticked: the work counts as running from the start date.',
        'notes' => 'Never write a password, a key or a secret code here. Keep those in an app made for passwords.',
        'people' => 'Those who stand as workers in the list of parties.',
    ],
    'form' => ['pick' => 'Pick from the list', 'new_client' => 'New client', 'more' => 'Team, hours and notes', 'same_yes' => 'Yes, this one'],

    'show' => [
        'agreed' => 'Price', 'received' => 'Received', 'due' => 'Due', 'to_bill' => 'To invoice', 'hours' => 'Hours worked', 'hours_cap' => 'of :cap hours', 'cap_over' => 'More hours than agreed.', 'team' => 'Team', 'no_team' => 'Nobody written down.',
        'from_to' => ':from to :to', 'from' => 'From :from', 'handed' => 'Handed over :date', 'cancelled' => 'Cancelled :date', 'source' => 'Came from', 'details' => 'About the work', 'client_page' => 'Page of the client', 'profit' => 'See the profit', 'invoice' => 'Make an invoice', 'write_time' => 'Write hours',
    ],
    'price' => ['title' => 'Change the price', 'new' => 'New price (:currency)', 'reason' => 'Why it changes', 'help' => 'Earlier invoices stay as they are.', 'history' => 'Earlier prices', 'line' => ':old to :new', 'line_first' => 'First price :new'],
    'milestones' => [
        'title' => 'Milestones', 'title_month' => 'Months', 'help' => 'Split big work: a name, a day and a price for each part. Tick it when done, then it can be invoiced.', 'none' => 'No milestone written.', 'add' => 'Add a milestone', 'change' => 'Change', 'done' => 'Done', 'undo' => 'Not done', 'remove' => 'Remove', 'remove_sure' => 'Remove this milestone?',
        'due' => 'By :date', 'done_on' => 'Done :date', 'billed' => 'On an invoice', 'late' => 'Late', 'sum' => 'All together :sum', 'differs' => 'All together :sum, while the price is :price.',
        'fields' => ['ms_name' => 'Name of the milestone', 'ms_due' => 'By which day', 'ms_price' => 'Price'],
    ],
    'bill' => [
        'title' => 'Make an invoice', 'intro' => 'What stands on no invoice yet. Tick what you want; it becomes a draft that you can still change before sending.', 'milestones' => 'Finished milestones', 'not_done' => 'Written as not done', 'months' => 'Sums of the months', 'time' => 'Hours worked', 'time_line' => ':hours, written :count times', 'until' => 'Until which day', 'look' => 'Show',
        'how' => 'Hours on the invoice', 'one' => 'All in one line', 'day' => 'A line for each day', 'rounded' => 'Each day is rounded up to :n minutes.', 'rest' => 'Rest of the whole price', 'nothing' => 'Nothing is left to invoice. Tick a milestone as done, or write hours.', 'make' => 'Make the draft', 'no_hour_price' => 'No price of an hour is written; it has to be put on the draft.',
        'waiting' => ':time are not approved yet and so not shown here.',
    ],
    'move' => [
        'title' => 'State of the work', 'active' => 'Start the work', 'resume' => 'Go on', 'planned' => 'Not started after all', 'back_planned' => 'Open again', 'paused' => 'Pause', 'completed' => 'Hand over', 'cancelled' => 'Cancel the project', 'back_active' => 'Work goes on',
        'fields' => ['on' => 'Day', 'reason' => 'Reason', 'sure' => 'Do it anyway'],
        'help' => ['completed' => 'Invoices, money and costs can still be written after this.', 'cancelled' => 'What was written stays; nothing is removed.', 'paused' => 'Invoices and costs can still be written.'],
        'booked' => 'Invoices, money or costs are written on this project. They stay.', 'sure' => 'Yes, I have looked at them',
    ],
    'clients' => [
        'title' => 'Clients', 'intro' => 'Who you work for: name, country, the currency they pay in, the address for the invoice.', 'new' => 'New client', 'edit' => 'Change details', 'none' => 'No client yet. Write one here, or just give the name when you write a new project.', 'search' => 'Name or mobile', 'projects' => 'Projects', 'no_projects' => 'No project yet.',
        'project_count' => ':n projects', 'running_count' => ':n running', 'account' => 'Page of the account', 'papers_in' => 'Papers in :lang', 'langs' => ['bn' => 'Bangla', 'en' => 'English'], 'lang_auto' => 'By the currency (English for a foreign one)', 'call' => 'Call',
        'fields' => ['client_name' => 'Name', 'client_mobile' => 'Mobile in Bangladesh', 'email' => 'E-mail', 'country' => 'Country', 'currency' => 'Currency they pay in', 'phone' => 'Phone abroad', 'bill_address' => 'Address for the invoice', 'tax_no' => 'Their tax or VAT number', 'paper_lang' => 'Language of papers', 'notes' => 'Notes', 'same_person' => 'Same client'],
        'help' => ['phone' => 'With the code of the country, for example +1 555 0100', 'client_mobile' => 'When there is one.', 'tax_no' => 'Printed on the invoice for clients who ask for it.'],
    ],
    'settings' => [
        'title' => 'Settings of freelance work', 'intro' => 'For all projects of this business.', 'projects' => 'Projects and hours', 'invoices' => 'Settings of invoices', 'own_projects' => 'A member sees only the own projects', 'own_projects_help' => 'When on, a person sees only the projects he or she works on. Whoever may change projects sees all.',
        'approve_first' => 'Hours come on an invoice after they were approved', 'approve_first_help' => 'When on, the hours of the team have to be looked at and approved first. Not needed when you work alone.', 'round_minutes' => 'Round the hours of a day up on the invoice', 'round_help' => 'With 15 minutes, 1 hour 5 minutes becomes 1 hour 15 minutes. The hours written stay as they are. Use it only when it was agreed with the client.', 'round' => ['0' => 'No, as written', '5' => '5 minutes', '15' => '15 minutes', '30' => '30 minutes'],
    ],
    'done' => [
        'created' => '":name" was written.', 'updated' => '":name" was changed.', 'moved' => '":name" is now: :state', 'price' => 'The price was changed.', 'milestone' => '":name" was written.', 'milestone_done' => '":name" is done.', 'milestone_undone' => '":name" is written as not done.', 'milestone_removed' => 'Removed.',
        'client' => '":name" was saved.', 'settings' => 'Saved.', 'draft' => 'A draft of the invoice is ready. Look at it, then send it.',
    ],
    'errors' => [
        'project' => 'Pick a project from the list.', 'over' => 'This project is now ":state". Open it again first.', 'step' => 'It cannot go from ":from" straight to ":to".', 'days' => 'The last day cannot be before the first.', 'day_late' => 'A day after today cannot be used.', 'day_early' => 'The day cannot be before :date.', 'reason' => 'Write a reason (at least 3 letters).',
        'still_open' => 'There are entries on this project. Look at them and tick the box.', 'client' => 'Pick a client, or write a name.', 'same_person' => '":name" is there already. Tick the box when it is this one; otherwise add something to the name.', 'mobile_taken' => 'This mobile belongs to ":name".', 'client_fixed' => 'Entries in the name of ":name" stand on this project, so the client cannot be changed.',
        'currency' => 'Pick a currency from the list.', 'currency_fixed' => 'Prices or entries in :currency stand on this project, so the currency cannot be changed.', 'kind_fixed' => 'There are entries already, so the way it is priced stays. Write a new project.', 'price' => 'The price has to be more than nothing.', 'member' => 'Pick from the people of this business.',
        'billed_already' => '":what" stands on an invoice and cannot be changed.', 'milestones_max' => 'A project cannot have more milestones than this.', 'milestone_gone' => 'This milestone is gone. Open the page again.', 'nothing_picked' => 'Pick at least one.', 'no_invoices' => 'Making invoices is switched off at the moment.', 'changed' => 'Something changed in the meantime. Please look again.',
    ],
    'audit' => [
        'created' => 'Project written: :name', 'updated' => 'Project changed: :name', 'price_changed' => ':name: price changed', 'client' => 'New client: :name', 'client_changed' => 'Details of the client changed: :name', 'milestone_added' => ':name: milestone added, :what', 'milestone_changed' => ':name: milestone changed, :what', 'milestone_done' => ':name: milestone done, :what',
        'milestone_undone' => ':name: milestone written as not done, :what', 'milestone_removed' => ':name: milestone removed, :what', 'settings' => ':count settings of freelance work changed',
    ],
];
