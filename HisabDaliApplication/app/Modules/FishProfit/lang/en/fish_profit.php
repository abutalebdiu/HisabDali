<?php

// M85.06 Cost and profit by fish cycle. Added by hand (batch 48).

return [
    'title' => 'Profit by cycle', 'intro' => 'What each cycle cost, what a kilo of fish came to, and what was left. Cycles beside each other.',
    'none' => 'No cycle yet. When you write the stocking of a pond, its cost and profit come here.', 'start' => 'Write a stocking',
    'cycle' => 'Cycle', 'what' => 'What', 'value' => 'How much', 'all' => 'See :n older cycles', 'mixed' => 'Mixed or other fish', 'about' => 'about :v', 'total' => 'Total',
    'cells' => ['days' => 'Days', 'stocked' => 'Stocked', 'caught' => 'Caught', 'water' => 'In the water', 'fcr' => 'Feed for a kilo (FCR)', 'cost' => 'Total cost', 'income' => 'Total sales', 'profit' => 'Left', 'per_kg' => 'Cost of a kilo', 'price' => 'Average price of a kilo', 'left_kg' => 'Left of a kilo', 'left_decimal' => 'Left for each decimal', 'left_day' => 'Left for each day'],
    'said' => ['running' => ':n days, running', 'ended' => 'over in :n days', 'pieces' => ':n pieces', 'kg' => ':n kg'],
    'kept' => 'Left', 'spent' => 'Spent more so far', 'short' => 'Spent more than came in',
    'running_note' => 'The cycle is running. Fish in the water have no price here, so this is not the final account.',
    'sent' => ':kg of fish went to the arot and the slip is not written yet. The kilos are counted, the money is not. It is added when you write the slip.', 'write_slip' => 'Fish sales',
    'costs' => 'Costs', 'parts' => ['fry' => 'Fry (with bringing them)', 'feed' => 'Feed', 'medicine' => 'Medicine', 'lime' => 'Lime, fertilizer and work on the water', 'other' => 'Other costs', 'sell' => 'Costs of selling and what the arot took off'],
    'off' => ['commission' => 'Commission', 'kept' => 'Taken off at the arot (ice, toll and so on)', 'costs' => 'Paid by yourself (net, labour, carriage)'],
    'papers' => 'Costs of the cycle itself', 'none_cost' => 'No cost is written for this cycle yet.',
    'move' => ['in' => 'Came with fish from :from', 'out' => 'Went along with fish to :to', 'heads' => ':n fish on :day. Until that day the first pond had cost :cost; these fish are :part of its :whole (by number).', 'kg' => ':n fish on :day. Until that day the first pond had cost :cost; these fish are :part of its :whole (by weight).', 'rule' => 'Fish sold before keep their part of the cost in the first pond.'],
    'extras' => ['lease' => 'Lease of the pond', 'linked' => 'Costs before the fish came and after the cycle was over', 'before' => 'Costs before you began to write here', 'own' => 'Worth of fry from your own hatchery'],
    'extras_help' => [
        'lease' => 'The part of the :n days of this cycle, whatever is paid or still owed. In the books the lease stands with the pond.', 'linked' => 'You said these were for this cycle. In the books they stand with the pond, so here they count once.',
        'before' => 'You gave this sum when you wrote the cycle. It is not in the books.', 'own' => 'You gave this worth when you stocked the fry. It is only a word and in no book. It counts only when ticked. What the fry really cost stands with the round of the hatchery.',
    ],
    'lease_empty' => 'The pond was empty for :n days before this cycle. The lease of those days, :sum, is in no cycle.',
    'counted' => ['title' => 'What else can be counted', 'help' => 'What is ticked is part of the cost of this cycle. What you untick stays out until you tick it again.', 'save' => 'Count it this way', 'done' => 'It is counted that way now.', 'on' => 'counted', 'off' => 'not counted'],
    'feed' => 'Feed for a kilo of growth (FCR)', 'fcr_said' => 'It took :n kg of feed for one kilo of growth.',
    'fcr_from' => ['fed' => 'Feed given', 'caught' => 'Fish caught', 'water' => 'In the water, about', 'out' => 'Went to other ponds', 'stocked' => 'Weight when stocked', 'in' => 'Came from other ponds', 'growth' => 'Growth'],
    'fcr_dead' => 'The weight of dead fish is not in it.', 'weighed' => 'Fish in the water are counted by the last sample weight (:day). If they grew since, the real number is a little lower.', 'fry_unknown' => 'The weight of :n fry was not written, so the weight at the start is too low. The real number may be a little higher.',
    'need' => [
        'feed_money' => 'The feed has a price or a name but no kilos, so feed for a kilo cannot be told. Write the kilos or bags of feed on the daily page.', 'feed_unit' => 'Some feed is written in a measure whose kilos are not known, so this is not shown. Write the kilos of a bag on the daily page, or write feed in kilos.',
        'no_feed' => 'No feed is written for this cycle.', 'out_kg' => 'Some fish were sold, eaten or given without a weight, so kilos cannot be counted.', 'water' => 'Not all fish in the water have a sample weight. Weigh a few and write it to see this.',
        'move_kg' => 'The weight of fish moved between ponds is not known, so this cannot be counted.', 'had_kg' => 'The weight of fish that were there already is not written, so their growth cannot be told.', 'no_growth' => 'By the weights written the fish did not grow, so this cannot be counted. Please look at the weights again.', 'no_fish' => 'No fish were caught from this cycle.',
    ],
    'to_daily' => 'Daily page', 'to_weights' => 'Write a sample weight',
    'kilo' => 'One kilo', 'per_kg_from' => ':cost of cost over :kg of fish.', 'per_kg_running' => 'Both caught fish and fish in the water count, so it is about right only.', 'price_from' => 'By the kilos of the slip.', 'lost' => ':kg of weight was lost on the way and at the arot.', 'own' => ':kg eaten at home or given. In the kilos, not in the money.', 'no_size' => 'With the size of the pond written, this would also be shown for each decimal.',
    'income' => ['title' => 'Sales', 'fish' => 'Fish sold', 'rest' => 'Other sales', 'note' => 'Money still owed to you is counted.'],
    'kinds' => ['title' => 'By kind of fish', 'name' => 'Fish', 'kg' => 'Kilos', 'share' => 'Share', 'paisa' => 'Sold for', 'note' => 'Costs are not split by kind.'],
    'if' => ['title' => 'If all were sold today', 'help' => 'Put in a price to see. It is only worked out here and written nowhere.', 'price' => 'Price of a kilo (৳)', 'button' => 'Show', 'sale' => 'About :kg in the water would sell for :sale', 'left' => 'After all costs so far :left would be left', 'short' => 'After all costs so far :left would be missing', 'even' => 'To cover the costs so far a kilo would need :price', 'no_weight' => 'Fish in the water have no sample weight, so this cannot be counted.', 'bad' => 'Write the price in numbers, such as 220.'],
    'farm' => ['title' => 'The whole farm, from the start to today', 'help' => 'All income and cost of the books, each once. The total is the profit or loss of the farm.', 'cost' => 'Cost', 'income' => 'Income', 'left' => 'Left', 'cycles' => 'Of the cycles', 'linked' => 'Said to be for a cycle (before and after)', 'ponds' => 'On a pond only', 'hatchery' => 'Rounds of the hatchery', 'apart' => 'On no pond', 'loose' => 'What stands on ponds or on no name', 'note' => 'Here the lease stands with the pond as it was paid. The page of a cycle counts it by day, so the two differ.'],
    'empty' => ['title' => 'Lease of empty days', 'line' => ':pond: :n days without fish', 'help' => 'From the first cycle until today. This money is in no cycle.'],
    'hatchery' => 'Profit by round of the hatchery', 'hatchery_intro' => 'What each round cost and what spawn and fry brought.', 'hatchery_none' => 'No round of the hatchery is written yet.', 'round' => 'Round', 'to_hatchery' => 'Hatchery', 'brood_note' => 'Costs of brood fish belong to no round, so they are not here.', 'worth_note' => 'The worth of fry given to your own ponds is only what you said. It is not in the sales or in what is left.',
    'rounds' => ['cost' => 'Cost', 'income' => 'Sold', 'left' => 'Left', 'spawn_left' => 'Spawn left', 'fry_left' => 'Fry left', 'worth' => 'Worth given to own ponds'],
    'open' => 'See profit by cycle', 'to_cycle' => 'Page of the cycle', 'back' => 'All cycles',
    'audit' => ['counted' => ':who: what counts in its profit was changed'],
];
