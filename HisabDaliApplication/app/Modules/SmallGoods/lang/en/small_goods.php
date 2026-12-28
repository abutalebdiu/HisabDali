<?php

/** Small goods (M66.02): the list with labels, the sheet, what sells. Written by hand (batch 39). */
return [
    'title' => 'Small goods and quick sale',
    'none' => 'Exercise books, pens, colours, rulers: small goods stand here. To write many at once press "Many goods at once".',
    'counter' => 'Counter',
    'pick' => 'Choose',
    'labels' => 'Print labels',
    'labels_help' => 'Tick what needs labels. Beside it is how many came last time; change it as you like. A good without a code gets a short one. A book with an ISBN needs no label.',
    'copies' => 'How many labels',
    'code' => 'Code: :code',
    'no_code' => 'No code',
    'codes' => '{1} One good was given a new code.|[2,*] :n goods were given a new code.',
    'units' => ['piece' => 'piece', 'dozen' => 'dozen', 'box' => 'box', 'packet' => 'packet', 'ream' => 'ream'],
    'sheet' => [
        'title' => 'Many goods at once', 'help' => 'One good on a line. A name alone is enough. When you buy by the box or dozen, write the buying price and how many there are in that unit. Left empty, a dozen is 12 and a ream 500. The selling price is always for one piece (for a ream, one sheet).',
        'save' => 'Add all', 'row' => 'Line :n', 'made' => '{1} One good was added.|[2,*] :n goods were added.', 'refused' => '{1} One line was not added. The reason stands beside it; mend it and press again.|[2,*] :n lines were not added. The reasons stand beside them; mend them and press again.',
        'fields' => ['name' => 'Name', 'kind' => 'What it is', 'unit' => 'Bought by the', 'pieces' => 'Pieces in it', 'buy' => 'Buying price', 'sell' => 'Selling price of one', 'qty' => 'How many there are', 'code' => 'Barcode'],
    ],
    'sold' => ['title' => 'Which small goods sell', 'help' => 'After returns, the most pieces first.', 'top' => 'Going most', 'none' => 'No small good was sold in this time.', 'slow' => 'Not sold for long', 'slow_help' => 'In the shop, but not sold for more than :n days.', 'slow_none' => 'There is no such good.', 'last' => 'Last sold :day, :n days ago', 'never' => 'Not sold once in :n days', 'low' => 'Nearly out', 'low_help' => 'Those that fell below the limit you wrote.', 'low_none' => 'Nothing is below its limit. Write "Tell me when it falls to" on the page of a good to see it here.', 'left' => 'left :left'],
    'errors' => ['pieces' => 'Write how many are in one :unit.', 'buy' => 'Write the buying price of what is there.', 'empty' => 'Nothing was written on any line.', 'pick' => 'Tick the goods that need labels.'],
    'audit' => ['codes' => 'New codes given to :n goods'],
];
