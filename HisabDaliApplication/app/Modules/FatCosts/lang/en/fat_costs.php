<?php

// M59.02 Costs of cattle fattening: feed, treatment, labour. Added by hand (batch 36).

return [
    'title' => 'Costs', 'intro' => 'Write feed, treatment and labour. What each animal and each lot cost is shared out by itself.',
    'buttons' => ['feed' => 'Today\'s feed', 'health' => 'Treatment and worming', 'labour' => 'Labour or another bill'],
    'once' => 'Write one cost only once. Bags bought into the store become a cost on the day they are fed, not on the day you buy them.',
    'today' => 'Given today', 'spent' => 'What it cost', 'none' => 'No cost is written for these days.',
    'whole_farm' => 'Cost of keeping, whole farm', 'trade_apart' => 'Buying animals, toll, broker, carriage and the costs of selling, :sum, are not in it. They are on the page of profit.',
    'by_lot' => 'By lot', 'by_animal' => 'By animal', 'of_lot' => ':name, by animal', 'all_lots' => 'See all lots', 'no_lot' => 'In no lot', 'animals_sum' => 'In the name of animals', 'total' => 'Total', 'no_animal' => 'no animal named',
    'loose' => 'In no animal\'s name, of the whole farm', 'loose_help' => 'These were not shared out, so they are not in the sums of the animals.',
    'columns' => ['name' => 'Animal', 'lot' => 'Lot', 'bought' => 'Price paid', 'bought_other' => 'Toll, broker, carriage', 'feed' => 'Feed', 'care' => 'Treatment and medicine', 'labour' => 'Labour', 'other' => 'Others', 'keep' => 'Total'],
    'so_far' => 'Cost so far', 'no_animals' => 'Add the animals of the farm first, then costs can be written.', 'add_animal' => 'Add an animal',
    'feed' => [
        'title' => 'Today\'s feed', 'title_day' => 'Feed of :day', 'intro' => 'Write once what was fed and how much in all. It is shared over the animals you choose.',
        'animals' => ':n animals', 'alone' => 'Written for one animal alone', 'by_weight' => 'shared by weight',
        'who' => 'For whom', 'chosen' => 'Which animals', 'whos' => ['all' => 'All animals (:n)', 'lot' => ':name (:n)', 'chosen' => 'Chosen ones'], 'who_was' => ['all' => 'all animals', 'milking' => 'chosen ones', 'chosen' => 'chosen ones', 'lot' => 'one lot'],
        'split' => 'How it is shared', 'splits' => ['alike' => 'All alike', 'weight' => 'By last weight', 'own' => 'I write the shares'],
        'weight_some' => ':n animals have no weight written. When shared by weight, they count at the average of the others.', 'weight_none' => 'Once weights are written, feed can be shared by weight too.',
        'shares' => 'Choose animals, or write who gets which share', 'shares_help' => 'Tick animals only with "Chosen ones". With "I write the shares" put a share in the boxes, such as 2 for one and 1 for another. An empty box gets nothing.',
        'once' => 'If it was bought into the store before, choose "From my store", not "Bought".',
        'saved' => 'The feed of :n animals is kept.', 'repeated' => 'Kept the same as the day before.', 'undone' => 'It was taken back.', 'undo_note' => 'All of it goes back: the shares of all animals, stock and money.',
    ],
    'health' => [
        'title' => 'Treatment, vaccines and worming', 'intro' => 'Write here when an animal is ill or is given medicine. You also see here which ones may not be sold or slaughtered yet.',
        'animal' => 'Which animal', 'many' => 'Gave a vaccine or worming', 'no_sale' => 'Days after medicine are not over', 'history' => 'Given before', 'history_of' => ':cow: given before', 'all_cows' => 'All animals', 'none_animal' => 'No treatment is written for this animal.',
        'wait_help' => 'Put in the days written on the packet or on the vet\'s paper. In those days you are reminded when you sell.',
    ],
    'labour' => [
        'title' => 'Share labour or another bill', 'intro' => 'Such as a month\'s wage of the herdsman, electricity or the rent of the shed. It is shared by the days each animal was there. Look at the shares first, then write it. Your own work without pay needs no line.',
        'once' => 'If the wage was written on the pages of workers or salaries already, or the bill on the page of expenses, do not write it here again.',
        'account_help' => 'If the list has no name of its own for electricity or rent of a shed, choose "Other expenses".', 'look' => 'Show the shares', 'shares' => 'Who carries how much', 'days' => 'there for :n days',
        'gone' => 'Those that have left: :list', 'gone_help' => 'An animal that has left takes no new cost. Its share stands apart, in no animal\'s name.',
        'write' => 'Write it like this', 'done' => 'The cost was shared and written.', 'said' => ':from to :to, shared by the days of the animals',
    ],
    'fields' => ['account_id' => 'What for', 'amount' => 'How much in all (৳)', 'from' => 'From', 'to' => 'Until', 'done_on' => 'Day it was paid', 'payment_account_id' => 'Paid from', 'note' => 'Note', 'form_key' => 'Form'],
    'errors' => [
        'none' => 'No animal was on the farm in these days, so it could not be shared.', 'long' => 'No more than a year can be shared at once.', 'many' => 'It cannot be shared over more than :n animals at once. Write it as one on the page of expenses.',
        'no_weight' => 'No animal has a weight written, so it could not be shared by weight. Choose "All alike", or write the weights first.',
    ],
];
