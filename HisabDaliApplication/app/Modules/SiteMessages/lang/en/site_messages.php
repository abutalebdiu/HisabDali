<?php

// Messages and wishes for a service from the website, and the admin's pages of them. Added by hand (batch 20).
return [
    'title' => 'Messages from the website',
    'intro' => 'Everything people send from the contact page and the service pages comes here. Call back within :hours hours, then write down what happened. A closed message is deleted after :months months.',
    'tabs' => ['open' => 'Open', 'late' => 'Late', 'mine' => 'With me', 'done' => 'Done', 'spam' => 'Junk'],
    'kinds' => ['contact' => 'Contact', 'service' => 'Service request'],
    'states' => ['new' => 'New', 'working' => 'In progress', 'done' => 'Done', 'spam' => 'Junk'],
    'kind' => 'Kind', 'all_kinds' => 'All kinds', 'search' => 'Number, name, subject or the whole mobile', 'empty' => 'No messages here.',
    'number' => 'Number', 'subject' => 'Subject', 'person' => 'From', 'state' => 'State', 'came' => 'Received', 'taker' => 'Taken by', 'late' => 'Late',
    'done_so_far' => 'What was done', 'nothing_yet' => 'Nobody has taken it yet.',
    'show_number' => 'Show the whole number', 'number_help' => 'Who looked and when is written down.',
    'guest' => 'Sent without an account', 'has_account' => 'Sent while logged in', 'unproved' => 'The number was not checked with a code',
    'others' => 'More from the same number',
    'note' => 'What happened', 'note_help' => 'For example: we talked, a technician goes tomorrow. Needed to close it or to call it junk. The sender does not see this.',
    'do' => ['take' => 'I am on it', 'note' => 'Write it down', 'done' => 'Done', 'spam' => 'Junk', 'reopen' => 'Open again'],
    'saved' => 'Written down for :number.',
    'service_note' => 'Service booking (M81) is not built yet, so nobody is sent by itself. Call and say whether you can find somebody.',
    'sample' => 'sample',

    'facts' => ['service' => 'Service', 'option' => 'Option', 'quantity' => 'How many', 'provider' => 'Chosen provider', 'district' => 'District', 'area' => 'Upazila or thana', 'address' => 'Address', 'date' => 'Date', 'slot' => 'Time', 'payment' => 'Pays after the work by'],

    'ask' => [
        'title' => 'Tell us which job you need done',
        'intro' => 'Choosing a provider and booking is still being built. For now, write what you need. We will call you and say whether somebody is available in your area. This costs nothing.',
        'fields' => ['kind' => 'Kind of work', 'need' => 'What needs doing', 'district' => 'District', 'area' => 'Upazila or thana', 'date' => 'Best day', 'slot' => 'Best time', 'name' => 'Your name', 'mobile' => 'Mobile number'],
        'need_help' => 'For example: a 1.5 ton AC does not cool, the gas needs checking.',
        'send' => 'Send',
    ],
    'book_note' => 'The providers and prices on this page are samples, not real people. Your request comes to HisabDali, and we will call you and say whether somebody is available.',

    'request' => [
        'number' => 'Request number',
        'states' => [
            'new' => 'HisabDali has your request. We will call within :hours hours.', 'working' => 'We are working on your request.',
            'done' => 'This request is finished.', 'spam' => 'This request was closed.',
        ],
        'honest' => 'This is not a fixed booking yet. Whether somebody comes, when and for how much is agreed on the phone.',
        'change' => 'To change or cancel it, send us this number:',
        'sent' => 'We have your request.',
    ],
    'contact_sent' => 'We have your message, number :number. We will answer by calling your mobile.',
    'sample_vehicle' => 'This is a sample vehicle, so what you wrote was not sent anywhere.',

    'errors' => [
        'many' => ':count messages came from this number today. Please write again tomorrow.',
        'state' => 'The state of this message has changed meanwhile. Please look at the page again.',
        'note' => 'Write in one line what happened.',
    ],
    'notice' => ['contact_title' => 'New message from the website', 'service_title' => 'New service request', 'body' => ':number has come in. Please look and answer.'],
    'audit' => ['working' => 'Work on website message :number', 'done' => 'Website message :number done', 'spam' => 'Website message :number closed as junk', 'number' => 'The whole mobile of website message :number was shown'],
];
