<?php

// M69.06 Occupancy and income of rooms. Added by hand (batch 41).

return [
    'title' => 'Occupancy and income of rooms',
    'by_word' => 'Put together by',
    'by' => ['day' => 'Day', 'month' => 'Month', 'type' => 'Kind of room', 'room' => 'Room', 'source' => 'Who sent them'],
    'cols' => ['could' => 'Could be sold (nights)', 'sold' => 'Taken (nights)', 'percent' => 'Percent full', 'share' => 'Of all nights taken', 'income' => 'Income of rooms', 'average' => 'Average price of a night', 'each' => 'Income for each night that could be sold'],
    'own' => 'Came themselves or by phone',
    'full' => 'Rooms were taken', 'nights' => ':sold nights out of :could',
    'none' => 'There was no room in this period.', 'none_source' => 'Nobody stayed in this period.',
    'unpriced' => ':n nights have no price, so their income counts as nothing.',
    'income' => ['title' => 'Income by night', 'sum' => 'Income of rooms', 'help' => 'On the day of the night the guest was here, at the price that was agreed, billed or not.'],
    'books' => ['title' => 'Bills written in this period', 'rooms' => 'Bills of rooms', 'rest' => 'Food and other services', 'kept' => 'Kept of bookings called off', 'commission' => 'Commission of agents', 'help' => 'Out of the books, by the day of the bill; less discount and returns, without VAT.'],
    'why' => 'The two sums are not the same, and that is no mistake: one goes by the day of the bill, the other by the day of the night. Nights of guests who are still here count by night and are not billed yet.',
    'how' => ['title' => 'How it is reckoned', 'sold' => 'Nights taken: every night of every room of guests who checked in. A booking alone, one called off or a guest who did not come does not count. Tonight counts for those who are here now.', 'could' => 'Could be sold: every night of every room in use, less nights it was shut for repair. Days before a room was added and after it was put away do not count.', 'percent' => 'Percent full: nights taken divided by nights that could be sold.', 'money' => 'Average price: income of rooms divided by nights taken. The last column: income of rooms divided by all nights that could be sold, empty ones too.'],
];
