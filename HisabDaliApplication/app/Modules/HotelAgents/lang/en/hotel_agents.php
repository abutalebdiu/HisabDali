<?php

/** Online travel agents of a hotel (M69.05). Titles from crud/hotel_agents.php, the rest added by hand (batch 41). */
return [
    'title' => 'Online agents',
    'singular' => 'Agent',
    'intro' => 'Who sends you guests online or by phone. Write the commission as you agreed it with them.',
    'none' => 'There is no agent yet. Once you add one it can be chosen on the form of a booking, and the commission is written by itself when the rooms are billed.',
    'add' => 'Add an agent',
    'fields' => ['party_id' => 'Choose, when it is in the list already', 'party_name' => 'Name of the agent', 'party_mobile' => 'Mobile', 'percent' => 'Commission (%)', 'base' => 'Commission on what', 'taker' => 'Who takes the money of the guest', 'state' => 'State', 'note' => 'Note', 'net' => 'The hotel gets for the rooms in all (৳)', 'commission' => 'Commission', 'word' => 'Why', 'agent' => 'How much the agent took (৳)', 'got' => 'How much the agent sent (৳)', 'gave' => 'How much you paid the agent (৳)', 'account_id' => 'Into or out of', 'day' => 'Day', 'stays' => 'Which bookings'],
    'help' => ['percent' => 'What you agreed with the agent. Empty means no commission is written.', 'taker' => 'When the agent takes the money, it is owed by the agent and not by the guest at check-out.', 'change' => 'A change here does not change earlier bookings, only new ones.', 'net' => 'When the agent sells at its own price and gives you a fixed sum. Then the percent does not count: what the rooms were billed for, less this sum, is the commission.', 'commission' => 'Write it when you want to set the commission yourself, and why. Empty means it is reckoned as above.', 'commission_off' => 'The booking was called off, so there is no commission. When it has to be paid all the same, write how much and why.'],
    'options' => ['base' => ['rooms' => 'Rooms only', 'all' => 'Rooms and the rest'], 'taker' => ['hotel' => 'The hotel', 'agent' => 'The agent'], 'state' => ['open' => 'Open', 'closed' => 'Closed']],
    'no_percent' => 'No commission agreed',
    'all' => 'Show closed agents too', 'open_only' => 'Only open ones',
    'due' => 'The agent owes you', 'owed' => 'You owe the agent', 'net_due' => 'Settled, you get', 'net_owed' => 'Settled, the agent gets', 'even' => 'The account is even',
    'delete' => 'Delete, when added by mistake',
    'select' => ['label' => 'Which agent sent them', 'none' => 'None, they came by themselves'],
    'account' => [
        'stays' => 'Bookings sent by the agent', 'no_stays' => 'This agent has no booking yet.', 'more' => ':n bookings in all, the last 100 here.', 'due' => 'Money of the guest', 'commission' => 'Commission', 'left' => 'left', 'done' => 'settled',
        'rest_due' => 'The agent owes for other things, without a booking', 'rest_owed' => 'You owe the agent for other things, without a booking',
    ],
    'settle' => [
        'title' => 'Settle', 'help' => 'Keep the tick at the bookings the money is for. The commission is taken off what the agent owes; write how much of the rest has come.', 'off' => 'Commission taken off', 'get' => 'The agent should send', 'give' => 'You should pay the agent', 'diff' => 'Less or more', 'save' => 'Settled, write it down',
        'done_off' => 'Commission of :sum was taken off.', 'done_got' => ':sum sent by the agent is written.', 'done_gave' => ':sum paid to the agent is written.', 'done_even' => 'These bookings are settled.', 'done_left' => 'The agent still owes :sum for these bookings.', 'done_less' => 'The agent is still owed :sum for these bookings, or sent too much.',
    ],
    'statement' => ['title' => 'Statement of the agent', 'help' => 'Plus means the agent owes you more, minus that it owes less. A minus at the end means you owe the agent.', 'day' => 'Day', 'what' => 'What', 'code' => 'Booking', 'number' => 'Paper', 'sum' => 'Of how much', 'change' => 'Change', 'left' => 'Left', 'before' => 'Stood before', 'after' => 'Left at the end', 'other' => 'Another entry', 'back' => '(taken back)', 'none' => 'Nothing in this period.'],
    'stay' => [
        'title' => 'Online agent', 'ref' => 'Booking number of the agent', 'terms' => ':percent% commission, :base', 'terms_net' => 'The hotel gets :sum for the rooms, the rest is commission', 'terms_none' => 'No commission was agreed, so none is written', 'typed' => 'Commission set by hand: :word', 'commission' => 'Commission', 'not_yet' => 'The commission is written when the rooms are billed.', 'due' => 'Money of the guest with the agent', 'change' => 'Change the commission of this booking', 'saved' => 'The commission of this booking is set.', 'paid' => 'The guest paid the agent', 'paid_help' => 'So much less is owed by the guest, and it is owed by the agent.', 'paid_saved' => 'This money is owed by the agent now.', 'open' => 'Account of the agent',
    ],
    'papers' => ['due' => 'Money of a guest taken by the agent: :code', 'commission' => 'Commission of the agent :n%: :code', 'commission_typed' => 'Commission of the agent: :code', 'changed' => 'The bill of the rooms or the commission changed', 'taken_back' => 'The paper of the commission was taken back', 'set_off' => 'Commission taken off', 'got' => 'Money sent by the agent', 'gave' => 'Commission paid to the agent'],
    'errors' => [
        'voucher_parts' => 'Which guest, which booking and which agent must all be right',
        'party' => 'Choose somebody from the list, or write a new name.', 'taken' => ':name is in the list of agents already.', 'in_use' => ':name has bookings, so it cannot be deleted. You can close it.', 'gone' => 'This agent is not open now. Open the page again and choose.', 'same_party' => 'The one who books and the agent have the same name. Write the guest under a name of their own.', 'number' => 'Do not write a mobile number here; it stands on the page of the agent itself.',
        'agent_money' => 'Commission or money of :name is written on this booking, so the agent cannot be changed. Take back that paper first.', 'none' => 'No agent sent this booking.', 'word' => 'When you write the commission yourself, write why.', 'amount' => 'Write how much.', 'over_guest' => 'The guest owes :left, it cannot be more.', 'not_in' => 'The booking is ":state" now. This can be written once the guest has checked in.',
        'no_stays' => 'Choose at least one booking that is not settled.', 'nothing' => 'Write how much came or was paid.', 'both_ways' => 'Money in and money out cannot be written at once. Leave one empty.', 'over_agent' => 'The agent owes :sum in all, more cannot be written.', 'over_us' => 'You owe the agent :sum in all, more cannot be written.',
    ],
    'audit' => ['created' => 'Agent added: :name', 'updated' => 'Agent changed: :name', 'deleted' => 'Agent deleted: :name', 'party' => 'Name added: :name', 'agreed' => 'Commission of the agent on booking :code changed: :name', 'settled' => 'Settled with the agent: :name'],
];
