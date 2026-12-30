<?php

// M85.03 Daily feed and work of the ponds. Added by hand (batch 47).

return [
    'title' => 'Daily feed and work',
    'help' => 'Write it once in the evening. Fill only the fields you know and leave the rest empty. If something is wrong, put it right here and save again.',
    'nav' => ['label' => 'Pages of the daily work', 'daily' => 'Daily sheet', 'care' => 'Medicine, lime, fertilizer', 'weights' => 'Sample weight', 'deaths' => 'Died', 'costs' => 'Other costs', 'report' => 'Report'],
    'none' => 'There was no fish in any pond on this day.',
    'none_new' => 'First write the fry you put into a pond. Then the daily feed can be written here.',
    'most' => 'One page shows at most :n ponds.',
    'today' => 'Today', 'yesterday' => 'Yesterday', 'other_day' => 'Another day', 'show' => 'Show',
    'save' => 'Save', 'saved' => 'The sheet is written.', 'nothing_new' => 'There was nothing new; everything stays as it was.',
    'fixed_reason' => 'Put right on the daily sheet',
    'store_line' => 'If the feed is in your stock already, choose it under "from the stock": the stock goes down and the cost is written by itself.',
    'bought_line' => '"Bought just now" is only for feed that is not written as bought anywhere else.',
    'fields' => [
        'day' => 'Date', 'done_on' => 'Date', 'batch' => 'Which pond', 'ponds' => 'Which ponds', 'ponds.*' => 'Pond', 'how' => 'How to share it', 'feed' => 'Feed (whole day)', 'morning' => 'Of this in the morning', 'unit' => 'Unit', 'from' => 'From where', 'name' => 'Which feed',
        'cost' => 'For how much', 'pay' => 'Money', 'payment_account_id' => 'Paid from', 'party_id' => 'From whom', 'dead' => 'Died (how many)', 'heads' => 'How many', 'kind_id' => 'Which fish', 'cause' => 'Cause, as far as you know', 'look' => 'How the water looks', 'note' => 'Anything else',
        'bag_kg' => 'Kg in one bag', 'notice' => 'Remind me in the app in the evening when the sheet is not written', 'stock_location_id' => 'Which store', 'rows' => 'Ponds',
        'what' => 'What you gave', 'material' => 'Name', 'qty' => 'How much in all', 'source' => 'From where', 'item_id' => 'Which good of the stock', 'seen' => 'Why', 'by_whom' => 'On whose advice', 'wait_days' => 'Days in which the fish may not be sold',
        'pieces' => 'How many fish', 'kilos' => 'Weight together', 'in' => 'Unit', 'kind' => 'What the cost is for', 'words' => 'In your own words', 'reason' => 'Reason',
    ],
    'units' => ['kg' => 'kg', 'bag' => 'bags'],
    'from' => ['none' => 'Only the amount', 'bought' => 'Bought just now', 'stock' => 'From the stock'],
    'pays' => ['now' => 'Paid', 'due' => 'Owed'],
    'hows' => ['size' => 'By the size of the pond (decimals)', 'alike' => 'The same for each'],
    'how_help' => 'When you choose several ponds, the total is shared this way.',
    'grams' => ':n g',
    'look_is' => 'Water: :look',
    'looks' => ['green' => 'Green', 'dark_green' => 'Dark green', 'brown' => 'Brown', 'clear' => 'Clear', 'muddy' => 'Muddy', 'scum' => 'Scum on top', 'smell' => 'Smells', 'gasping' => 'Fish gasp at the surface'],
    'bought_more' => 'Price, if you bought it just now', 'extra' => 'Which fish, cause, water and note',
    'day_n' => 'day :n of the cycle', 'alive' => 'about :n fish',
    'last_feed' => 'Last time: :what', 'pond_empty' => 'No fish now: :names', 'pond_empty_do' => 'Write lime or fertilizer you gave',
    'several' => 'Written more than once on this day: :what. Open them one by one to change them.', 'group' => ':what (given to several ponds together)', 'open' => 'Open', 'locked' => ':what (written by somebody else)', 'locked_money' => ':what (written as bought)', 'more_feed' => 'Another kind of feed too? Write it apart',
    'choices' => ['title' => 'Bag and reminder', 'saved' => 'Your choice is kept.'],
    'together' => ['title' => 'The same feed for several ponds', 'help' => 'Write how much you gave in all and choose the ponds. What went into each pond is worked out by itself.', 'save' => 'Save', 'done' => 'The feed of :n ponds is written.', 'none' => 'There is no fish in any pond now.'],
    'care' => [
        'title' => 'Medicine, lime and fertilizer', 'help' => 'What you gave to which pond, and when. Lime and fertilizer from before the fry came belong here too.', 'new' => 'Write something new', 'save' => 'Save', 'done' => 'It is written for :n ponds.', 'none' => 'Nothing is written for this time.', 'all' => 'All ponds', 'no_ponds' => 'Add a pond first.',
        'whats' => ['medicine' => 'Medicine', 'lime' => 'Lime', 'fertilizer' => 'Fertilizer', 'change' => 'Water changed or added', 'other' => 'Other work'],
        'advice' => 'Ask the upazila fisheries officer which medicine to give and how much. This app proposes no dose. Banned medicines and chemicals may not be used on a fish farm (Fish and Fish Products (Inspection and Quality Control) Act, 2020, section 16; ask the fisheries office which ones are banned).',
        'wait_help' => 'Write the days that stand on the packet or that the fisheries officer told you. When you write a sale of fish in these days, you will be reminded.', 'waiting' => ':pond:', 'seen_hint' => 'Such as muddy water, spots on the fish', 'qty_help' => 'For all ponds together. From the stock: in the unit of the stock.', 'for' => ':ponds', 'for_n' => ':n ponds: :ponds', 'empty_note' => 'no fish',
    ],
    'before' => ['title' => 'Work from before the fish came', 'help' => 'Was what you gave or spent on the pond before the fry came for this cycle? If so, press yes. It will help later when you look at the cost of the cycle.', 'join' => 'Yes, for this cycle', 'joined' => 'It is joined to the cycle.', 'own' => 'Joined to this cycle', 'part' => 'Take apart', 'parted' => 'Taken apart; it stands on the pond alone now.'],
    // Batch 48: a cost or work written after a cycle is over.
    'of_cycle' => [
        'which' => 'Which cycle was this for?', 'alone' => 'For no cycle, the pond only', 'days' => ':from to :to', 'since' => 'running since :from', 'went' => 'It went to the cycle ":who".',
        'help' => 'If you leave this empty, the date decides. When a bill comes after a cycle is over, choose that cycle here. The cycle need not be opened again.', 'help_feed' => 'If you leave this empty, the date decides. If feed of a finished cycle was forgotten, choose that cycle and give the day the fish were fed.',
        'see' => 'These ponds have costs or work that are not joined to any cycle. You can say so on the page of the pond.', 'loose_help' => 'These stand on the pond alone now. If they were for a cycle, tick them and choose the cycle; it will help later when you look at its profit. If not, leave them as they are.',
        'for' => 'For which cycle', 'save' => 'It was for this cycle', 'tick' => 'First tick which ones.', 'said' => 'Joined to this cycle: :who',
    ],
    'weights' => [
        'title' => 'Sample weight', 'help' => 'Net a few fish and weigh them together. Write how many and how heavy, and the average of one is worked out.', 'write' => 'Write a weight', 'save' => 'Save', 'done' => 'It is written. One weighs :one on average.', 'none' => 'No sample weight is written yet.', 'all' => 'All ponds', 'all_kinds' => 'All fish together', 'units' => ['kg' => 'kg', 'gram' => 'grams'],
        'last' => 'Last weight :one, :day', 'growth' => 'Grew :n grams a day on average (since :day, :days days)', 'less' => ':n grams a day less than last time (since :day, :days days). The fish of the sample may have been small.', 'same' => 'The same as last time', 'water' => 'About :n kg in the water', 'line' => 'Growth of the weight', 'list' => 'What was written', 'sample' => ':n weighed', 'more' => 'Show all weights',
    ],
    'deaths' => [
        'title' => 'Died', 'help' => 'How many fish died in which pond, when and of what. What you write on the daily sheet comes here too.', 'write' => 'Write deaths', 'save' => 'Save', 'done' => 'It is written.', 'none' => 'Nothing is written for this time.', 'all' => 'All ponds', 'by_pond' => 'By pond', 'dead_of' => ':in were put in, :dead died (:pct%)', 'week' => ':n in the last 7 days',
        'causes' => 'By cause', 'no_cause' => 'No cause written', 'list' => 'By date', 'sum' => ':n in all', 'n' => ':n', 'by' => 'written by :name', 'mass' => 'When many fish died at once and the cycle has to end, go to the page of the cycle.', 'office' => 'When many fish die at once, tell the upazila fisheries office right away. Ask them too what to do with the dead fish.',
        'guess' => ['Not known', 'Lack of oxygen', 'Heat', 'Cold', 'Illness', 'Bad water', 'On the way here', 'Birds or snakes'],
    ],
    'costs' => [
        'title' => 'Other costs of the ponds', 'help' => 'Electricity of the pump, a guard, the net, a day of labour. Feed, medicine, lime and the lease have pages of their own.', 'new' => 'Write a cost', 'save' => 'Save', 'done' => ':sum is written.', 'none' => 'No cost is written for this time.', 'undo' => 'Take back', 'undone' => 'The cost is taken back.', 'owed' => ':sum owed', 'sum' => 'Total',
        'kinds' => ['power' => 'Electricity or oil', 'guard' => 'Guard', 'net' => 'Net', 'labour' => 'Labour of a day', 'repair' => 'Repair of the bank or pump', 'water' => 'Pumping water', 'other' => 'Other'], 'labour_help' => 'You may write in your own words who worked. It opens no wage account for anybody.',
    ],
    'report' => [
        'title' => 'Feed and work of the ponds', 'help' => 'How much feed, medicine, lime and fertilizer went into which pond, and how many fish died.', 'none' => 'Nothing is written for this time.', 'no_fish' => ':pond (without fish)', 'by_pond' => 'By pond', 'by_good' => 'By what was given', 'by_month' => 'By month', 'sum' => 'Total', 'all' => 'All ponds', 'whole' => 'Whole cycle', 'pick' => 'Choose a cycle', 'nameless' => 'No name written', 'times' => ':n times', 'bags_n' => ':n bags', 'before' => 'With the work from before the fish came and after the end that was joined to it.',
        'columns' => ['pond' => 'Pond', 'feed' => 'Feed', 'bags' => 'Bags', 'medicine' => 'Medicine', 'water' => 'Lime, fertilizer and other', 'dead' => 'Died', 'weight' => 'Last weight', 'm_feed' => 'Cost of feed', 'm_care' => 'Cost of medicine, lime and fertilizer', 'm_other' => 'Other costs', 'm_all' => 'Costs in all', 'month' => 'Month'],
        'money_note' => 'Only the costs written on these pages. The price of the fry, the lease and the costs of the harvest are not in it.',
    ],
    'blank' => ['title' => 'Sheet for the pond', 'button' => 'Empty sheet for the pond', 'sub' => ':name. On :start there are about :n fish.', 'day' => 'Date', 'feed_am' => 'Feed, morning', 'feed_pm' => 'Feed, evening', 'dead' => 'Died', 'look' => 'Water', 'care' => 'Medicine, lime, fertilizer', 'note' => 'Note', 'sign' => 'Signed', 'foot' => 'In the evening, copy this sheet into the daily sheet of HisabDali.'],
    'notice' => ['title' => 'Today\'s sheet is not written', 'one' => 'Today\'s feed of the pond :name is not written.', 'many' => 'Today\'s feed of :n ponds is not written.'],
    'audit' => ['joined' => ':who: :n works from before the fish came were joined to this cycle', 'said' => ':who: :n costs or works of the pond were joined to this cycle', 'parted' => ':who: :n joined works were taken apart from the cycle'],
    'errors' => [
        'back_too_far' => 'This page takes at most :n days back.', 'cycle' => 'There is no running cycle in this pond. Open the page again.', 'changed' => ':who: somebody else has changed this in the meantime. Open the page again and have a look.', 'not_yours' => ':who: somebody else wrote this. The owner or a manager can change it.', 'sheet' => ':who: :why',
        'bag' => 'First write how many kg are in one bag.', 'morning' => 'The feed of the morning cannot be more than that of the whole day.', 'cost' => 'Write how much it cost.', 'item' => 'Choose which feed of the stock it was.', 'not_by_weight' => ':item is not counted by weight in the stock. Write it apart on the page of feed.',
        'of_cycle' => 'Choose which cycle of this pond it was for.', 'over_stock' => '":who" is over, so feed cannot be taken out of the stock for it. You can write feed that was bought, or the amount only, or open the cycle again first.', 'over_day' => '":who" ran from :from to :to. Give the day the fish were fed.',
        'ponds' => 'Choose at least one pond that is in use.', 'no_size' => ':who: the size of the pond is not written. Write its decimals first, or choose "the same for each".', 'party' => 'When it is owed, choose to whom.', 'heading' => 'The heading for this cost was not found.', 'gone' => 'This was taken back already.',
    ],
];
