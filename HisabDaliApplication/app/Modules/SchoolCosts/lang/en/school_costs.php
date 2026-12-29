<?php

/** M73.05 Costs of a school or madrasa, and its income and costs by month and fund. Added by hand (batch 43). */
return [
    'title' => 'Costs of the institution',
    'intro' => 'Press the button of the cost, write how much, save.',
    'nav' => ['index' => 'Costs of a month', 'report' => 'Income and costs', 'funds' => 'Separate funds', 'pay' => 'Pay'],
    'write' => 'What did you spend on?',
    'kinds' => ['food' => 'Boarding and food', 'lesson' => 'Exams and books', 'power' => 'Electricity and gas', 'rent' => 'Rent', 'repair' => 'Repairs', 'office' => 'Office', 'event' => 'Events', 'other' => 'Another cost'],
    'food_cost' => 'Write a cost of food',
    'pay' => ['now' => 'Paid now', 'owed' => 'Still owed'],
    'before' => 'Month before', 'after' => 'Next month', 'total' => 'All costs', 'last' => ':sum in the month before', 'this_month' => 'This month', 'month_before' => 'Month before',
    'by_heads' => 'By heading', 'by_funds' => 'By fund', 'list' => 'Costs written', 'none' => 'No cost is written in this month yet.',
    'pay_apart' => 'The pay of teachers and staff is not in here; it has a page of its own.',
    'undo' => 'Take it back', 'taken_back' => 'Taken back', 'owed' => ':sum still owed',
    'fields' => ['amount' => 'How much', 'day' => 'Day', 'pay' => 'Was it paid?', 'account_id' => 'Paid from', 'fund_id' => 'Fund', 'heading_id' => 'Heading', 'words' => 'What for', 'party_id' => 'Which shop or person', 'who' => 'Or write a new name', 'why' => 'Why take it back', 'kind' => 'Kind of cost', 'form_key' => 'Form'],
    'help' => ['words' => 'For example: 2 sacks of rice, the November bill. Do not write the name of a student.', 'who' => 'When it is still owed, we need to know to whom. When it is paid now you may leave it empty.'],
    'done' => ['written' => 'A cost of :sum is written. Number :number.', 'undone' => ':number was taken back, the money is where it was.'],
    'report' => [
        'by' => 'By', 'columns' => ['month' => 'Month', 'fund' => 'Fund', 'fees' => 'Fees of students', 'gifts' => 'Donations and grants', 'income' => 'Other income', 'costs' => 'Costs', 'pay' => 'Pay', 'left' => 'Left over'],
        'note' => 'Fees and donations count for the day the money came, costs for the day they are dated (also when still owed), pay for its day in the books.', 'fund_pay' => 'Pay given out of a fund counts for that fund and is taken off the pay of the general fund. When pay of an earlier month is given in this time, the pay of the general fund can therefore be below zero.', 'part' => 'What you may not see is not in here, so "Left over" is not shown either.',
    ],
    'errors' => ['heading' => 'Choose the heading of this cost from the list.', 'account' => 'Choose where the money was paid from.', 'supplier' => 'Choose the shop from the list or write a name.', 'who' => 'When it is still owed, write to whom.', 'not_yours' => 'You can only take back what you wrote yourself today. Ask the owner or manager for anything else.'],
];
