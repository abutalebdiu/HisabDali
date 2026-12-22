<?php

// M80.07, M80.08 Looking at personal ads, reports, forbidden things and penalties. Added by hand (batch 20).
return [
    'title' => 'Personal ads',
    'no_end' => 'it is lifted',
    'wait' => ['days' => ':count d', 'hours' => ':count h', 'minutes' => ':count min', 'now' => 'just now'],
    'kinds' => ['low' => 'At the end of the list', 'hidden' => 'Ads hidden', 'banned' => 'Shut out of ads'],

    'admin' => [
        'intro' => 'Ads that were sent; the one that waits longest comes first. Goal: looked at within :hours hours. Drafts are not here.',
        'tabs' => ['review' => 'To check', 'marked' => 'Look first', 'fix' => 'Sent back', 'machine' => 'Went live by itself', 'held' => 'Hidden by reports', 'live' => 'Live', 'over' => 'Over', 'rejected' => 'Refused', 'all' => 'All'],
        'late_count' => ':count ads have waited for more than :hours hours.',
        'waits' => 'Waiting', 'late' => 'Late',
        'empty' => ['review' => 'Nothing to check right now.', 'other' => 'No ads here.'],
        'open_next' => 'Open the oldest one',
        'found' => 'What the machine found', 'found_none' => 'The machine found nothing special. Please look at the photos and words all the same.', 'other_ad' => 'See that ad',
        'range' => 'Things like this usually cost :low to :high, in the middle :middle (from :count ads).', 'range_none' => 'There are not enough ads yet to compare the price with.',
        'history' => 'Earlier decisions on this ad', 'machine' => 'The machine', 'nobody' => 'a deleted account',
        'what' => ['live' => 'made it live', 'fix' => 'sent it back to be changed', 'rejected' => 'refused it', 'down' => 'took it down'],
        'person_before' => 'Sent back or refused before', 'person_sums' => ':count ads went live before', 'person_page' => 'See everything of this person', 'since' => 'On HisabDali since :date', 'proved' => 'Number proved', 'not_proved' => 'Number not proved',
        'running' => 'Holds now: :kind, until :until', 'days_left' => 'Live until :date',
        'held' => 'Nobody sees this ad now because several people reported it. Please decide.', 'reports' => ':count people reported it', 'to_reports' => 'See the reports',
        'to_look' => 'The machine let this one through; nobody has looked at it yet.', 'looked' => 'Looked at it, it is fine',
        'own' => 'This is your own ad. Another admin decides on it.', 'view_only' => 'You may look, but not decide.',
    ],

    'form' => [
        'approve' => 'Make it live', 'approve_help' => 'Everybody sees it then, and the poster is told.',
        'fix' => 'Send it back to be changed', 'fix_help' => 'The poster can change it and send it again.',
        'refuse' => 'Refuse it', 'refuse_help' => 'It can never go live then.',
        'down' => 'Take it down', 'down_help' => 'The poster reads this reason. An ad that was taken down cannot go live again.',
        'reason' => 'Reason', 'words' => 'Anything else to say', 'words_help' => 'For example: there is a phone number in the second photo. Can stay empty.',
        'own_words' => 'The reason in your own words', 'own_words_help' => 'Can stay empty when you picked a reason above.',
    ],

    'ladder' => [
        'title' => 'The same ad again and again',
        'about' => 'Picking ":reason" starts this step for the person:',
        '1' => 'Step 1: all their ads stand at the end of the list for :time hours',
        '2' => 'Step 2: all their ads stand at the end of the list for :time days',
        '3' => 'Step 3: all their ads are hidden for :time days',
        '4' => 'Step 4: the person is shut out of ads for :time days',
        'sure' => 'Yes, I want to shut this person out of ads',
        'no_right' => 'You may not give this step. Ask somebody who may, or pick another reason.',
        'by_step' => 'Step :step', 'by_hand' => 'By hand',
    ],

    'flags' => [
        'word' => 'Look at this word: ":word"',
        'photo_other' => 'Exactly the same photo is in somebody else\'s ad (:number).', 'photo_other_like' => 'Nearly the same photo is in somebody else\'s ad (:number).', 'more' => 'There are :count more like that.',
        'same_title' => 'This person posted the same title a short while ago (:number).', 'same_title_like' => 'This person posted nearly the same title a short while ago (:number).',
        'same_photo' => 'This photo is in another ad of this person (:number).', 'same_photo_like' => 'Nearly the same photo is in another ad of this person (:number).',
        'price_low' => 'A very low price: things like this cost :middle in the middle, this is :percent% of it (from :count ads).', 'price_high' => 'A very high price: things like this cost :middle in the middle, this is :percent% of it (from :count ads).',
        'contact' => 'There seems to be a phone number or a link hidden in the words.', 'name' => 'There seems to be a phone number in the name.',
        'reports' => ':count people reported it before.',
    ],

    'done' => [
        'approved' => ':number is live.', 'sent_back' => ':number was sent back to be changed.', 'refused' => ':number was refused.', 'down' => ':number was taken down and the poster was told why.', 'looked' => ':number was looked at and stays live.',
        'next' => 'Here is the next one.', 'none_left' => 'Nothing else is waiting.',
        'fine' => ':number is fine and everybody sees it again. Those who reported it were told.', 'report_down' => ':number was taken down. Those who reported it were told.', 'report_person' => 'The decision on :number and on its poster is kept.',
        'hidden' => 'All ads of :name are hidden.', 'banned' => ':name is shut out of ads.', 'lifted' => 'It was lifted and the person was told.',
    ],

    'errors' => [
        'decided' => ':name has decided meanwhile. :number is now: :state.', 'moved_on' => ':number has moved on meanwhile. It is now: :state.',
        'changed' => 'The poster changed the ad and sent it again while you were looking. Please look at the new one.',
        'own' => 'You cannot decide on your own ad.', 'own_person' => 'You cannot decide about yourself.',
        'reason' => 'Pick a reason or write one.', 'reason_no_fix' => 'An ad cannot be sent back for this reason, only refused.', 'down_already' => 'It was taken down already.',
        'poster_banned' => 'The poster is shut out of ads now, so this cannot go live. Refuse it, or lift that first.',
        'ladder_reject' => 'Only a reason that refuses an ad can start the penalties.',
        'step_moved' => 'The step of this person has changed meanwhile. What happens now: :step. Look at it and press again.', 'step_right' => ':step. You may not give this step. Ask somebody who may, or pick another reason.', 'step_sure' => ':step. If you really want this, tick the box and press again.',
        'already' => 'This holds for the person already: :kind. Lift it first to change it.', 'not_running' => 'This does not hold any more.', 'certain' => 'Tick this box to shut somebody out.',
        'settled' => 'These reports were looked at already, by :name', 'gone_down' => 'There is nothing to take down now. Press "Nothing wrong" to close the reports, or decide about the person.',
        'own_report' => 'You cannot report your own ad.', 'gone' => 'This ad is not shown any more.', 'twice' => 'You reported this ad already.', 'many' => 'You sent :count reports today; that is the most for one day. Please try again tomorrow.',
        'report_reason' => 'Pick what is wrong.', 'report_note' => 'Write in a few words what is wrong.',
    ],

    'report' => [
        'link' => 'Report this ad', 'told' => 'You reported this ad. We are looking at it.', 'told_closed' => 'You reported this ad. We have looked at it.',
        'title' => 'Report an ad', 'intro' => 'Tell us what is wrong. The poster is not told who reported it.',
        'reason' => 'What is wrong?', 'note' => 'Anything else we should know', 'note_help' => 'Needed when you pick "Something else". If you gave somebody money, an OTP or a PIN, write that too.', 'send' => 'Send the report', 'back' => 'Back to the ad',
        'mine' => 'This is your own ad, so you cannot report it.', 'done_title' => 'Thank you, we will look at it', 'done_text' => 'Somebody usually looks within :hours hours. We tell you once that is done.', 'done_more' => 'See other ads',
        'money_lost' => 'If you lost money, tell the nearest police station, and call bKash or Nagad if you sent it that way.',
        'reasons' => ['fraud' => 'It looks like a fraud', 'wrong_category' => 'It is in the wrong category', 'forbidden' => 'A forbidden thing', 'sold' => 'It was sold already', 'same_again' => 'The same ad again and again', 'offensive' => 'Offensive words or photos', 'other' => 'Something else'],
        'results' => ['fine' => 'Nothing wrong', 'down' => 'Taken down or sent back', 'person' => 'Decided about the person as well'],
    ],

    'desk' => [
        'title' => 'Reported ads', 'intro' => 'Hidden ads first, then the one that waits longest. Goal: looked at within :hours hours. An ad hides by itself when :people different people report it.',
        'tabs' => ['open' => 'To look at', 'closed' => 'Looked at'], 'empty' => 'No reports.',
        'ad' => 'Ad', 'people' => 'People', 'why' => 'Reasons', 'first' => 'First report', 'last' => 'Looked at', 'result' => 'Decision', 'hidden' => 'Hidden now',
        'gone' => 'The ad is gone; the poster deleted it.', 'draft' => 'The poster took it back to change it, so it is a draft now. When it is sent again it comes to the queue, and the reports are named there.',
        'open_ad' => 'See the whole ad', 'who' => 'Who reported it', 'record' => ':told earlier reports looked at, nothing found in :wrong', 'record_none' => 'No earlier report of this person was looked at',
        'decide' => 'Decide', 'fine' => 'Nothing wrong, show it again', 'fine_help' => 'Everybody sees the ad again. These reports cannot hide it a second time.',
        'person' => 'Take it down and decide about the person too', 'person_help' => 'The ad goes off, and what you pick below holds for all ads of the person.',
        'closed' => 'All reports were looked at.',
    ],

    'person' => [
        'title' => 'People of the ads', 'intro' => 'People whose ads are hidden, stand last, or who are shut out. To find somebody, write a name, a whole mobile number or the number of an ad.',
        'tabs' => ['running' => 'Holds now', 'over' => 'Over'], 'search' => 'Name, mobile or number of an ad', 'found' => 'People found', 'found_none' => 'Nobody like that has posted an ad.', 'empty' => 'Nobody here.',
        'name' => 'Name', 'what' => 'What', 'from' => 'From', 'until' => 'Until', 'reason' => 'Reason', 'over' => ['lifted' => 'Lifted: :reason', 'ended' => 'Its time is over'],
        'sanctions' => 'Penalties', 'sanctions_none' => 'There never was one.', 'ads' => 'Ads sent', 'ads_none' => 'No ads were sent.', 'decisions' => 'Sent back, refused, taken down', 'decisions_none' => 'Nothing was ever sent back or refused.',
        'about' => 'Reports about ads of this person: :count', 'next_step' => 'The same ad again would now mean: :step', 'known' => 'A known good seller', 'known_help' => 'Where ads may go live by themselves, a faultless ad of this person does so at once.',
        'give' => 'Hide or shut out', 'kind' => 'What to do', 'kind_help' => ['hidden' => 'Nobody sees the ads of this person, but new ones can be sent', 'banned' => 'Nobody sees them, and there is no new ad, chat or price offer either'],
        'days' => 'How many days', 'days_help' => '1 to 3650. Empty: until it is lifted.', 'why' => 'Reason (the person reads it)', 'certain' => 'To shut somebody out, tick this: I have thought about it',
        'lift' => 'Lift it', 'lift_reason' => 'Why it is lifted', 'own' => 'This is your own account.',
    ],

    'mine' => [
        'banned' => 'You cannot post ads now, and nobody sees your earlier ones.', 'hidden' => 'All your ads are hidden now; nobody sees them.', 'low' => 'Your ads stand at the end of the list now.',
        'until' => 'Until :until', 'reason' => 'Reason: :reason', 'object' => 'Write to us if you think this is wrong', 'read_rules' => 'Read the rules for ads',
        'held' => 'Several people reported this ad, so nobody sees it until we have looked. You need not do anything.',
        'todo' => 'What to do: :todo',
    ],

    'forbidden' => [
        'title' => 'What cannot be advertised', 'intro' => 'We take no ads for these, and take down the ones we find.', 'words' => 'An ad with these words is not taken in either:', 'check' => 'These are allowed, but we look closely. If a licence is needed, you must have it:',
        'ladder' => 'Posting the same ad again and again', 'ladder_steps' => ['1st time: your ads stand at the end of the list for :low_hours hours', '2nd time: at the end of the list for :low_days days', '3rd time: all your ads are hidden for :hide_days days', '4th time: no ads for :ban_days days'],
    ],

    'notice' => [
        'live' => ['title' => 'Your ad is live', 'body' => 'Everybody sees ad :number now. It stays until :date.'],
        'fix' => ['title' => 'Your ad needs a small change', 'body' => 'Ad :number, reason: :reason. :todo'],
        'rejected' => ['title' => 'Your ad was not accepted', 'body' => 'Ad :number, reason: :reason. :todo'],
        'down' => ['title' => 'Your ad was taken down', 'body' => 'Ad :number, reason: :reason. :todo'],
        'held' => ['title' => 'We are looking at your ad again', 'body' => 'Ad :number is hidden now because several people reported it. We tell you once we have looked.'],
        'held_admin' => ['title' => 'Reports have hidden an ad', 'body' => 'Ad :number needs a decision.'],
        'shown_again' => ['title' => 'Your ad is shown again', 'body' => 'We have looked at ad :number and all is well.'],
        'looked' => ['title' => 'We looked at your report', 'body' => 'We have looked at what you told us about ad :number. Thank you for telling us.'],
        'low' => ['title' => 'Your ads stand at the end of the list', 'body' => 'Until :until. Reason: :reason'],
        'hidden' => ['title' => 'All your ads are hidden', 'body' => 'Until :until. Reason: :reason'],
        'banned' => ['title' => 'You cannot post ads for now', 'body' => 'Until :until. Reason: :reason'],
        'lifted' => ['title' => 'Your ads are free again', 'body' => 'Your ads go on as before.'],
    ],

    'sms' => [
        'live' => 'HisabDali: your ad :number is live and stays until :date.',
        'fix' => 'HisabDali: ad :number needs a change. Reason: :reason. See "My ads".',
        'off' => 'HisabDali: ad :number was not accepted. Reason: :reason.',
    ],

    'audit' => [
        'approved' => 'Ad :number was made live', 'by_itself' => 'Ad :number went live by itself', 'fix' => 'Ad :number was sent back to be changed', 'rejected' => 'Ad :number was refused', 'down' => 'Ad :number was taken down',
        'looked' => 'Ad :number that went live by itself was looked at', 'reported' => 'Ad :number was reported', 'held' => 'Reports have hidden ad :number', 'shown_again' => 'Ad :number is shown again', 'settled' => 'The reports about ad :number were looked at: :result',
        'low' => 'Ads of :name stand at the end of the list', 'hidden' => 'All ads of :name are hidden', 'banned' => ':name is shut out of ads', 'lifted' => 'What held for the ads of :name was lifted',
    ],
];
