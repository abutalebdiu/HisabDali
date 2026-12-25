<?php

// M54.02 The own page of a member of a mess, in English. Added by hand (batch 33).

return [
    'title' => 'My meals and account',
    'fields' => ['from' => 'From', 'until' => 'Until'],
    'manager' => 'Manager: :name',
    'nobody' => ['text' => 'Your login is not joined to a name in the list of members yet.', 'ask' => 'Please tell the manager. When it is done, your meals and your account show here.', 'owner' => 'If you live in the mess yourself, add yourself on the page of members.', 'to_members' => 'Page of members'],
    'left' => 'You were in the mess until :day. Your earlier meals and account are below.',
    'day' => ['today' => 'Today', 'tomorrow' => 'Tomorrow', 'save' => 'Save', 'until' => 'Can be changed until :time today.', 'until_any' => 'Can be changed until the manager has checked it.', 'guests' => 'Any guests?', 'guest_help' => 'Guest meals are added to your account.', 'mine' => 'Written by you', 'usual' => 'Your ordinary meals', 'sheet' => 'Written by the manager', 'none' => 'Nothing written', 'ask' => 'Manager: :name'],
    'off' => ['title' => 'Stop meals', 'help' => 'Give the days when you are away or at home. No meals of yours count on these days.', 'save' => 'Stop meals', 'now' => 'Meals stopped: :days', 'again' => 'Start again', 'range' => ':from to :until'],
    'usual' => ['title' => 'My ordinary meals', 'help' => 'These count each day when nothing else is written. Days gone by do not change.', 'save' => 'Save'],
    'turn' => ['title' => 'Bazar turns', 'mine' => 'Your turn: :days', 'mine_none' => 'You have no turn coming up.', 'today' => ':name does the bazar today.', 'tomorrow' => ':name does the bazar tomorrow.'],
    'month' => ['title' => 'My meals', 'mine' => 'My meals', 'guests' => 'of these for guests :n', 'all' => 'Meals of the whole mess', 'days' => 'Show day by day', 'open' => 'not checked yet', 'later' => 'written ahead', 'note' => 'Only days the manager has checked are counted.', 'guest' => 'guests :n', 'none' => 'You have no meals in this month.', 'before' => 'Month before', 'after' => 'Month after'],
    'account' => 'My account',
    'done' => ['saved' => 'Meals of :day are saved.', 'off' => 'Meals of :n days are stopped.', 'again' => 'Your meals are on again.', 'usual' => 'Your ordinary meals are saved.'],
];
