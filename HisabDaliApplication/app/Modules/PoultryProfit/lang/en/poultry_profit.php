<?php

// M57.05 Cost and profit of flocks. Added by hand (batch 35).

return [
    'title' => 'Cost and profit', 'intro' => 'What each flock cost, what was sold and what is left. The last flocks side by side.',
    'flock' => 'Flock', 'open' => 'Whole account', 'older' => 'Earlier flocks', 'none' => 'No flock is written yet. Once you take one in, its cost and profit come here.',
    'groups' => ['birds' => 'Birds', 'feed' => 'Feed and results', 'cost' => 'Costs', 'income' => 'Sales', 'left' => 'What is left'],
    'cells' => [
        'use' => 'Kept for', 'days' => 'Days', 'came' => 'Came in', 'dead' => 'Died', 'sold_n' => 'Sold', 'alive' => 'There now', 'avg_kg' => 'Average weight sold', 'avg_price' => 'Average price',
        'feed_kg' => 'Feed eaten', 'fcr' => 'Feed for one kg of growth', 'feed_per' => 'Feed for one kg of bird', 'live_kg' => 'Cost of one kg of bird', 'eggs' => 'Good eggs', 'laid' => 'Eggs of 100 birds', 'egg_cost' => 'Cost of one egg',
        'bought' => 'Chicks', 'feed' => 'Feed', 'care' => 'Medicine and vaccines', 'other' => 'Other costs', 'cost' => 'All costs', 'birds' => 'Birds sold', 'eggs_money' => 'Eggs', 'litter' => 'Litter', 'rest' => 'Other sales', 'income' => 'All sales',
        'profit' => 'Left', 'per_bird' => 'For each chick', 'per_day' => 'For each day',
    ],
    'said' => ['running' => ':n days, running', 'ended' => 'ended after :n days', 'birds' => ':n', 'dead' => ':n (:pct of 100)', 'kg' => ':n kg', 'per_kg' => ':taka a kg', 'feed' => ':kg kg (:bags bags)', 'feed_part' => ':kg kg (:bags bags) written in kilos, some in other measures', 'eggs' => ':n', 'laid' => ':n'],
    'spent' => 'Spent more so far', 'running_note' => 'The flock is running. Birds that are still there have no value here, so this is not the last word.', 'short' => 'More was spent', 'kept' => 'Left',
    'made_from' => 'What this was worked out from', 'live_from' => 'Cost of one kg of bird: all costs with the chicks :cost, :kg kg in all (sold, eaten, given, and those there now at their last weight).',
    'missing' => 'For a better account', 'need' => ['feed_money' => 'The amount of feed is written, its price is not. So the real cost is higher.', 'chicks' => 'The price of the chicks is not written, so the real cost may be higher.'],
    'income_note' => 'Sales hold what is still owed too.',
    'if' => ['title' => 'If you sold now', 'help' => 'Put in a price and see. This is only worked out here, nothing is written.', 'price' => 'Price of a kg (৳)', 'weight' => 'Average weight (kg)', 'button' => 'Show', 'sale' => ':n birds, :kg kg in all, would bring :sale', 'left' => 'With the earlier sales and after all costs, :left would be left', 'short' => 'With the earlier sales and after all costs, :left would be missing', 'even' => 'To cover what was spent so far, a kg has to bring :price', 'weight_on' => 'Last weighed on :day', 'no_weight' => 'Write the average weight to see it.'],
    'add_cost' => 'Write wages, electricity or another cost', 'lines' => 'See every line of the books', 'others' => 'Other costs, one by one', 'sell' => 'Write a sale', 'to_flock' => 'Page of the flock',
    'farm' => 'The whole farm, from the start until today', 'all_flocks' => 'All flocks together', 'apart' => 'On no flock', 'apart_help' => 'These costs and incomes were written without a flock, so they are not in the accounts of the flocks above.', 'total' => 'Total', 'cost' => 'Costs', 'income' => 'Income', 'left' => 'Left',
    'fields' => ['account_id' => 'Cost of what', 'amount' => 'How much in all (৳)', 'from' => 'From', 'to' => 'Until', 'done_on' => 'Day it was paid', 'payment_account_id' => 'Paid from', 'note' => 'Note', 'form_key' => 'Form'],
    'share' => [
        'title' => 'Share one cost over the flocks', 'intro' => 'The electricity bill of a month, for example. It is shared by how many birds each flock had for how many days. Look at the shares first, then write it.', 'account_help' => 'Choose "Other expenses" when electricity has no name of its own in the list.', 'look' => 'Show the shares', 'shares' => 'Who bears how much', 'gone' => 'Finished flocks: :list', 'gone_help' => 'A finished flock takes no new cost. Its share stands apart, on no flock.',
        'bird_days' => ':n bird days', 'none' => 'No flock had birds in these days.', 'write' => 'Write it like this', 'done' => 'The cost is shared and written.', 'once' => 'If you have written this bill on the page of expenses already, do not write it here again.', 'note' => ':from to :to, shared by birds and days',
    ],
    'errors' => ['none' => 'No flock had birds in these days, so nothing could be shared.', 'long' => 'More than a year cannot be shared at once.'],
];
