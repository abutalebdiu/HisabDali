<?php

// M54.01, M54.06 People of a mess, rooms, seats and the change of manager, in English. Added by hand (batch 33).

return [
    'owner' => 'Owner of the mess',
    'fields' => [
        'usual' => 'Meals of an ordinary day', 'opening' => 'Earlier account (taka)', 'opening_side' => 'Which way the earlier account stands', 'from' => 'From which day', 'day' => 'Last day', 'seats' => 'How many seats', 'rent' => 'Rent of each seat (a month)',
        'label' => 'Name of the seat', 'to' => 'New manager', 'counted' => 'What you counted', 'words' => 'If you want to write something down',
    ],
    'members' => [
        'intro' => 'Who lives or eats in the mess, on which seat, and since when.',
        'add' => 'New member', 'many' => 'Many at once', 'owner' => 'I live in the mess too', 'now' => 'Here now', 'gone' => 'Left', 'all' => 'Show everybody',
        'count' => ':n people', 'free' => 'Free seats: :n', 'none' => 'Nobody yet. You can write the names of everybody who lives in your mess at once.',
        'since' => 'since :date', 'until' => 'until :date', 'no_seat' => 'No seat yet', 'not_eating' => 'Does not eat in the mess', 'manager' => 'Manager', 'settled' => 'Account is even', 'gets' => 'gets :sum', 'owes' => 'owes :sum',
        'meals' => 'Meals', 'account' => 'Account', 'usual' => 'Ordinary meals', 'sms' => 'Account by SMS', 'sms_yes' => 'Agreed', 'sms_no' => 'Not agreed or not known', 'former' => 'Earlier times here',
        'remove' => 'Written by mistake, delete', 'remove_help' => 'No meals, turns or money stand under this name, so it can be deleted.',
    ],
    'form' => [
        'back' => ':name is back', 'owner' => 'I live in the mess too', 'owner_help' => 'As the owner of the mess you can do everything as before. From now on your meals and your part of the costs count too.',
        'mobile_known' => 'If somebody with this number is known already, it is the same person.', 'usual_help' => 'This counts on every day for which nothing else is written. It can be changed later.', 'opening_help' => 'The account from before HisabDali. Leave it empty when nothing was open.',
        'side' => ['paid' => 'Has money with the mess', 'owes' => 'Owes the mess'], 'seat_none' => 'No seat now', 'no_free' => 'No seat is free. You can add rooms and seats first.',
        'same' => 'Yes, this is the same person', 'again' => 'Another person with this name',
    ],
    'many' => ['title' => 'Many at once', 'help' => 'The name is enough. One meal at noon and one at night count for everybody, change that later for whoever needs it.', 'day' => 'Since when everybody is here', 'day_help' => 'With the 1st of this month the account of the whole month is right.', 'nobody' => 'Write at least one name.', 'save' => 'Add everybody'],
    'seat' => ['title' => 'Seat', 'change' => 'Change the seat', 'none' => 'No seat', 'help' => 'Give the day of moving to the new seat. The old one counts until the day before.', 'now' => 'now', 'save' => 'Change the seat'],
    'leave' => [
        'title' => ':name leaves the mess', 'button' => 'Leaves the mess', 'sum' => 'Account until now', 'sum_help' => 'With the part in the costs of this month so far; until the month is closed this sum can change. Somebody with an open sum may leave too, the name stays in the list.',
        'open_days' => 'Meals of these days are not checked yet', 'open_none' => 'Meals of all days of this month are checked.', 'day_help' => 'Meals and parts in the costs count until this day.', 'after' => 'From the next day the seat is free and the login is stopped.',
        'save' => 'Was here until this day', 'manager' => 'This person is the manager now. Hand the accounts over to somebody else first.', 'undo' => 'A mistake, still in the mess', 'back' => 'Is back again',
    ],
    'login' => [
        'title' => 'Login', 'none' => 'No login', 'on' => 'Has a login', 'waiting' => 'Invited, has not come in yet', 'expired' => 'The invitation has run out', 'owner' => 'Owner of the mess', 'staff' => 'Has a login with another task',
        'give' => 'Give a login', 'help' => 'With a login a member sees only the own meals and the own account, and can write the own meals. Meals or money of others are not shown.', 'invite' => 'Opens an account with the number', 'password' => 'I give a first password',
        'password_help' => 'It works only when the number has no account yet, and must be changed at the first login.', 'stop' => 'Stop the login',
    ],
    'rooms' => [
        'intro' => 'How many seats each room has, who lives where, and which are free.', 'add' => 'New room', 'none' => 'No rooms yet. Give the name and the number of seats and the seats are made.', 'none_away' => 'Nothing was put away.', 'free' => 'Free', 'free_n' => 'Free seats: :n', 'full' => 'No seat is free', 'rent' => 'Rent :sum',
        'rent_from' => 'First month of this rent', 'rent_from_help' => 'Months before it keep the old rent. The rent of a closed month cannot be changed.', 'rent_since' => 'Rent from :month: :sum', 'rent_none' => 'not written',
        'rent_help' => 'Leave it empty when all seats cost the same. If they differ, write it, then the rent of the mess can be shared by it. No money is taken here.', 'without' => 'Without a seat', 'away' => 'Rooms and seats put away', 'in_use' => 'Rooms in use', 'put_away' => 'Put the room away', 'bring_back' => 'Use again',
        'seat_away' => 'Put the seat away', 'is_away' => 'Put away', 'more_seats' => 'More seats', 'before' => 'Lived here before', 'delete' => 'Delete the room', 'floor' => ':floor',
    ],
    'handover' => [
        'title' => 'Manager of the mess', 'now' => 'Manager now', 'intro' => 'The manager writes bazar, meals and the accounts of everybody. When that changes, count the money and hand the accounts over, so that there are no questions later.',
        'since' => 'since :date', 'owner_runs' => 'The owner of the mess runs it.', 'no_login' => ':name has no login, so the owner of the mess writes for this person. A login can be given later.', 'pick' => 'Whom do you hand it to?', 'next' => 'See the accounts', 'nobody' => 'There is no other member. Add members first.', 'before' => 'Who was it before', 'see_paper' => 'Paper of the handover', 'accepted' => 'Taken over on :date', 'not_accepted' => 'Not confirmed yet',
        'hand_title' => 'Hand the accounts over', 'from_to' => 'From :from to :to', 'money' => 'Money in hand and in accounts', 'money_help' => 'Count what is really there. Leave it empty when you did not count.', 'book' => 'By the accounts', 'counted' => 'Counted', 'not_counted' => 'Not counted', 'difference' => 'Difference', 'more' => ':sum more', 'less' => ':sum less',
        'post' => 'If the cash differs, put it right in the accounts too', 'post_help' => 'Without the tick the difference stands only on this paper. A difference in a bank or mobile account is not put right here, first look for what was not written.', 'posted' => 'Put right in the accounts',
        'members' => 'Who gets and who owes', 'left' => 'left', 'even' => 'even', 'days' => 'Meals of these days are not checked', 'months' => 'These months are not closed', 'bills' => 'These bills are open', 'nothing_open' => 'Nothing is open for meals, months or bills.',
        'still_open' => 'What is still open', 'save' => 'I hand the accounts over', 'rights' => 'From then on the new manager writes, and the old one sees only the own meals and account.', 'paper' => 'Paper of the handover', 'print' => 'Print', 'accept' => 'I took it over', 'accept_help' => 'Compare the sums on the paper, then press.',
        'signs' => ['from' => 'Handed over by', 'to' => 'Taken over by'], 'words' => 'Words', 'at' => 'Time', 'reason' => 'Money counted at the change of manager', 'as_of' => 'This paper shows the accounts of that day and does not change later.',
    ],
    'news' => ['title' => 'You are the manager of the mess now', 'body' => 'Look at the paper of the accounts and compare it, then press "I took it over".'],
    'done' => [
        'joined' => ':name was added.', 'many' => ':n people were added.', 'owner' => 'You are a member too now. As the owner you can do everything as before.', 'seat' => 'Now on :seat.', 'no_seat' => 'No seat now.', 'left' => ':name was in the mess until :date. It is written down.', 'back' => ':name is in the mess again.',
        'leave_undone' => ':name is still in the mess. Give the login again if it is needed.', 'leave_undone_no_seat' => ':name is still in the mess, but the seat from before is not free. Choose another one. Give the login again if it is needed.',
        'login' => ['password' => 'The login of :name is ready. Tell the first password yourself.', 'account' => ':name was invited and can agree in HisabDali within :days days.', 'waiting' => ':name was invited and sees the mess after opening an account in HisabDali with this number within :days days.', 'joined' => 'This number had a login here already. It is joined to :name now, and the task it had has not changed.'],
        'login_stopped' => 'The login of :name was stopped. The account stays.', 'room' => ':name was added, seats: :n.', 'handed' => 'The accounts were handed over. The manager is :name now.', 'accepted' => 'It is written down that you took the accounts over.',
    ],
    'errors' => [
        'closed' => ':month is closed, so nothing of that month can be changed here. Open the month again first if you need to.', 'members_max' => 'A mess can have at most :n people.', 'here' => ':name is in the mess now.', 'after_left' => ':name was in the mess until :date. Give a later day.', 'after_last' => 'The last day was :date, so the day of coming cannot be later.',
        'mobile_other' => 'This number is written for :name already. If it is the same person, tick the box and save again.', 'same_name' => 'Somebody called :name is here already. If it is another person, tick the box and save again.', 'mobile_used' => 'This number is written for somebody else.', 'opening_known' => ':name was in the mess before and that account is still there. Leave this empty.',
        'day_first' => 'The day of coming was :date, so the last day cannot be earlier.', 'meals_after' => 'There are meals on :date too. Give the right last day, or change those meals first.', 'meals_before' => 'There are meals on :date, so the day of coming cannot be later.', 'manager_first' => 'This person is the manager now. Hand the accounts over to somebody else first.',
        'has_entries' => 'There are meals, turns, money or a login under the name :name, so it cannot be deleted. If the person has left, press "Leaves the mess".', 'no_owner' => 'The login of the owner of the mess was not found.',
        'seat' => 'Choose a seat from the list.', 'seat_taken' => ':seat is not free, :name lives there.', 'seat_taken_until' => ':name lived on :seat until :date. Give a later day.', 'later_seat' => 'The seat of :name changed after that. Give a later day.',
        'rent_month' => 'Choose the first month of the rent from the list. The rent of a closed month cannot be changed.', 'rooms_max' => 'There can be at most :n rooms.', 'seats_max' => 'A room can have at most :n seats.', 'room_name' => 'There is a room called :name.', 'seat_name' => 'This room has a seat called :name.', 'room_away' => 'The room was put away. Use it again first.', 'room_used' => ':name lives in this room. Change that seat first.', 'seat_used' => ':name lives on this seat. Change that first.', 'room_had' => 'Somebody lived in this room before, so it cannot be deleted. You can put it away.',
        'has_login' => 'This person has a login already.', 'need_mobile' => 'A mobile number is needed for a login.', 'login_known' => 'The login of this number belongs to another member.', 'login_elsewhere' => 'The login of :name was given for another task, so it is not stopped here.', 'manager_login' => 'This person is the manager now. Hand the accounts over to somebody else, then stop the login.',
        'party_here' => ':name lives in the mess now. After leaving, this person can be put away.', 'same_manager' => 'This person is the manager already.', 'pick_manager' => 'Choose the new manager from the list.', 'books_changed' => 'Something new was written in the accounts meanwhile. Look at the sums again and save.', 'not_you' => 'Only the new manager can press this.',
    ],
    'audit' => [
        'joined' => 'New member of the mess', 'changed' => 'Details of a member of the mess changed', 'left' => 'A member left the mess', 'leave_undone' => 'Leaving the mess was taken back', 'removed' => 'A member written by mistake was deleted', 'seat_taken' => 'A seat was given', 'seat_given_up' => 'A seat was given up',
        'login_given' => 'A member of the mess got a login', 'login_stopped' => 'The login of a member of the mess was stopped', 'room_added' => 'Room added: :name', 'room_changed' => 'Room changed: :name', 'room_away' => 'Room put away: :name', 'room_back' => 'Room in use again: :name', 'room_deleted' => 'Room deleted: :name', 'seat_changed' => 'Details of a seat changed', 'seat_away' => 'Seat put away', 'seat_back' => 'Seat in use again',
        'manager_changed' => 'The manager of the mess changed, accounts handed over', 'manager_accepted' => 'The new manager took the accounts over',
    ],
];
