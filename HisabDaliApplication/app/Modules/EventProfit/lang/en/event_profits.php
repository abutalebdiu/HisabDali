<?php

// M68.06 Profit and loss of events. Added by hand (batch 41).

return [
    'title' => 'Profit and loss of events',
    'show_word' => 'What to show',
    'tabs' => ['event' => 'By event', 'month' => 'By month', 'occasion' => 'By kind of event', 'hall' => 'By hall', 'open' => 'No bill yet', 'off' => 'Called off', 'hires' => 'Things lent for rent'],
    'by' => ['event' => 'Event', 'month' => 'Month', 'occasion' => 'Kind of event', 'hall' => 'Hall', 'open' => 'Event', 'off' => 'Event', 'hires' => 'Hire'],
    'cols' => ['events' => 'Events', 'guests' => 'Guests', 'income' => 'Came in', 'cost' => 'Costs', 'left' => 'Left', 'percent' => 'Percent', 'agreed' => 'Agreed sum', 'teams' => 'Agreed with teams, no bill', 'kept' => 'Money kept'],
    'help' => [
        'event' => 'By the day of the event. Only those with a bill; the others stand under "No bill yet".', 'month' => 'By the day of the event. Only those with a bill.', 'occasion' => 'By the day of the event. Only those with a bill.', 'hall' => 'By the day of the event. Only those with a bill.',
        'open' => 'All events from the first day chosen, those to come too, that are not settled. Until the bill is made there may be more costs or changes, so no profit or loss is shown.', 'off' => 'By the day they were called off: what was kept, and what had been spent.', 'hires' => 'By the day the things went out: rent and money for damage less the costs written on that hire.',
    ],
    'none' => 'Nothing here in this period.',
    'whole' => ['events' => 'Events with a bill', 'off' => 'Called off', 'hires' => 'Things lent', 'all' => 'Left altogether'],
    'best' => 'Left the most', 'worst' => 'Left the least',
    'not_in' => 'Monthly salaries, the time of own people without a name, and the wear of own things are not in it. Only what was written on the event counts.',
    'in' => 'Came in', 'out' => 'Costs', 'left' => 'Left', 'loss' => 'Short', 'percent' => ':n% of what came in', 'each' => 'For each guest', 'guests' => ':n guests',
    'nothing_in' => 'No income is written yet.', 'nothing_out' => 'No costs are written yet.',
    'teams' => 'Agreed with teams, no bill written (not counted above)',
    'open' => ['title' => 'Not settled yet', 'help' => 'There is no bill, so this is no profit or loss. The agreed sum stands beside the costs written so far. More costs may come.', 'agreed' => 'Agreed sum (without VAT)', 'cost' => 'Costs so far'],
    'off' => 'The event was called off. What came in is the money that was kept.',
    'see_costs' => 'Page of costs', 'see_booking' => 'Page of the booking', 'link' => 'See profit and loss',
];
