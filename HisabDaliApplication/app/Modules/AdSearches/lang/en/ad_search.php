<?php

// M80.15 Kept searches of the ads: words in English. Added by hand (batch 24).

return [
    'title' => 'My searches',
    'intro' => 'Keep what you are looking for. We tell you when a new ad comes.',
    'button' => 'Tell me of new ones',
    'new' => 'Keep this search',
    'new_intro' => 'You get a notification in your account when a new ad like this comes.',
    'looks_for' => 'What you look for',
    'change_filters' => 'Change the filters',
    'name_help' => 'Only you see it.',
    'keep' => 'Keep it',
    'only_people' => 'You hear of ads that people post. Vehicles of showrooms stand in the list, but you are not told of them.',
    'ends_help' => 'A search you do not open for :days days ends by itself. We tell you before.',
    'empty' => 'You keep no search yet. In the list of ads, pick what you are looking for and press "Tell me of new ones".',
    'browse' => 'See ads',
    'count' => ':count kept, at most :max.',
    'fresh' => ':count new',
    'is_on' => 'On', 'is_off' => 'Off', 'ended' => 'Ended by itself',
    'last' => 'Found last:',
    'nothing_yet' => 'Nothing new since you kept it.',
    'ends_on' => 'Ends on :date unless you open it.',
    'ended_on' => 'Ended on :date because you had not opened it for long.',
    'see' => 'See the list', 'go_on' => 'Keep it on', 'turn_off' => 'Switch off', 'turn_on' => 'Switch on again', 'delete' => 'Delete', 'edit' => 'Change the name or how to hear',
    'fields' => ['name' => 'Name', 'how' => 'How to tell you', 'with_sms' => 'Send an SMS too'],
    'how' => ['now' => 'As soon as they come', 'daily' => 'Once a day, at :hour'],
    'sms_help' => 'At most :count a day. It costs you nothing.',
    'says' => ['between' => ':min to :max', 'from' => ':min or more', 'to' => 'up to :max', 'verified' => 'Verified sellers only'],
    'done' => [
        'kept' => 'The search is kept. We tell you when a new ad comes.', 'there' => 'You kept this search before. It is on.', 'changed' => 'Saved.',
        'on' => 'The search is on.', 'off' => 'The search is off. You hear nothing more of it.', 'goes_on' => 'The search stays on.', 'deleted' => 'The search is deleted.',
    ],
    'errors' => [
        'off' => 'Keeping searches is switched off at the moment.',
        'wide' => 'First pick a category or write what you are looking for. Then you can keep the search.',
        'many' => 'You can keep at most :max searches. Delete one and try again.',
        'category' => 'This category is not there any more. Delete the search and keep a new one.',
    ],
    'notice' => [
        'new' => [
            'one' => ['title' => 'A new ad for your search', 'body' => ':title (:name)'],
            'some' => ['title' => ':count new ads for your search', 'body' => ':name'],
            'many' => ['title' => ':count new ads for your searches', 'body' => 'New ads came for :searches of your searches.'],
        ],
        'ending' => [
            'one' => ['title' => 'Your search is about to end', 'body' => 'You have not opened ":name" for long. It ends in :days days unless you keep it on.'],
            'many' => ['title' => 'Your searches are about to end', 'body' => 'You have not opened :count searches for long. They end in :days days unless you keep them on.'],
        ],
    ],
    'sms' => ':count new ads for your search. See "My searches" at HisabDali.',
];
