<?php

// M57.01 The batches of a poultry farm, and words the other pages of the farm share. Begun with "php artisan hisab:crud poultry_flocks", written by hand (batch 35).

return [
    'title' => 'Batches of birds',
    'singular' => 'Batch',
    'help' => 'Which batch is in which shed, how old it is and how many birds are there. Write the daily sheet every evening and the rest adds itself up.',
    'nav' => ['label' => 'Pages of the farm', 'flocks' => 'Batches', 'daily' => 'Daily sheet', 'deaths' => 'Deaths', 'eggs' => 'Eggs', 'sales' => 'Sales', 'plans' => 'Vaccines', 'profit' => 'Cost and profit', 'dealers' => 'Dealers'],
    'uses' => ['broiler' => 'Broiler', 'layer' => 'Layer', 'sonali' => 'Sonali', 'duck' => 'Duck', 'breeder' => 'Breeder', 'other' => 'Other'],
    'dead_arrival' => 'Dead on arrival',
    'new' => 'New batch came in',
    'new_there' => 'A batch that is there already',
    'none' => 'No batch is written yet. If chicks came today, press "New batch came in". If there are birds on the farm already, press "A batch that is there already".',
    'none_running' => 'No batch is running now.',
    'running' => 'Running now',
    'finished' => 'Finished batches',
    'fields' => [
        'use' => 'Kind of birds', 'title' => 'Name of the batch', 'unit_id' => 'Which shed or house', 'shed' => 'Name of the new shed', 'starts_on' => 'Day they came', 'starts_on_there' => 'Day you counted them', 'bought' => 'Chicks you paid for', 'free' => 'Chicks that came free', 'dead' => 'Dead on arrival',
        'heads' => 'How many are there now', 'breed' => 'Breed', 'age_days' => 'Age on that day (days)', 'age_days_there' => 'Age on that day (days)', 'source' => 'From where (hatchery or dealer)', 'amount' => 'Total price (taka)', 'rate' => 'Price of one (taka)', 'transport' => 'Carriage (taka)',
        'pay' => 'Money', 'paid' => 'Paid now', 'payment_account_id' => 'Paid from', 'party_id' => 'Bought from', 'party_name' => 'Or a new name', 'plan_id' => 'Vaccine plan', 'target_days' => 'Age at which you mean to sell (days)', 'room' => 'Part of the shed', 'litter' => 'Litter on the floor', 'note' => 'Note',
        'before' => 'What it has cost so far (taka)', 'found' => 'How many you counted', 'on' => 'Last day', 'home' => 'Eaten at home', 'given' => 'Given to somebody', 'dead_left' => 'Died', 'left_reason' => 'What became of the rest', 'reason' => 'Reason', 'wait_ok' => 'The days after the medicine are not over, but they were eaten or given', 'wait_reason' => 'Why',
    ],
    'form' => [
        'which' => 'Which birds, which shed', 'how_many' => 'How many chicks', 'price' => 'Price', 'more' => 'More (can wait)',
        'shed_busy' => ':name (a batch is running)', 'busy_hint' => 'One shed can hold two batches. Then write feed and deaths for each batch on its own.',
        'title_help' => 'Leave it empty and the month becomes the name, such as "Broiler, December 2026" (in Bangla).', 'price_help' => 'The total or the price of one, either is enough. Free chicks have no price.', 'no_price' => 'Leave it empty to write the price later.',
        'before_help' => 'What went into this batch before you began with HisabDali, as you remember it. It is only a note: no money leaves today\'s cash.', 'breed_help' => 'The name you use, such as: :names',
        'plan_none' => 'No plan now', 'plan_usual' => 'The usual plan of these birds (if there is one)', 'there_help' => 'How many are there today (or on the day you counted) and how old they are: that is enough to begin.', 'age_help' => '1 for day-old chicks.', 'back_new' => 'New chicks came today', 'back_there' => 'The birds are on the farm already',
        'save_new' => 'Save the batch', 'save_there' => 'Save the batch',
    ],
    'pays' => ['now' => 'Paid in full', 'part' => 'Paid a part', 'due' => 'Owed'],
    'now' => [
        'day' => 'Day :n', 'day_unknown' => 'Age not written', 'alive' => 'Alive', 'alive_n' => ':n alive', 'came' => 'Came in', 'dead' => 'Died', 'dead_n' => ':n died (:pct%)', 'lost_n' => ':n not found', 'sold' => 'Sold', 'home' => 'Eaten at home or given', 'other' => 'More or fewer when counted', 'pct' => ':pct%',
        'today_done' => 'Today is written', 'today_not' => 'Today is not written yet', 'next' => 'Next vaccine: :name, :day', 'target' => 'To be sold at :n days', 'target_left' => ':n days until sale', 'target_over' => 'The day of sale has passed', 'n' => ':n', 'from_to' => ':from to :to',
        'since' => 'since :day', 'was_there' => 'was there before', 'bought' => ':n bought', 'free' => ':n free', 'before' => 'Cost before HisabDali', 'before_note' => 'As you told it; not part of the costs in the books.',
        'no_price' => 'The price of the chicks is not written yet.', 'write_price' => 'Write the price', 'finished_on' => 'finished on :day', 'weight' => 'Last average weight', 'weight_n' => ':n kg',
    ],
    'many_dead' => 'On :day, :dead of :of died. That is many. Tell the upazila livestock office or your vet.',
    'do' => ['daily' => 'Write today', 'eggs' => 'Eggs', 'sell' => 'Sell', 'care' => 'Vaccines', 'count' => 'Count them', 'finish' => 'Finish the batch', 'edit' => 'Change details', 'table' => 'Book by day', 'deaths' => 'Deaths', 'records' => 'All entries', 'reopen' => 'Open the batch again', 'dealer' => 'Settle with the dealer'],
    'count' => ['title' => 'Count the birds', 'help' => 'Write how many you counted in the shed. If the book says more or fewer, it is put right as of today.', 'save' => 'Put it right'],
    'finish' => [
        'title' => 'Finish the batch', 'intro' => 'Finish the batch when the shed is empty. Nothing new can be written for it after that, but it can be opened again.', 'left' => 'The book still has :n birds. Write what became of them.', 'sell_first' => 'They were sold: write the sale first', 'none_left' => 'No birds are left in the book.',
        'reason_help' => 'If some are left after the fields above, write why, such as "counted wrongly".', 'button' => 'Finish the batch', 'note' => 'On the day the batch was finished', 'dues' => 'There may be dues with the dealer who gave the chicks or the feed. Settle them at the end of the batch.',
        'wait' => 'The days after a medicine are not over for this batch (:who). Ask the vet whether the birds may be eaten or given now.',
    ],
    'reopen_help' => 'If it was finished by mistake, write why and open it again. Birds written off at the end come back.',
    'done' => ['new' => 'The batch is written.', 'updated' => 'The details are changed.', 'counted' => 'The number is put right.', 'count_right' => 'The count agrees with the book.', 'finished' => 'The batch is finished.', 'reopened' => 'The batch is running again.'],
    'errors' => [
        'shed' => 'Choose the shed, or write the name of a new one.', 'heads' => 'Write how many birds.', 'dead_more' => ':n came; more cannot have been dead.', 'price_of' => 'With a price, write how many you paid for too.', 'price_first' => 'With carriage or money paid, write the price of the chicks too.', 'left_more' => 'The book has :n; you cannot write more.',
        'rate_total' => 'The number times the price of one makes :total. That does not agree with the total.', 'finished' => 'This batch is finished.',
        'back_too_far' => 'This page does not go back so far. You can write up to :n days back.', 'changed' => ':who: somebody else has written this day in the meantime. Look at what is there now and change it again if you need to.', 'not_yours' => ':who: somebody else wrote this. Ask the owner or manager to change it.', 'sheet' => ':who: :why', 'flock' => 'This batch was not found or is finished.', 'weight' => ':who: write the average weight too, not only how many you weighed.', 'cost' => ':who: write what you paid.',
    ],
    'audit' => ['updated' => 'Batch of birds changed: :who'],
];
