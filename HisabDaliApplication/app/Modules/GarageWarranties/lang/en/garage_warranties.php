<?php

// M84.05 Warranties of a garage and work that came back. Added by hand (batch 47).
return [
    'title' => 'Warranties',
    'intro' => 'The work a warranty was said for at the bill. With both days and km it ends with the one that comes first.',
    'whole' => 'The whole job',
    'until' => ['day' => 'until :day', 'km' => 'until the meter says :km km', 'both' => 'until :day or :km km, whichever comes first'],
    'covers' => ['labour' => 'Labour only', 'labour_parts' => 'Labour and parts'],
    'fields' => ['days' => 'How many days', 'km' => 'How many km', 'covers' => 'What it covers', 'words' => 'Anything else', 'warranty_id' => 'Under which warranty', 'lines' => 'Which work'],
    'tabs' => ['running' => 'Running', 'over' => 'Over'],
    'search' => 'Number of the vehicle or name of the customer',
    'none' => ['running' => 'No warranty is running now. Write one at the bill and it shows here.', 'over' => 'No warranty is over.', 'found' => 'Nothing found with this name or number.'],
    'job' => 'Job card :n', 'from' => 'from :day', 'meter' => 'The meter says :km km now', 'change' => 'Change',
    'km_unknown' => 'The meter is not known, please check the km.',
    'again' => 'This work came back',
    'bill' => [
        'title' => 'Warranty', 'help' => 'Leave it empty when there is none. Write days, km or both. With both it ends with the one that comes first.',
        'all' => 'For the whole job', 'lines' => 'A warranty of its own for some work', 'usual' => 'Filled in from your usual warranties. Have a look and change it where needed.',
        'no_km' => 'No km stand on the job card, so only days can be written here.', 'words_hint' => 'For example: not when water got in',
    ],
    'edit' => ['title' => 'Job card :n: warranty', 'help' => 'What was said at this bill. Empty both days and km and that warranty goes.'],
    'running' => ['title' => 'A warranty is running', 'note' => 'Whether the work of this time falls under it is for you to decide after a look.', 'none' => 'No warranty is running for this vehicle.'],
    'free' => [
        'title' => 'Work done under warranty', 'help' => 'After looking at the vehicle, tick the work you do under warranty. On the bill its price starts at zero.', 'no_warranty' => 'Free without a warranty',
        'save' => 'Keep', 'is' => 'Under warranty: :works', 'no_lines' => 'First write work and parts on the job card.',
    ],
    'back' => [
        'title' => 'Work that came back under warranty', 'intro' => 'Work that came back and was done under warranty.', 'none' => 'No work came back under warranty in this month.', 'month' => 'Month', 'show' => 'Show',
        'jobs' => 'Vehicles that came back: :n', 'cost' => 'Spent on parts: :sum', 'cost_help' => 'Only what the parts cost. The time of the mechanic is not in it. Parts out of the own stock are counted once the bill is made.',
        'works' => 'Which work', 'mechanics' => 'Who did it the first time', 'mechanics_help' => 'Work may also come back because of a part or the way of driving.', 'times' => ':n times', 'first' => 'First time job card :n',
    ],
    'done' => ['said' => 'The warranty is kept.', 'free' => 'Kept under warranty: :n.', 'free_none' => 'Written down: no work of this job card is under warranty.'],
    'errors' => [
        'no_meter' => 'No km stand on the job card. Write the km there, or give only days.', 'gone' => 'The bill is not there any more, so no warranty could be written.',
        'billed' => 'This job card has a bill already or is closed. It can be changed once the bill is taken back.', 'line' => 'The list of work has changed. Please tick again.', 'warranty' => 'This warranty is not of this vehicle or not there any more.', 'term_when' => 'Write days or km, one of them at least.', 'term_there' => ':name is on the list already.',
    ],
    'audit' => ['said' => 'Warranties written with the bill: :n', 'free' => 'Work kept under warranty on :code: :n'],
];
