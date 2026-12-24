<?php

// M52.01, M52.02 The own book of a person or a family. Plain words of a home, none of a shop or of bookkeeping. Added by hand (batch 32).

return [
    'title' => 'Today',
    'today' => 'Today',
    'yesterday' => 'Yesterday',
    'have' => 'All together you have',
    'where' => 'Where the money is',
    'came' => 'Came in',
    'went' => 'Spent',
    'left' => 'Left',
    'late' => 'the day has passed',
    'soon' => 'Coming up',
    'latest' => 'Written last',
    'back' => 'Back',
    'all' => 'Total',
    'print' => 'Print',
    'excel' => 'Excel',
    'undone' => 'Removed',
    'from_to' => ':from to :to',
    'kinds' => ['expense' => 'Expense', 'income' => 'Income'],
    'write' => ['expense' => 'Write an expense', 'income' => 'Write income', 'move' => 'Move money'],
    'titles' => ['expense' => 'Expenses of the month', 'income' => 'Income of the month'],
    'types' => ['account_transfer' => 'Money moved', 'opening_balance' => 'What there was at the start', 'cash_count' => 'Cash counted and settled'],
    'cols' => ['day' => 'Day', 'heading' => 'Heading', 'words' => 'Note', 'account' => 'From or to', 'amount' => 'Taka'],

    'fields' => [
        'amount' => 'How much', 'heading' => 'Heading', 'new_heading' => 'New heading', 'account_id' => 'Place of the money', 'account' => ['expense' => 'Paid from', 'income' => 'Where it came in'],
        'day' => 'Which day', 'other_day' => 'Date', 'words' => 'Note (optional)', 'photo' => 'Picture of the receipt', 'more' => 'More expenses',
    ],

    'first' => [
        'title' => 'Let us begin',
        'text' => 'Write down what you earn and spend, and at the end of the month you see where the money went. The words you write are kept hidden.',
        'start' => 'Write how much there is now',
        'write' => 'Write one expense of today',
    ],

    'form' => [
        'edit' => ['expense' => 'Put an expense right', 'income' => 'Put income right'],
        'more_headings' => 'More headings',
        'own_heading' => 'A new heading of your own',
        'own_heading_help' => 'For example: tuition, garden. With a name here, it is written under the new heading.',
        'other_day' => 'Another day',
        'words_help' => 'Kept hidden. Only who may see this book can read it.',
        'list' => 'Several at once (a shopping list)',
        'list_help' => 'Write money that was paid together one by one. The one above is the first, the rest goes here.',
        'same_heading' => 'Same heading as above',
        'what' => 'What it was for',
        'photo' => 'Picture of the receipt',
        'photo_help' => 'JPG, PNG or WebP. The picture is kept hidden; only who may see this book sees it.',
        'save' => 'Write it down',
        'save_change' => 'Save the correction',
        'look' => 'Look at it',
        'next' => 'or write the next one below.',
    ],

    'list' => [
        'sum' => ['expense' => 'Spent this month', 'income' => 'Income this month'],
        'found' => 'Total of what you looked for',
        'besides' => 'Besides, :amount was written on other pages, such as a charge for moving money or the difference of a check.',
        'all_headings' => 'All headings',
        'all_accounts' => 'All places',
        'search' => 'Search the notes',
        'empty' => ['expense' => 'No expense was written this month.', 'income' => 'No income was written this month.'],
        'nothing' => 'Nothing like this was found.',
    ],

    'show' => [
        'moved' => 'From and to',
        'charge' => 'Charge',
        'by' => 'Written by',
        'edit' => 'Put it right',
        'again' => 'Write it again',
        'general' => 'See the whole entry',
        'gone' => 'This entry was removed and does not count any more.',
        'new_one' => 'See the corrected one',
        'not_yours' => 'You can change or remove your own entry on the day you wrote it. Later, ask who looks after this book.',
    ],

    'undo' => [
        'title' => 'Remove',
        'why' => 'Why should it go?',
        'reasons' => ['wrong' => 'Written by mistake', 'twice' => 'Written twice', 'returned' => 'Not bought, or given back', 'other' => 'Another reason'],
        'words' => 'For another reason, in your own words (optional)',
        'help' => 'The money goes back to where it was. A mark of what was removed stays, so that nobody has to doubt the book.',
        'do' => 'Yes, remove it',
    ],

    // Kept with the entry.
    'reasons_said' => [
        'wrong' => 'It was written by mistake', 'twice' => 'The same thing was written twice', 'returned' => 'Not bought, or given back', 'other' => 'Removed for another reason', 'other_words' => 'Removed, because: :words', 'put_right' => 'The entry was put right',
    ],

    'budget' => [
        'title' => 'Budget of this month',
        'line' => ':amount left of :limit',
        'line_over' => ':amount over :limit',
        'left' => ':name: :percent% of the budget is used, :amount left.',
        'over' => ':name: over the budget by :amount.',
        'none' => 'Set how much you want to spend in a month, and you will know in good time.',
        'make' => 'Make a budget in two minutes',
    ],

    'first_budget' => [
        'title' => 'First budget',
        'intro' => 'We looked at what you wrote and put in round sums close to it. Change them as you like. Empty the box where you want no budget.',
        'intro_new' => 'Write roughly what you want to spend in a month on some of these. One is enough. You can change it whenever you like.',
        'whole' => 'All costs together',
        'help' => 'We tell you when you come near the budget and when it is used up. Only in the app, not by SMS.',
        'save' => 'Keep this budget',
        'all' => 'Show all headings',
        'none' => 'Please write a sum in at least one box.',
        'done' => 'The budget is set. Keep writing your expenses; you see here what is left.',
    ],

    'done' => [
        'expense' => 'Expense of :amount written down (:day).',
        'income' => 'Income of :amount written down (:day).',
        'twice' => 'This was written down already; it was not written again.',
        'changed' => 'Put right.',
        'undone' => 'Removed.',
    ],

    'below' => 'By what is written, :amount more left :name than was in it. Write what there was at the start if that is missing, or check it.',
    'below_short' => 'By what is written, :amount more left :name than was in it. Perhaps some income is still to be written.',

    'errors' => [
        'heading' => 'Please choose what the money was for.',
        'amount' => 'Please write how much.',
        'gone' => 'This entry was changed in the meantime. Please open the page again.',
        'not_yours' => 'This entry cannot be changed or removed from here.',
        'photo' => 'The picture could not be opened. Please use a JPG, PNG or WebP picture.',
        'headings_full' => 'No more new headings can be added. Please choose one of the others.',
        'accounts_full' => 'No more places of this kind can be added.',
        'charge' => 'This book has no heading for charges, so the charge cannot be written.',
        'has_start' => 'The start of this place is written already. If it does not match now, use "Check it".',
        'nothing_typed' => 'Please write a sum in at least one box.',
        'name_taken' => 'Another place in use has this name now. Please rename that one first.',
        'too_many' => 'At most :max entries can be taken at once. Please choose a heading or a place.',
    ],

    'audit' => ['exported' => 'A list of the own book was downloaded (:format)'],
];
