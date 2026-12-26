<?php

// M58.06 Profit by cow. Added by hand (batch 36).

return [
    'title' => 'Profit by cow', 'intro' => 'How much milk each cow gave, what it brought in, what she cost and what is left. All cows side by side.',
    'none' => 'Nothing is written for these days.',
    'farm' => ['income' => 'Income', 'cost' => 'Costs', 'left' => 'Left, whole farm'],
    'columns' => ['name' => 'Cow', 'litres' => 'Milk (litres)', 'milk' => 'Milk money', 'more' => 'Dung and other income', 'feed' => 'Feed', 'treatment' => 'Treatment', 'breeding' => 'Breeding', 'other' => 'Others', 'cost' => 'All costs', 'left' => 'Left', 'share' => 'Part of the farm\'s costs', 'after' => 'Left after that part', 'litre_cost' => 'Cost of a litre', 'litre_in' => 'Income of a litre'],
    'all' => 'All animals', 'whole' => 'Whole farm', 'month' => 'Month', 'litres' => ':n litres', 'dry' => 'dry now', 'dry_note' => 'while she is dry there are costs and no income, that is normal', 'no_milk' => 'no milk written', 'in_milk' => ':n days in milk',
    'open' => 'Milk given on the round that is on no bill yet: :n litres, worth :sum. Once the bill is made, the money is shared over the cows and comes here.', 'to_bills' => 'Make the bills',
    'behind' => 'Costs above income for :n months in a row', 'behind_by' => ':sum more went out than came in over these months.', 'behind_note' => 'These are only your own numbers. A calf, how long she is in milk, illness or the price of feed: there can be many reasons.',
    'common_on' => 'See it with an equal part of the farm\'s common costs', 'common_off' => 'See only the cow\'s own costs', 'common_note' => 'Costs that name no animal, :sum, are shown shared alike over :n cows (those that gave milk in these days or are dry now). This is only worked out on this page, it is written nowhere.',
    'loose' => 'In no animal\'s name, of the whole farm', 'loose_help' => 'Wages, electricity or income that was not shared stand in nobody\'s name, so they are not in the sums of the cows above.', 'no_loose' => 'Nothing like this is written.', 'no_cow' => 'whole farm',
    'apart' => 'Kept apart', 'bought' => 'Buying animals took :sum (with toll, broker and carriage). It is not counted in the month.', 'sold' => 'Selling animals brought :sum (less the costs of selling). It is not counted in the month.',
    'went' => 'This milk brought no money: :list.', 'wents' => ['calf' => 'the calf drank :n litres', 'home' => ':n litres at home', 'given' => ':n litres given away', 'spoiled' => ':n litres spoiled', 'kept' => ':n litres kept apart after a medicine'],
    'notes' => 'Money of milk is shared by the litres each cow gave in the days it was sold for. Cost and income of a litre count all milk that was written. Your own work and grass from your own field are not in it. What is still owed counts as income.',
    'by_month' => 'The last :n months', 'whole_life' => 'From the start until today, with buying and selling: costs :cost, income :income, left :left.', 'to_cow' => 'Page of the cow',
];
