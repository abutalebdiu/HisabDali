<?php

// M69.03 Number and picture of a guest's identity paper: the gate for admins, and the paper of one guest in the panel. By hand (batch 41).

return [
    'title' => 'Identity papers of hotel guests',
    'intro' => 'Here it is decided whether hotels and guest houses may keep the number and picture of a guest\'s identity paper. It is shut for everybody at the start. To open it the opinion of a lawyer has to be written down. Also when it is open, number and pictures are encrypted, seen only with a permission of its own, and go by themselves when the days are over.',
    'sources' => 'Ask the lawyer: what the Personal Data Protection Ordinance 2025 (changed by Ordinance 23 of 2026) asks of a hotel that keeps identity papers, for how many days they may be kept, whether pictures may be kept, and what the guest has to be told.',
    'now' => 'Now',
    'state' => ['open' => 'Open', 'shut' => 'Shut'],
    'none' => 'No opinion of a lawyer is written down. So no hotel can keep a number or picture, only which paper was looked at.',
    'kept' => 'Papers of :n guests are kept now, all hotels together.',
    'form' => 'Write the opinion down and open',
    'form_new' => 'Write a new opinion (in place of this one)',
    'button' => 'Write it and open',
    'history' => 'All opinions so far',
    'fields' => ['lawyer' => 'Name of the lawyer', 'opinion_on' => 'Day of the opinion', 'words' => 'What it says, in your own words', 'keep_days' => 'Days after leaving until a paper is deleted', 'pictures' => 'Pictures of papers may be kept too', 'reason' => 'Why it is shut',
        'kind' => 'Which paper', 'number' => 'Number of the paper', 'valid_until' => 'Valid until', 'visa' => 'Kind of visa and its last day', 'front' => 'Picture of the front', 'back' => 'Picture of the back'],
    'help' => ['words' => 'Write no name of a guest and no number of a paper.', 'keep_days' => 'As many as the lawyer said. We propose no number. For papers that are kept already the shorter time counts.', 'pictures' => 'Without the tick only the number can be kept.'],
    'shut' => ['title' => 'Shut it', 'button' => 'Shut it now', 'help' => 'No new number or picture can be written then, and the ones before are not shown. Papers that are kept are deleted on their day.'],
    'row' => ['on' => 'opinion of :day', 'keep' => 'A paper is deleted :n days after leaving.', 'pictures' => 'Pictures may be kept.', 'no_pictures' => 'Pictures may not be kept.', 'opened' => ':time, opened by :who', 'was_shut' => ':time, shut by :who: :why', 'somebody' => 'an admin'],
    'replaced' => 'A new opinion was written',
    'done' => ['opened' => 'The opinion is written down and it is open.', 'shut' => 'It is shut.', 'saved' => 'The paper is kept.', 'removed' => 'The paper is deleted.'],
    'closed' => 'For now only which paper you looked at can be written. A lawyer is still checking the terms for keeping a number or picture, so they are not taken.',
    'paper' => [
        'title' => 'Identity paper of a guest', 'back' => 'Back to the booking', 'of' => ':name: identity paper',
        'help' => 'Write only what is needed. Number and pictures are encrypted and are deleted by themselves :n days after leaving.',
        'kept' => 'Paper is kept', 'none' => 'No paper is kept', 'write' => 'Write the paper', 'open' => 'Look at the paper', 'last' => 'number ends in :n', 'goes' => 'is deleted on :day', 'goes_later' => 'is deleted :n days after leaving',
        'whole' => 'Show the whole number', 'whole_help' => 'Who looked and when is written down.', 'look' => 'Look at the picture', 'keep' => 'A number is kept. Write only to change it.', 'pictures' => 'Pictures of the paper', 'pictures_help' => 'Not needed. A picture is made smaller and kept encrypted.', 'foreign' => 'For a foreign guest', 'drop' => 'Take this picture away',
        'clear' => 'Delete this paper', 'clear_help' => 'Number and pictures go for good. What the guest book says stays.', 'yes' => 'Yes, delete it', 'hidden' => 'You may not look at the number that is kept. A new one takes its place.',
    ],
    'kinds' => ['nid' => 'National identity card (NID)', 'passport' => 'Passport', 'birth' => 'Birth registration', 'licence' => 'Driving licence', 'other' => 'Another paper'],
    'errors' => ['needed' => '":field" has to be written. Without it nothing is opened.', 'future' => 'The day of the opinion cannot be in the future.', 'days' => 'The number of days is not right.', 'reason' => 'Write a few words why it is shut.', 'not_you' => 'You may not do this.',
        'shut' => 'Number and picture of an identity paper cannot be kept now. This opens when a lawyer has checked it. Nothing was kept.', 'no_pictures' => 'Pictures may not be kept yet. Write only the number. Nothing was kept.', 'photo' => 'The picture could not be read. Take another one.', 'number' => 'Look at the number again: 6 to 25 characters, only English letters and digits.', 'nid' => 'An NID number has 10, 13 or 17 digits.', 'own_page' => 'Number and picture of a paper are not written here but on the page "Write the paper" of the guest, after the check-in. Nothing was kept.', 'empty' => 'Write the number.', 'yes' => 'Tick the box to delete it.'],
    'audit' => ['opened' => 'Keeping identity papers of hotel guests was opened with a legal opinion', 'shut' => 'Keeping identity papers of hotel guests was shut', 'saved' => 'The identity paper of a guest was written', 'seen' => 'The identity paper of a guest was looked at', 'listed' => 'The list of guests was taken with numbers', 'removed' => 'The identity paper of a guest was deleted'],
];
