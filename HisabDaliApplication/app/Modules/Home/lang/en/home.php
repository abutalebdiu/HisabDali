<?php

// M52 Privacy of the book of a home. Added by hand (batch 32).

return [
    'privacy' => [
        'title' => 'Privacy and AI',
        'intro' => 'The accounts of your home are yours. See here what is kept encrypted, and decide whether AI may read this book.',
        'hidden' => 'What is kept encrypted',
        'hidden_list' => [
            'Words written beside income, expenses, loans and transfers, such as "went to the doctor"',
            'Numbers of bank, bKash and Nagad accounts (the last 4 digits show)',
            'Pictures of receipts',
            'Details of DPS, FDR and savings certificates: name of the bank, number, sum aimed at',
            'What you write in the lists for the tax return',
        ],
        'open' => 'What is not encrypted',
        'open_text' => 'The sum of each income and expense, dates, names of headings and accounts, names of regular bills, and names and mobile numbers of people. Totals and reports are made from them. Only you and those you allow can see them.',
        'ai' => 'May AI read this book?',
        'is_on' => 'Yes, it is on',
        'is_off' => 'No, it is off',
        'since' => 'since :day',
        'ai_text' => 'While it is off, nothing of this book goes to AI. When you turn it on, you can write entries with AI, from words or from a picture, and ask questions about your accounts; your words then go to the AI service with mobile numbers and names covered. A picture cannot be covered. You can turn it off at any time.',
        'ai_family' => 'This switch is for the book of the whole family. Besides it, each member has to give their own consent.',
        'no_module' => 'The AI assistant is not switched on yet. Switch it on from the page of modules.',
        'no_consent' => 'You have not given your own consent to AI yet. Give it on the privacy page of your account.',
        'turn_on' => 'Yes, let AI read it',
        'turn_off' => 'Turn it off',
    ],
    'done' => ['ai_on' => 'AI may read this book now.', 'ai_off' => 'Turned off. Nothing of this book goes to AI any more.'],
    'audit' => ['ai_on' => 'AI was allowed to read the own book', 'ai_off' => 'AI was shut out of the own book'],
];
