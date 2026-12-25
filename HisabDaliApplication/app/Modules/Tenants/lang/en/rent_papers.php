<?php

// M55.01 Papers of a tenant: words in English. Added by hand (batch 33).

return [
    'title' => 'Papers of the tenant',
    'of' => ':name: papers',
    'help' => 'All of this is optional: keep only what you need. Everything is kept encrypted, and it is written down who looked at a whole number or a picture, and when.',
    'nothing' => 'No papers are kept. That is fine.',
    'something' => 'Papers are kept.',
    'write' => 'Keep papers',
    'open' => 'See the papers',
    'fields' => ['nid' => 'NID number', 'photo' => 'Picture of the person', 'nid_front' => 'Front of the NID', 'nid_back' => 'Back of the NID', 'emergency_name' => 'Name', 'emergency_relation' => 'Relation', 'emergency_mobile' => 'Mobile', 'papers_days' => 'Days after leaving until the papers come on this list'],
    'nid_help' => '10, 13 or 17 digits.',
    'keep' => 'A number is kept. Write a new one to change it, or leave this empty.',
    'remove_number' => 'Remove the number that is kept',
    'pictures' => 'Pictures',
    'pictures_help' => 'JPG, PNG or WebP. They can be seen from this page only.',
    'look' => 'See the picture',
    'drop' => 'Remove this picture',
    'emergency' => 'Who to tell in an emergency',
    'whole' => 'Show the whole number',
    'whole_help' => 'It is written down who looked and when.',
    'clear' => 'Remove all papers',
    'clear_help' => 'NID number, all pictures and the emergency contact go for good. Name, mobile and the days here stay.',
    'yes' => 'Yes, remove them for good',
    'old' => [
        'title' => 'Left, but the papers are still here',
        'help' => 'These tenants left more than :n days ago, and their NID or pictures are still kept. Remove them if you do not need them. Nothing is removed by itself.',
        'none' => 'There are no such papers.',
        'told' => 'Papers of :n tenants who left are still kept.',
    ],
    'done' => ['saved' => 'The papers are saved.', 'removed' => 'The papers are removed.', 'days' => 'From now on they come on the list :n days after leaving.'],
    'errors' => ['nid' => 'An NID number has :lengths digits. Please look again.', 'photo' => 'This picture could not be opened. Please choose another one.', 'yes' => 'Tick "Yes" first if you want to remove them.'],
    'audit' => ['saved' => 'Papers of a tenant were kept or changed', 'seen' => 'Papers of a tenant were looked at', 'removed' => 'Papers of a tenant were removed for good'],
];
