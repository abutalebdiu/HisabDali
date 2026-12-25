<?php

// M55.06 The costs of the houses of a landlord. Added by hand (batch 34).

return [
    'title' => 'Costs of the houses',
    'help' => 'Guard, cleaning, electricity of the stairs, paint, repairs: what you paid for which house.',
    'add' => 'Write a cost',
    'total' => 'This month in all',
    'none' => 'No cost is written in this month.',
    'before' => 'Month before',
    'after' => 'Next month',
    'more' => 'Things bought on credit, or several headings at once, can be written on the page of all expenses: choose the house there under assets.',
    'more_link' => 'Page of all expenses',
    'repair' => 'Cost of a repair',
    'tax' => 'Tax',
    'receipt' => 'Picture of the receipt',
    'kinds' => ['repair' => 'Repair', 'guard' => 'Guard', 'cleaning' => 'Cleaning', 'power' => 'Electricity, gas, water', 'paint' => 'Paint', 'insurance' => 'Insurance', 'other' => 'Other'],
    'form' => [
        'new' => 'Cost of a house', 'repair' => 'Cost of a repair', 'edit' => 'Put a cost right', 'heading' => 'Which heading, if "Other"', 'who' => 'Name of the workman, shop or person. It can stay empty.', 'words' => 'For example: pay for December', 'photo' => 'If you have one. Pictures are kept locked.', 'photo_new' => 'There is a picture. A new one takes its place.',
        'again' => 'Save and write another', 'undo' => 'Undo this cost', 'undo_help' => 'If it was written by mistake. The money goes back to the account.',
    ],
    'fields' => ['sum' => 'How much', 'kind' => 'What for', 'place' => 'Which house or flat', 'heading_id' => 'Heading', 'day' => 'Paid on', 'account_id' => 'Paid from', 'who' => 'Paid to', 'words' => 'Note', 'photo' => 'Picture of the receipt', 'why' => 'Why'],
    'columns' => ['day' => 'Date', 'place' => 'Where', 'heads' => 'Heading', 'who' => 'Paid to', 'words' => 'Note', 'sum' => 'Taka'],
    'done' => ['written' => 'A cost of :sum is written.', 'corrected' => 'The cost is put right.', 'undone' => 'The cost is undone.'],
    'reasons' => ['corrected' => 'Cost of a house put right', 'wrong' => 'It was written by mistake', 'twice' => 'It was written twice', 'returned' => 'The money came back'],
    'errors' => [
        'place' => 'Choose the house or flat it was for.', 'heading' => 'Choose a heading for the cost.', 'account' => 'Choose where the money came from.', 'gone' => 'This cost was put right or undone already.',
        'not_plain' => 'This cost was written on another page and has to be changed there.', 'not_yours' => 'You may not change this. You can change what you wrote yourself today; for older ones ask the owner.', 'photo' => 'The picture could not be kept. Use a JPG, PNG or WebP picture of 8 MB at most.',
    ],
    'audit' => ['printed' => 'List of costs of the houses printed', 'exported' => 'List of costs of the houses taken as a file'],
];
