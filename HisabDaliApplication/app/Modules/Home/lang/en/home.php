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
    // Batch 33: the same page for a mess (M54) and a landlord (M55).
    'privacy_mess' => [
        'intro' => 'The accounts of the mess belong to the mess. See here what is kept encrypted, and decide whether AI may read this book.',
        'hidden_list' => ['Words written beside bazar, costs and money given', 'Numbers of bank, bKash and Nagad accounts (the last 4 digits show)', 'Words written when the manager changes'],
        'open_text' => 'Every sum, day and heading, numbers of meals, rooms and seats, and names and mobile numbers of members. They are read to share costs and work out accounts. A member sees only the own account.',
    ],
    'privacy_landlord' => [
        'intro' => 'The accounts of your rent and what you know of your tenants are in your care. See here what is kept encrypted, and decide whether AI may read this book.',
        'hidden_list' => ['NID number (the last 4 digits show), picture and pictures of the NID of a tenant', 'Emergency contact of a tenant and words written about them', 'Sums and terms of rent agreements, and each line of a monthly bill', 'Words and pictures of repairs, pictures of receipts, and holding numbers', 'Words written beside income, expenses and loans', 'Numbers of bank, bKash and Nagad accounts (the last 4 digits show)'],
        'open_text' => 'The sum of every entry and bill, days, names of houses and flats, names and mobile numbers of tenants, names of regular bills, the text of an SMS that was sent, and pictures kept under "Documents", such as the paper of an agreement. Only you and those you allow see them.',
    ],
    // Batch 34: a personal assistant (M56).
    'privacy_assistant' => [
        'intro' => 'What you write here is yours alone. See what is kept hidden, and decide whether AI may read this book.',
        'hidden_list' => ['Pictures and numbers of papers (the last 4 digits show), whose they are, and notes', 'Names, years and notes of birthdays and special days', 'What you write in the to-do list', 'Words written beside costs and income', 'Numbers of bank, bKash and Nagad accounts (the last 4 digits show)'],
        'open_text' => 'Names and sums of regular bills, every sum and day of income and costs, which paper it is and its last day, the date of a special day, the day and time of a task, and names and mobile numbers of people. They have to be read to remind you in time and to add up. A message holds no name, no sum and no paper.',
    ],
    'done' => ['ai_on' => 'AI may read this book now.', 'ai_off' => 'Turned off. Nothing of this book goes to AI any more.'],
    'audit' => ['ai_on' => 'AI was allowed to read the own book', 'ai_off' => 'AI was shut out of the own book'],
];
