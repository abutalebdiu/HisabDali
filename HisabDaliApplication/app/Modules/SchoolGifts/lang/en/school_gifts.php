<?php

/** M73.05 Donations, zakat and grants to a school or madrasa, and things that are given. Added by hand (batch 43). */
return [
    'title' => 'Donations and donors',
    'intro' => 'Who gave what: donations, zakat, grants or things. Money written here stands in the books too. Only who has the permission sees who gave how much.',
    'nav' => ['index' => 'All entries', 'things' => 'Gifts in kind', 'reports' => 'Accounts', 'donors' => 'Given by whom'],
    'actions' => ['gift' => 'Write a donation', 'thing' => 'Write a gift in kind', 'save' => 'Write it down', 'print' => 'Print the receipt', 'next' => 'Write another one'],
    'kinds' => ['gift' => 'Donation', 'zakat' => 'Zakat', 'grant' => 'Grant'],
    'this_month' => 'Came in :month',
    'all_kinds' => 'All kinds',
    'search' => 'Name, area or number of the receipt',
    'none' => 'No donation is written yet. Write the first one with the button above.',
    'a_donor' => 'A donor',
    'nameless_many' => 'Donations without a name',
    'taken_back' => 'Taken back',
    'papers' => ['a5' => 'Half a page (A5)', 'thermal80' => 'Small slip'],
    'fields' => [
        'who' => 'Who gave', 'party_id' => 'Name from the list', 'name' => 'Name', 'mobile' => 'Mobile', 'village' => 'Area', 'kind' => 'What it is', 'amount' => 'How much', 'account_id' => 'Money came into', 'fund_id' => 'Into which fund', 'zakat_yes' => 'Zakat fund',
        'day' => 'Day', 'words' => 'Note', 'hide_name' => 'Do not write the name on the receipt', 'reason' => 'Why', 'form_key' => 'Form', 'got_on' => 'Day', 'what' => 'What was given', 'how_much' => 'How much', 'worth_words' => 'Rough value in your own words', 'note' => 'Note',
    ],
    'gift' => [
        'title' => 'Write a donation', 'kind_help' => 'Choose "Grant" when the government or an organisation gives it with a paper.', 'auto' => 'By itself (zakat into the zakat fund, all else into the general one)',
        'fund_help' => 'When the donor gives for lillah boarding or the orphanage, choose that fund: then the money is kept apart from the start.', 'zakat_yes' => 'Yes, write it like this', 'words_help' => 'Do not write the name of a student or anything about one.',
        'abroad' => 'Money from abroad cannot be written here: a permission is needed first.',
    ],
    'one' => ['title' => 'Receipt :number', 'by' => 'Written by', 'text' => 'A thank-you text', 'text_help' => 'You may copy it and send it from your own phone. The software sends nothing by itself.', 'voucher' => 'See it in the books', 'giver_page' => 'What this donor gave in a year', 'hidden' => 'The receipt does not say the name', 'reversed' => 'This entry was taken back and does not count. Reason: :reason'],
    'undo' => ['title' => 'It was a mistake, take it back', 'help' => 'The entry stays in the list, struck out, and the money leaves the books. Then write it again as it should be.', 'reason_help' => 'Write at least :n letters.'],
    'thanks' => ':name, on :day we received your :kind of :sum for :school. Receipt number :number. Thank you.',
    'thanks_nameless' => 'On :day we received :kind of :sum for :school. Receipt number :number. Thank you.',
    'receipt' => ['title' => 'Donation receipt', 'thing_title' => 'Receipt of a gift in kind', 'giver' => 'Given by', 'kind' => 'For', 'sum' => 'Amount', 'in_words' => 'In words', 'by' => 'Received by', 'back' => 'Taken back', 'thanks' => 'Thank you.', 'what' => 'What', 'how_much' => 'How much'],
    'things' => ['title' => 'Gifts in kind', 'intro' => 'Rice, a cow, books: what is not money. They stand in this list only and are not added to the money.', 'none' => 'No gift in kind is written yet.', 'search' => 'Thing or name', 'worth_help' => 'Only to remember, it is not added to the books.', 'how_help' => 'For example: 2 sacks, 1, 50 copies', 'cancel' => 'It was a mistake, strike it out', 'cancel_help' => 'It stays in the list, struck out.', 'cancelled' => 'Struck out: :reason', 'by' => 'Written by'],
    'report' => ['by' => 'By', 'note' => 'What was taken back is not in it. Gifts in kind have a list of their own.', 'private' => 'This list says who gave how much. Do not show it outside.', 'paper' => 'Paper for a year',
        'columns' => ['month' => 'Month', 'kind' => 'Kind', 'fund' => 'Fund', 'account' => 'Account', 'n' => 'Entries', 'paisa' => 'Sum', 'giver' => 'Given by', 'total' => 'Total']],
    'statement' => ['title' => 'Donations in :year', 'for' => 'Given by', 'none' => 'Nothing is written in this year.', 'day' => 'Day', 'number' => 'Receipt', 'kind' => 'For', 'sum' => 'Sum', 'total' => 'Total', 'words' => 'In words'],
    'done' => ['taken' => 'Written. You can give the receipt now.', 'reversed' => 'It was taken back.', 'thing' => 'Written. You can give the receipt now.', 'thing_cancelled' => 'It was struck out.'],
    'errors' => [
        'parts' => 'Who gave, how much and as what: all of it has to be right.',
        'kind' => 'Choose what the money is.', 'who' => 'Choose a name from the list.', 'name_needed' => 'Write who gave the grant.', 'fund' => 'This fund was not found or is closed.',
        'zakat_fund' => 'Zakat goes into ":fund", not into a fund for zakat. What zakat may be spent on is a matter of its own; ask a scholar to confirm it. Write it like this?',
        'abroad' => ':name is written down as giving from abroad. Money from abroad cannot be written here: a permission is needed first.',
    ],
];
