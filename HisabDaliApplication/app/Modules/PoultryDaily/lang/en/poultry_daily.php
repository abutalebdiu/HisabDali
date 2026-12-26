<?php

// M57.02 The evening sheet, the book by day and the deaths of a poultry farm. Added by hand (batch 35).

return [
    'title' => 'Daily sheet',
    'help' => 'Write it once in the evening. Fill only the fields you know and leave the rest empty. If something is wrong, put it right here and save again.',
    'none' => 'No batch was running on this day.',
    'most' => 'One page shows at most :n batches.',
    'today' => 'Today', 'yesterday' => 'Yesterday', 'other_day' => 'Another day', 'show' => 'Show',
    'save' => 'Save', 'saved' => 'The sheet is written.', 'nothing_new' => 'There was nothing new; the day stays as it was.',
    'fixed_reason' => 'Put right on the sheet',
    'store_line' => 'If the feed is in your stock already, choose it under "from the stock": the stock goes down and the cost is written by itself.',
    'bought_line' => '"Bought just now" is only for feed that is not written as bought anywhere else. Never write the same feed twice.',
    'fields' => [
        'day' => 'Date', 'done_on' => 'Date', 'batch' => 'Which batch', 'feed' => 'Feed', 'unit' => 'Unit', 'from' => 'From where', 'cost' => 'For how much', 'pay' => 'Money', 'payment_account_id' => 'Paid from', 'party_id' => 'Bought from', 'water' => 'Water (litres)', 'dead' => 'Died', 'heads' => 'How many',
        'lost' => 'Not found', 'cause' => 'Cause, as far as you know', 'weight' => 'Average weight of one (kg)', 'sample' => 'How many you weighed', 'note' => 'Anything else', 'bag_kg' => 'Kg in one bag', 'notice' => 'Remind me in the app in the evening when the sheet is not written', 'stock_location_id' => 'Which store', 'rows' => 'Batches',
    ],
    'units' => ['kg' => 'kg', 'bag' => 'bags'],
    'from' => ['none' => 'Only the amount', 'bought' => 'Bought just now', 'stock' => 'From the stock'],
    'pays' => ['now' => 'Paid in cash', 'due' => 'Owed'],
    'bought_more' => 'Price, if you bought it just now', 'extra' => 'Weight, cause and note',
    'bag_help' => 'A bag is :n kg.',
    'yesterday_was' => 'Day before: :what', 'said' => ['feed' => 'feed :n', 'water' => 'water :n litres', 'dead' => ':n died'],
    'several' => 'Written more than once on this day: :what. Open them one by one to change them.', 'open' => 'Open', 'locked' => ':what (written by somebody else)', 'locked_money' => ':what (written as bought)', 'more_feed' => 'Another kind of feed too? Write it apart',
    'drop' => ['feed' => 'They ate much less than the day before (:was to :now kg). Have a look at the birds.', 'water' => 'They drank much less than the day before (:was to :now litres). Look at the water line and the birds.'],
    'choices' => ['title' => 'Bag and reminder', 'saved' => 'Your choice is kept.'],
    'table' => [
        'title' => 'Book by day', 'day' => 'Date', 'age' => 'Age (days)', 'alive' => 'Alive', 'feed' => 'Feed', 'per_bird' => 'Per bird (g)', 'water' => 'Water (litres)', 'dead' => 'Deaths', 'dead_sum' => 'Deaths so far', 'weight' => 'Average weight (kg)', 'eggs' => 'Eggs', 'sum' => 'Total', 'lost' => ':n not found',
        'last' => 'The last :n days are shown.', 'all' => 'Show all', 'none' => 'Nothing is written yet.', 'not_written' => 'not written', 'write' => 'Write', 'weights' => 'Growth of the weight', 'feed_sum' => 'Feed so far', 'week' => 'Last 7 days', 'more' => 'Show every day',
    ],
    'blank' => ['title' => 'Sheet for the shed', 'button' => 'Empty sheet to hang in the shed', 'sub' => ':name. On :start there are :n.', 'day' => 'Date', 'age' => 'Age', 'feed_am' => 'Feed, morning', 'feed_pm' => 'Feed, evening', 'water' => 'Water (litres)', 'dead' => 'Deaths', 'eggs' => 'Eggs', 'weight' => 'Weight', 'note' => 'Note', 'sign' => 'Signed', 'foot' => 'In the evening, copy this sheet into the daily sheet of HisabDali.'],
    'deaths' => [
        'title' => 'Deaths', 'help' => 'How many died in which batch, when and of what. What you write on the daily sheet comes here too.', 'write' => 'Write deaths', 'save' => 'Save', 'saved' => 'It is written.', 'none' => 'No deaths are written for this time.', 'all_flocks' => 'All batches',
        'by_flock' => 'By batch', 'dead_of' => ':dead of :in (:pct%)', 'week' => ':n in the last 7 days', 'causes' => 'By cause', 'no_cause' => 'No cause written', 'list' => 'By date', 'sum' => ':n in all', 'day' => 'Date', 'flock' => 'Batch', 'n' => 'How many', 'what' => 'What happened', 'cause' => 'Cause', 'died' => 'Died', 'lost' => 'Not found',
        'lost_help' => 'Not dead, but not found', 'bury' => 'Ask the upazila livestock office what to do with dead birds. When many die at once, tell the office right away.', 'many' => ':who: :text', 'by' => 'written by :name',
        'guess' => ['Not known', 'Illness', 'Heat', 'Cold', 'Crushed', 'Leg trouble', 'Dog, cat or mongoose'],
    ],
    'card' => ['alive' => 'Birds alive', 'flocks' => 'in :n batches', 'dead' => 'Died today', 'open' => 'Not written today'],
    'notice' => ['title' => 'Today\'s sheet is not written', 'one' => 'Feed, water and deaths of :name are not written for today.', 'many' => ':n batches are not written for today.'],
];
