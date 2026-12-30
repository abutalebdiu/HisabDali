<?php

// M84.03 Income and profit of a garage. Added by hand (batch 47).

return [
    'by_word' => 'Show by',
    'by' => ['sum' => 'The whole month', 'job' => 'Each job', 'kind' => 'Kind of vehicle', 'work' => 'Work', 'mechanic' => 'Mechanic'],
    'names' => ['sum' => 'What', 'job' => 'Job card', 'kind' => 'Kind of vehicle', 'work' => 'Work', 'mechanic' => 'Mechanic'],
    'sums' => ['labour' => 'Labour', 'parts' => 'Parts sold', 'other_in' => 'Other income', 'back' => 'Came back', 'own' => 'What parts of the shop had cost', 'outside' => 'What parts from outside had cost', 'pay' => 'Commission, wages and salaries', 'other_out' => 'Other costs', 'left' => 'Left after all costs'],
    'cols' => ['sum' => 'Taka', 'count' => 'How many', 'free' => 'Not charged', 'labour' => 'Labour', 'parts' => 'Parts', 'own' => 'Cost of own parts', 'outside' => 'Cost of parts from outside', 'other' => 'Other costs', 'commission' => 'Commission', 'left' => 'Left'],
    'none' => 'There is nothing in these days.',
    'discount' => ':sum was given less on bills. The income above is without it.',
    'counted' => 'Mechanics have another :sum of commission that is not reckoned yet. It comes to the costs above when it is reckoned.',
    'help' => ['sum' => 'All sums come out of the books. A bill counts on its day, paid or not.', 'job' => 'Jobs that were billed in these days. What a part cost stands with its job, also when it was bought before.', 'kind' => 'Jobs that were billed in these days, by kind of vehicle.', 'work' => 'Labour on the bills, less what was given less.', 'mechanic' => 'The share of the labour of each one, where it is written who did the work.'],
    'no_pay' => 'You may not see what mechanics and staff are paid, so that and what is left are not shown here.',
];
