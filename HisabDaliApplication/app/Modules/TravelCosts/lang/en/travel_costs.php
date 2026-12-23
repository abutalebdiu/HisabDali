<?php

// M44.05 Costs and profit of the groups of a travel agency, and a group that is cancelled. Added by hand (batch 28).
return [
    'title' => 'Costs and profit of packages',
    'intro' => 'What each group brings in, what tickets, hotels and visas cost, and what stays.',
    'new' => 'Write a cost',
    'kinds' => ['tickets' => 'Tickets and transport', 'stay' => 'Hotels and food', 'other' => 'Visas, guides and other'],
    'nav' => ['groups' => 'Accounts of groups', 'report' => 'Profit report', 'suppliers' => 'Owed to suppliers'],
    'show' => ['open' => 'Ahead and running', 'over' => 'Over', 'cancelled' => 'Cancelled', 'all' => 'All'],
    'search' => 'Name or number of a group', 'every_package' => 'All packages', 'none' => 'There is no group yet. First open a group in a package, then write its costs here.', 'to_packages' => 'Packages and groups',
    'columns' => [
        'people' => 'Travellers', 'income' => 'Income from bookings', 'kept' => 'Kept of cancelled bookings', 'air' => 'Earned on tickets sold apart', 'more' => 'Other income', 'tickets' => 'Tickets and transport', 'stay' => 'Hotels and food', 'other' => 'Visas, guides and other',
        'lost' => 'Lost by cancelling', 'extra' => 'Other costs', 'cost' => 'All costs', 'profit' => 'Profit', 'loss' => 'Loss', 'each' => 'Profit per traveller', 'percent' => 'Percent of income', 'left' => 'Still to come from customers', 'owed' => 'Still to pay to suppliers', 'held' => 'To give back for cancelled bookings',
    ],
    'so_far' => 'The group has not left yet. Income is the price of the bookings, costs are what is written so far. The profit changes with every booking and cost.',
    'only_agreed' => ':amount of it is the price of bookings and not income in the books yet.',
    'air_hidden' => 'Tickets were sold apart in the name of this group (:n). You may not see what they earned, so it is not counted here.',
    'air_rule' => 'Write tickets that are part of the package price here as a cost, under the name of who sold them to you. Tickets sold at a price of their own stand on the "Air tickets" page; do not write their buying price here again.',
    'air_n' => 'Tickets sold apart in the name of this group: :n.',
    'one' => [
        'title' => 'List of costs', 'none' => 'No cost is written for this group yet.', 'gone' => 'Taken back', 'people' => ':n people × :each', 'at_once' => 'No supplier is written', 'came_back' => ':amount came back', 'lost' => ':amount lost', 'cancel' => 'Cancel the group', 'result' => 'Account',
        'ahead' => 'Before it leaves, costs stand under "Paid ahead for journeys". When the journey begins, all of them become costs of the day of departure.', 'open_group' => 'Page of the group', 'no_people' => 'No bookings yet',
    ],
    'plan' => ['title' => 'Planned and real costs', 'help' => 'Only to compare. It does not go into the books.', 'each' => 'For each person', 'fixed' => 'Once for all', 'planned' => 'Planned', 'real' => 'Real', 'for' => 'Planned for :n people', 'more' => ':amount more', 'less' => ':amount less', 'even' => 'The same', 'edit' => 'Write planned costs', 'save' => 'Save'],
    'form' => [
        'who' => 'From whom', 'supplier_new' => 'New supplier', 'supplier_help' => 'No name is needed when all of it is paid now.', 'how_much' => 'How much', 'how_much_help' => 'Write how many people and the price for each, or only the whole sum.', 'paid' => 'Paid now', 'pay_all' => 'I paid all of it now',
        'paid_help' => 'Left empty, all of it is owed to the supplier.', 'save' => 'Save the cost', 'late' => 'The journey has begun, so this becomes a cost at once.', 'cancelled' => 'The group is cancelled, so this counts as lost on a cancelled package.',
        'penalty' => 'If a supplier asks for money because one traveller dropped out, that is a cost to write here too.',
    ],
    'fields' => [
        'group_id' => 'Group', 'kind' => 'Kind of cost', 'what' => 'What for', 'party_id' => 'Supplier', 'supplier_name' => 'Name', 'supplier_mobile' => 'Mobile', 'people' => 'How many people', 'each' => 'For each (taka)', 'total' => 'Whole sum', 'paid' => 'Sum paid', 'pay_all' => 'All of it', 'account_id' => 'Paid from',
        'day' => 'Date', 'note' => 'Note', 'form_key' => 'Form', 'back' => 'Comes back', 'lost' => 'Lost', 'reason' => 'Why', 'why' => 'Reason', 'give' => 'Customers', 'held' => 'Sum', 'into' => 'Where the money came',
    ],
    'cost' => [
        'open' => 'Still a cost', 'back' => 'Came back', 'lost' => 'Lost', 'voucher' => 'Voucher', 'back_title' => 'Write what came back or is lost', 'back_help' => 'When a room or a ticket is given back, write how much money comes back. What will not come back goes into the box for losses. The rest stays a cost.',
        'from_lost' => 'This cost is settled. If something more comes back later, write it here; it is taken off the loss.', 'supplier_account' => 'To the account of the supplier (taken off what we owe)', 'save_back' => 'Save', 'backs' => 'Came back and lost', 'undo' => 'Take back', 'reverse' => 'Take this cost back', 'reverse_help' => 'If it was written wrongly, take it back and write it again.',
        'again' => 'Write another one like this', 'by' => 'Written by :name',
    ],
    'suppliers' => ['intro' => 'Those the costs of groups were bought from. The sum is everything we owe them.', 'none' => 'No cost is written under a supplier yet.', 'n' => ':n costs in :groups groups', 'owed' => 'We owe', 'ahead' => 'Lies with them', 'even' => 'Nothing owed', 'pay' => 'Pay'],
    'report' => ['by' => 'Show by', 'by_group' => 'Group', 'by_package' => 'Package', 'ahead' => 'Also those still ahead', 'groups' => ':n groups', 'help' => 'The time is the day of departure of the group. Sums of groups that left come from the books; for the others income is the price of the bookings. Costs that name no group (office rent, pay) are not in here.'],
    'cancel' => [
        'title' => 'Cancel a group', 'intro' => 'Press one step after the other. You can stop in between and do the rest later.', 'not_told' => 'The software tells the customers nothing. Call them yourself from the list below.', 'left' => 'The group has left, so it cannot be cancelled any more. If something of a cost comes back, write it on the page of that cost.',
        'step_bookings' => '1. Cancel the bookings', 'bookings_help' => 'All bookings are cancelled at once with one reason, and no new ones are taken. What customers paid stays owed to them.', 'bookings_done' => 'No booking stands any more.', 'bookings_press' => 'Cancel all bookings', 'paid' => ':amount paid', 'nothing_paid' => 'Nothing paid', 'people' => ':n people',
        'step_money' => '2. Give customers their money back', 'money_help' => 'Tick those you gave their money back to now. No money is sent from here, it is only written down. To keep a part of it, use the page of the booking, one by one.', 'money_done' => 'No money of customers is left to give back.', 'money_press' => 'I gave it back to everybody ticked', 'money_sum' => 'Left to give back', 'one' => 'Open booking', 'call' => 'Call',
        'step_costs' => '3. Costs already written', 'costs_help' => 'Write for each cost what the supplier gives back. The rest is written as lost. A mistake can be taken back on the page of the cost.', 'costs_done' => 'No cost is left to settle.', 'costs_press' => 'Settle', 'open_sum' => 'Not settled yet',
        'step_group' => '4. Cancel the group', 'group_help' => 'The group can be cancelled once bookings and costs are settled. Money of customers can also be given back later.', 'group_wait' => 'First finish steps 1 and 3.', 'group_press' => 'Cancel the group', 'group_done' => 'The group is cancelled.', 'lost' => 'Lost so far', 'no_right' => 'You do not have the right for this step.',
    ],
    'partial' => ['title' => 'Costs and profit', 'open' => 'Whole account'],
    'mark' => 'Account of the group: :name',
    'settings_words' => 'Costs of a group count on the day of departure like its income, so that both stand in the same month. Until then they stand under "Paid ahead for journeys". Check with your accountant whether this is right.',
    'settled_anew' => 'Costs of the group changed',
    'done' => [
        'added' => 'A cost of :amount is written.', 'planned' => 'Planned costs are saved.', 'back' => 'Written. :back comes back, :lost is lost.', 'reversed' => 'The cost is taken back.', 'undone' => 'The entry is taken back.',
        'bookings' => ':n bookings are cancelled.', 'money' => 'Written: :amount given back to :n customers.', 'group' => 'The group is cancelled.',
    ],
    'errors' => [
        'form' => 'This form is too old. Open the page again.', 'kind' => 'Pick the kind of cost.', 'sum' => 'Write the sum.', 'sum_differs' => 'People times price comes to :amount. The whole sum does not match.', 'paid_more' => 'The sum paid cannot be more than :amount.', 'supplier' => 'When not all of it is paid, write whom we owe.',
        'supplier_gone' => 'The supplier was not found. Pick again.', 'account' => 'Pick where it was paid from.', 'what' => 'Write what the cost is for.', 'gone' => 'This cost was taken back.', 'nothing_open' => 'Nothing of this cost is left.', 'back_more' => 'It cannot be more than :amount.', 'back_account' => 'No supplier is written, so pick where the money came.',
        'done_first' => 'The costs of the journey were taken in together. To change them take back the cost itself, or set the group back to before it left.', 'backs_first' => 'Something of this cost came back or was lost. Take that back first.', 'later_first' => 'Money came back later out of this loss. Take back the later entry first.',
        'held_changed' => 'The sum for booking :code has changed meanwhile. Look at the page again.', 'nobody' => 'Tick whom you gave money back to.', 'group_state' => 'The group is ":state" now, so this step is not possible.',
        'voucher_group' => 'A voucher for a cost needs a group.', 'voucher_sums' => 'The two sides of the voucher do not match.',
    ],
    'audit' => ['planned' => 'Planned costs of a group changed: :name'],
];
