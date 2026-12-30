<?php

// M23.07 The monthly budget and the warning when too much is spent. Added by hand (batch 23).

return [
    'title' => 'Monthly budget',
    'intro' => 'Decide how much to spend on each heading in a month. Here you see what was spent and what is left.',
    'intro_home' => 'Decide how much the household spends on each heading in a month: groceries, rent, bills, travel. Here you see what was spent and what is left.',
    'month' => 'Month',
    'months' => 'All months',
    'all' => 'All costs',
    'none' => 'No budget',
    'asset' => 'Budget of its own',
    'for' => 'Budget for',
    'whole_business' => ['home' => 'The whole household', 'business' => 'The whole business'],
    'only_asset' => 'This budget is only for :asset. A cost counts here when it was chosen while writing the expense.',
    'change' => 'Change the budget',
    'make' => 'Make a budget',
    'open' => 'Show',
    'copy' => 'Take the budget of :month',
    'empty_title' => 'No budget for :month yet',
    'empty' => 'One amount for all costs is enough, or write one for each heading.',
    'empty_viewer' => 'You will see it here once somebody who may set the budget has written it.',
    'lines_title' => 'By heading',
    'headings_together' => 'All headings with a budget together',
    'others_title' => 'No budget, but money was spent',
    'spent_title' => 'What was spent this month',
    'give_budget' => 'Give these a budget too',
    'bar' => ':percent% of the budget is spent',
    'used_of' => ':used spent of :limit',
    'left' => ':amount left',
    'too_much' => ':amount too much',
    'over_card' => 'Over the budget',
    'likely' => 'Going on like this, about :amount by the end of the month (a guess)',
    'guess_title' => 'By the end of the month',
    'guess_help' => 'The amount for the end of the month is only a guess: if spending goes on as it did so far. A heading with costs on one or two days a month (such as rent) is not stretched.',
    'source' => 'Spending comes from the entries in your books, by the date of the voucher. Reversed vouchers do not count.',
    'source_home' => 'Costs come from what you wrote, by the day of the cost. What was removed does not count.',
    'quick' => 'Make one in two minutes',
    'source_goods' => 'The purchase price of goods sold, spoiled goods and differences of a stock count are not part of the budget.',
    'more_than_whole' => 'The headings come to :headings together, but the budget for all costs is :whole. Better change one of them.',
    'no_months' => 'No month has a budget yet.',
    'month_whole' => 'Budget for all costs, and :count headings',
    'month_headings' => 'Budget for :count headings',
    'month_over' => 'too much spent on :count headings',

    'edit_title' => 'Set the budget',
    'edit_intro' => 'Write an amount only where you want a budget and leave the others empty. Beside each you see what the last months cost.',
    'edit_intro_home' => 'Write an amount only where you want a budget and leave the others empty. Beside each you see what the household spent in the last months.',
    'whole_help' => 'The most you want to spend in the month, everything together.',
    'no_budget' => 'No budget',
    'was' => ':month: :last. Average of the last :count months: :average',
    'take' => 'Take the average',
    'take_label' => ':name: take the average, :amount',
    'take_all' => 'Put averages in empty boxes',
    'fill_help' => 'These buttons only fill empty boxes. What you wrote is not changed, it is saved.',

    'cols' => ['name' => 'Heading', 'limit' => 'Budget', 'used' => 'Spent', 'left' => 'Left', 'percent' => 'Share', 'likely' => 'End of month (guess)', 'state' => 'State'],
    'states' => ['ok' => 'Fine', 'first' => 'Nearly used up', 'second' => 'Used up', 'over' => 'Too much spent'],

    'card_left' => ':used of :limit, :left left',
    'card_over' => ':used of :limit, :left too much',
    'hint' => ':percent% of this month\'s budget is spent, :amount left.',
    'hint_over' => ':percent% of this month\'s budget is spent, :amount too much.',
    'near_title' => 'Budgets nearly used up',

    'notice' => [
        'title' => ':name: :percent% of the budget is spent',
        'title_over' => ':name: over the budget',
        'left' => ':month: :used spent of :limit, :left left.',
        'over' => ':month: the budget was :limit, :used is spent. :left too much.',
        'home' => ':month: see how much it came to and what is left on the budget page.',
        // Batch 51: a home is not told which budget.
        'home_title' => 'Most of a budget is spent', 'home_title_over' => 'A budget was passed',
    ],

    'settings' => [
        'short' => 'When to warn',
        'title' => 'When to warn about the budget',
        'intro' => 'We look right after an expense is written, and once every evening. Each heading is told once a month for each of the two numbers; after you raise a budget it can be told again for the new amount.',
        'who' => 'The notice comes in the app only, no SMS is sent. The owner gets it, and everybody who may see the monthly budget.',
        'fields' => ['notice' => 'Warn when much is spent', 'first' => 'First time, at how many percent of the budget', 'second' => 'Second time, at how many percent of the budget'],
    ],

    'done' => [
        'saved' => 'The budget of :month is saved.',
        'filled' => ':count boxes were filled. Have a look and change what you need.',
        'settings' => 'Saved.',
    ],

    'errors' => [
        'month' => 'A budget cannot be written for this month. Choose one from two years back to one year ahead.',
        'heading' => 'This heading is not among your expense headings. Open the page again and try once more.',
        'asset' => 'This is not in your list of assets.',
        'nothing' => 'There was nothing to fill in. The boxes are full already, or the months before have nothing.',
        'second' => 'The second number has to be larger than the first.',
        'future' => 'This month has not begun, so there is nothing to print.',
    ],

    'audit' => [
        'updated' => 'Budget of :month changed: :count headings',
        'settings' => 'When to warn about the budget was changed',
    ],
];
