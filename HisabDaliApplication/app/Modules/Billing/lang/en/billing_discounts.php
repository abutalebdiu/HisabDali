<?php

// M32.13 / M32.11 Discounts of the fee (admin): words in English. Added by hand.

return [
    'title' => 'Discounts',
    'intro' => 'A discount for an owner with more than one business, and for paying several months at once. A change counts from the next invoice; invoices already made stay as they are.',
    'steps_title' => 'More than one business',
    'on' => 'Give a discount for more than one business',
    'on_help' => 'The owner\'s businesses with a fee are counted from the oldest to the newest. Free and limited ones are not counted. The discount is on the monthly fee and module prices, not on add-ons.',
    'steps_help' => 'For example 10% from the 2nd and 20% from the 3rd. Clear a row to take it away.',
    'example' => 'Now on :plan the 1st business pays :first, the 2nd :second, the 3rd :third.',
    'terms_title' => 'Several months at once',
    'terms_help' => 'Either a percent off or some months free, not both. Paying one month is always possible.',
    'fields' => [
        'from' => 'From business number',
        'percent' => 'Discount (%)',
        'months' => 'Months',
        'free_months' => 'Months free',
    ],
    'owners_title' => 'Owners with more than one business: :count',
    'no_owners' => 'Nobody has more than one business yet.',
    'fees_off' => 'Fees are off now. These discounts count once they are on.',
    'msg' => [
        'saved' => 'Discounts saved. They count from the next invoice.',
    ],
    'errors' => [
        'no_steps' => 'Give at least one step while the discount is on.',
        'one_of' => 'Give a percent or free months, not both.',
        'free_too_many' => 'The free months must be fewer than the months.',
    ],
];
