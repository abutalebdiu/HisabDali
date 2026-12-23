<?php

// M80.13 The verified mark. Added by hand (batch 22).
return [
    'title' => 'Identity checks',
    'mark' => ['word' => 'Verified', 'means' => 'HisabDali compared the NID and the face of the owner of this account. It is no guarantee for the goods or the deal.'],

    'states' => ['waiting' => 'To be looked at', 'verified' => 'Verified', 'refused' => 'Refused', 'ended' => 'Mark ended'],
    'reasons' => [
        'unreadable' => 'The pictures cannot be read', 'other_person' => 'The person on the NID and in the picture are not the same', 'differs' => 'The name, number or birth date typed is not what the NID says', 'other' => 'Another reason',
        'misused' => 'The mark was used to cheat people', 'sold' => 'The account is in the hands of somebody else',
        'nid_used' => 'Another account is verified with this NID already', 'taken_back' => 'Taken back by the person', 'deleted' => 'Account deleted',
    ],
    'papers' => ['front' => 'Front of the NID', 'back' => 'Back of the NID', 'selfie' => 'Your face with the NID in your hand'],
    'fields' => ['name' => 'Full name', 'nid' => 'NID number', 'birth_date' => 'Date of birth', 'agree' => 'I have read this and agree that my NID and pictures are used for it', 'reason' => 'Reason', 'note' => 'More words'],

    'link' => [
        'title' => 'Verified mark',
        'none' => 'Get it', 'waiting' => 'Being looked at', 'verified' => 'You have it', 'refused' => 'Send again', 'ended' => 'Get it again',
    ],

    'page' => [
        'intro' => 'Once we have compared your NID and your face, the word "Verified" stands beside your name. Buyers trust you more, and your new ads stand a little higher in the list. It costs nothing.',
        'intro_no_lift' => 'Once we have compared your NID and your face, the word "Verified" stands beside your name. Buyers trust you more. It costs nothing.',
        'waiting_title' => 'We are looking at your papers', 'waiting' => 'Received on :date, number :number. We try to answer within :hours hours. Last four digits of the NID: :last4.',
        'verified_title' => 'You are verified', 'verified' => 'Since :date this mark stands beside your name, your ads and your shop: ', 'pictures_go' => 'The pictures and the date of birth you sent will be deleted on :date.', 'pictures_gone' => 'The pictures and the date of birth you sent are deleted. Your name and number are kept locked.',
        'refused_title' => 'We could not give the mark this time', 'ended_title' => 'You do not have the mark now', 'why' => 'Reason: :why.', 'all_goes' => 'What you sent will be deleted on :date.',
        'nid_used' => 'If the NID is yours, sign in to your earlier account: the mark is there. If you no longer have that account, or somebody else used your NID, tell us.', 'contact' => 'Tell us',
        'help' => [
            'unreadable' => 'Take the picture in good light, with the whole card straight in front of you. The writing must be readable.',
            'other_person' => 'The picture of your face must be a new one, with your face and the NID both clear in the same picture.',
            'differs' => 'Type everything exactly as it stands on the NID.',
        ],
        'form' => 'What we need', 'name_help' => 'As on the NID, in Bangla or English.', 'nid_help' => '10, 13 or 17 digits. Bangla digits are fine.',
        'pictures' => 'Three pictures', 'pictures_help' => 'JPG, PNG or WEBP, up to :mb MB each. A picture from your phone is fine. All four corners of the card must be seen.', 'again' => 'If something has to be corrected, give the number and the pictures again: we do not keep them half way.',
        'keep_title' => 'What happens to your NID and pictures',
        'keep' => [
            'What is kept: name, NID number, date of birth and the three pictures. All of it is locked (encrypted).',
            'Who sees it: only people at HisabDali whose work is checking. Who looked and when is written down. The NID number is never written out in full to anybody.',
            'What others see: only the mark "Verified". Never the NID, the date of birth or the pictures.',
            'How long: once you are verified, the pictures and the date of birth are deleted after :verified days. Name and number stay as long as you have the mark, so that nobody else gets one with the same NID. If it is refused, everything is deleted after :refused days.',
            'You can give the mark back at any time. Everything is deleted at once then.',
        ],
        'send' => 'Send for checking',
        'take_back_waiting' => 'Take it back', 'take_back_verified' => 'Give the mark back', 'take_back_sure' => 'Everything you sent is deleted right now, and the mark goes. To get it again you have to send everything again.', 'take_back_yes' => 'Yes, delete it',
        'changes' => 'The mark stays when you change the name or mobile number of your account. HisabDali sees the change, though, and may ask you to be checked again.',
        'prove' => 'First prove your mobile number',
    ],

    'errors' => [
        'off' => 'We are not taking new checks right now. Please look again later.', 'already' => 'Your papers are with us already.', 'mobile' => 'First prove the mobile number of your account with a code.',
        'tries' => 'You can send at most :count times in 30 days. You can send again from :date.',
        'too_young' => 'You must be at least :age years old.', 'nid' => 'An NID number has :lengths digits. Please look at the card and type it again.', 'nid_year' => 'An NID number of 17 digits begins with the year of birth. Please compare the number and the date of birth.',
        'agree' => 'To send it, read the words below and tick the box.', 'same_picture' => 'The same picture was given twice. Please give different ones.',
        'picture' => ':paper: the picture could not be opened. Please take it again.', 'small' => ':paper: the picture is too small to be read. Please give a bigger one.', 'missing' => ':paper: please give a picture.',
        'none' => 'There is nothing to take back.',
        'self' => 'You cannot decide on your own check. Another admin will look at it.', 'state' => 'This cannot be done any more. It is now: :state.', 'papers' => 'The three pictures are not there, so the mark cannot be given.',
        'nid_differs' => 'The number you read on the picture is not the one the person typed. Look again. If they really differ, refuse it for that reason.',
        'nid_used_admin' => 'Another account has the mark with this NID. Look at that one first.', 'same_person' => 'Compare the faces, then tick the box.', 'note' => 'With "another reason", please write the reason.',
    ],

    'done' => [
        'sent' => 'Received. We will tell you when we have looked at it.', 'taken_back' => 'Everything you sent is deleted.',
        'verified' => 'The mark is given, and the person was told.', 'refused' => 'Refused. The person was told why.', 'ended' => 'The mark is taken away. The person was told why.',
    ],

    'admin' => [
        'intro' => 'Compare the pictures with what was typed. Whoever sent first comes first. Every look is written down.',
        'tabs' => ['changed' => 'Name or number changed since', 'nid_used' => 'NID of another account'],
        'search' => 'Number, name of the account or last digits of the mobile', 'empty' => 'Nothing here.', 'off' => 'New checks are not taken at the moment.', 'settings' => 'Settings',
        'columns' => ['who' => 'Account', 'nid' => 'NID', 'sent' => 'Sent', 'state' => 'State'], 'late' => 'Late',
        'account' => 'Name of the account', 'mobile' => 'Mobile', 'as_nid' => 'Name on the NID (typed by the person)', 'sent' => 'Sent', 'decided' => 'Decided', 'ended' => 'Ended', 'by' => ':name, :time', 'why' => 'Reason',
        'gone' => 'Name, number, date of birth and pictures are deleted. Only the state and the dates are left.', 'pictures_gone' => 'The pictures are deleted.', 'purge' => 'Pictures go on :date', 'purge_all' => 'Everything goes on :date',
        'changed_name' => 'The name of the account changed after this was sent. It was: :name', 'changed_mobile' => 'The mobile number changed after this was sent. Its last four digits were: :last4',
        'same' => 'The same NID also stands here', 'before' => 'Earlier tries of this person', 'pictures' => 'Pictures', 'open_big' => 'Open it big',
        'look' => ['Is the card in the pictures the same as the one in the hand?', 'Is it the face of the same person?', 'Do name and date of birth match what the pictures say?', 'Is the card cut, scratched or covered by another picture?'],
        'verify' => 'Give the mark', 'nid_type' => 'Type the NID number you read on the picture', 'nid_type_help' => 'The mark is only given when it is the number the person typed. The whole number is shown nowhere.', 'same_person' => 'I compared the face, the name and the date of birth',
        'refuse' => 'Refuse', 'end' => 'Take the mark away', 'note_help' => 'The person reads this.', 'self' => 'This is your own. Another admin will look at it.',
    ],

    'settings' => [
        'title' => 'Settings of identity checks', 'intro' => 'Days count from new decisions on. A date somebody was told does not move.', 'lift' => 'How much higher they stand in the list is with the settings of ads', 'only' => 'Only a super admin can change this.', 'saved' => 'Settings saved.', 'start' => 'Starts at :value.',
        'fields' => ['open' => 'New checks are taken', 'tries' => 'How often one person can send in 30 days', 'answer_hours' => 'Answer within so many hours', 'keep_verified_days' => 'Delete the pictures so many days after a yes', 'keep_refused_days' => 'Delete everything so many days after a no or the end'],
    ],

    'notice' => [
        'person' => [
            'verified' => ['title' => 'You are verified now', 'body' => 'The mark "Verified" stands beside your name and your ads.'],
            'refused' => ['title' => 'Your identity could not be verified', 'body' => 'Reason: :why.:note You can correct it and send again.'],
            'ended' => ['title' => 'Your verified mark was taken away', 'body' => 'Reason: :why.:note'],
        ],
        'support' => [
            'sent' => ['title' => 'New identity check :number', 'body' => 'Somebody sent an NID and pictures. Please compare them.'],
            'nid_used' => ['title' => 'The same NID again: :number', 'body' => 'Another account tried with an NID that is verified already. It was refused by itself; please have a look.'],
        ],
    ],

    'audit' => [
        'sent' => 'Sent for an identity check: :number', 'nid_used' => 'Tried with the NID of another account: :number', 'taken_back' => 'Identity check taken back by the person: :number', 'cleaned' => 'Deleted when its time was over: :number',
        'viewed' => 'Identity check opened: :number', 'paper_viewed' => 'Picture of an identity check opened: :number, :paper', 'verified' => 'Verified mark given: :number', 'refused' => 'Identity check refused: :number', 'ended' => 'Verified mark taken away: :number',
        'settings' => 'Settings of identity checks changed: :count',
    ],
];
