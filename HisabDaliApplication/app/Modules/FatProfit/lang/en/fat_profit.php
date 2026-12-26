<?php

// M59.05 Cost and profit of cattle fattening. Added by hand (batch 36).

return [
    'title' => 'Cost and profit', 'intro' => 'What each animal was bought for, what it cost to keep, what it was sold for and what is left. All animals of a lot side by side.',
    'all_lots' => 'All lots', 'none' => 'No animal is written yet. Once you buy or add one, its cost and profit come here.', 'open' => 'Whole account', 'today' => 'today',
    'cost' => 'All costs', 'got' => 'All sales', 'left' => 'Left', 'left_yet' => 'So far', 'result' => 'What is left', 'price' => 'Price sold for', 'sale_cost' => 'Costs of selling (toll, broker, carriage)', 'day_cost' => 'Cost of keeping a day',
    'spent' => 'spent :sum', 'days' => ':n days', 'from_to' => ':from to :to, :n days', 'kg' => ':n kg', 'kilo_short' => ':taka for one kg grown',
    'here_note' => ':n animals are still there. They have no value here, so this is not the last word.', 'best' => 'Of those sold, the most was left by :name: :left',
    'states' => ['here' => 'There', 'sold' => 'Sold', 'home' => 'Slaughtered at home', 'given' => 'Given away', 'other' => 'Gone', 'died' => 'Died'],
    'columns' => ['name' => 'Animal', 'lot' => 'Lot', 'state' => 'What became of it', 'days' => 'Days', 'bought' => 'Price paid', 'bought_other' => 'Toll, broker, carriage', 'feed' => 'Feed', 'care' => 'Treatment', 'labour' => 'Labour', 'other' => 'Others', 'cost' => 'All costs', 'sold' => 'Sold', 'produce' => 'Dung and other sales', 'left' => 'Left', 'per_day' => 'For each day', 'grown_kg' => 'Weight gained', 'kilo' => 'One kg grown'],
    'notes' => 'Sold means the price less toll, broker and carriage of the sale. What is still owed is in it. Your own work, grass from your own field and costs that name no animal are not in it.',
    'kilo_from' => ':from to :to: keeping it cost :cost, it grew :kg kg. The price paid for it and costs written after these days, such as a wage paid later, are not in this.', 'kilo_need' => 'To see the cost of one kg grown, the weight of two days and the costs between them have to be written.',
    'no_price' => 'The price paid for it is not written, so the real cost may be higher.', 'no_lines' => 'No money is written in the name of this animal yet.', 'bought_loose' => 'Animals bought, without a name',
    'sell' => 'Write a sale', 'add_cost' => 'Write another cost of it', 'to_animal' => 'Page of the animal',
    'farm' => 'Whole farm, from the start until today', 'who' => ['animals' => 'All animals together', 'apart' => 'In no animal\'s name', 'whole' => 'Total'],
    'if' => ['title' => 'If you sold now', 'help' => 'Put in a price, or a price of a kilo, and see. This is only worked out here, nothing is written.', 'ask' => 'If sold now, at what price (৳)', 'least' => 'To cover what was spent so far it has to bring at least', 'least_kg' => 'at :kg kg, :taka a kg', 'price' => 'Price (৳)', 'per_kg' => 'Or price of a kg (৳)', 'kg' => 'Weight (kg)', 'button' => 'Show', 'weight_on' => 'Last weight written on :day', 'sale' => 'It would bring :sale, spent so far :cost.', 'left' => 'After all costs :left would be left. Toll, broker and carriage would come off that.', 'short' => 'At this price :left would be missing to cover the costs.', 'no_weight' => 'To see it with a price of a kilo, write the weight too.'],
];
