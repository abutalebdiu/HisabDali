<?php

// M73.03 SMS to guardians: labels in English. Added by hand (batch 43).

return [
    'title' => 'SMS to guardians',
    'intro' => 'Tell guardians kindly what is owed, and that their money has come. No name of a student goes out, only class and roll.',
    'intro_coaching' => 'Tell guardians kindly what is owed, and that their money has come. No name of a student goes out, only batch and roll or the number of the student.',
    'balance' => 'You have :n SMS left.', 'buy' => 'Buy SMS', 'closed' => 'No SMS go at night. Send them between :from AM and :until PM.',
    'nav' => ['dues' => 'Fees owed', 'without' => 'Who gets no SMS', 'settings' => 'How it goes', 'went' => 'Sent before'],
    'group' => ['label' => 'Of whom', 'all' => 'Everybody', 'show' => 'Show'],
    'dues' => [
        'none' => 'Nobody owes fees now.', 'since' => 'Owed since :date', 'more' => 'The first :shown of :n are here. The others come when these are sent, or choose a class or batch above.',
        'off' => 'SMS on dues are off now. To switch them on, tick the box under "How it goes" below.', 'hidden' => 'To see who owes what you need the permission to view students and fees.', 'look' => 'Look first', 'nobody' => 'There is nobody to send to now.',
        'some_without' => 'For :n of the children there is no consent for SMS; the SMS does not speak of them.',
        'blocks' => ['not_agreed' => 'No consent for SMS', 'no_mobile' => 'No mobile, or SMS off', 'told' => 'Sent once today'],
    ],
    'look' => ['title' => 'Look before you send', 'example' => 'The first one reads', 'cost' => ':segments SMS for :count people. You have :balance left.', 'whom' => 'Who gets it', 'send' => 'Yes, send', 'back' => 'Go back'],
    'without' => [
        'title' => 'Who gets no SMS', 'count' => ':n students in all', 'none' => 'Every guardian agreed to SMS and has a mobile.', 'help' => 'SMS go only after a separate yes to SMS on the paper of consent. It can be printed from the page of the student.', 'more' => 'The first :shown are shown.',
        'why' => ['not_agreed' => 'No consent for SMS', 'no_mobile' => 'No mobile, or SMS off'],
    ],
    'settings' => [
        'title' => 'How it goes', 'cost' => 'Every SMS is taken from the SMS the institution bought, so everything is off at the start.',
        'dues' => 'SMS on dues can be sent', 'dues_help' => 'You see to whom and how many SMS it takes before anything goes.',
        'monthly' => 'Once a month by itself', 'monthly_help' => 'On the day below, to whoever owes fees and agreed to SMS. Not again in a month in which somebody had one already.',
        'day' => 'On which day of the month (1 to 28)', 'receipt' => 'An SMS with every receipt', 'receipt_help' => 'It goes by itself once the money is written, only for money of today or yesterday. For money taken at night it goes the next morning.',
        'words' => 'Your own words at the end (may stay empty)', 'words_help' => 'For example: the office is open from 9 AM to 2 PM. No words that press and no names. A longer text takes more SMS.',
        'example' => 'An SMS on dues reads (it takes :n SMS for one person)',
    ],
    'went' => ['title' => 'Sent before', 'none' => 'No SMS has gone yet.', 'dues' => 'Dues', 'receipt' => 'Receipts', 'absent' => 'Not in a lesson', 'line' => ':date: :kind, to :n people', 'all' => 'See all SMS'],
    'fields' => ['again' => 'Once more', 'places' => 'Places', 'remind' => 'By itself', 'pick' => 'To whom', 'day' => 'Day', 'words' => 'Your own words', 'dues' => 'SMS on dues', 'monthly' => 'Once a month', 'receipt' => 'SMS of receipts', 'absent' => 'SMS on lessons missed', 'absent_self' => 'SMS on lessons missed by itself'],
    // What goes out. No name of a child or a guardian, nothing that presses.
    'text' => [
        'dues' => ':business: :who. Fees of Tk :sum are owed up to :until. Please pay when it suits you. If you have paid, thank you.',
        'receipt' => ':business: :who. We received Tk :sum in fees (:date), receipt :number. Thank you.',
        'more' => 'and :n more', 'somebody' => ['school' => 'Class 5, roll 12', 'coaching' => 'Student no. 12'],
        // Batch 44 (M75.04): a tutor's words, on the fee date and when he sends it himself. No number and no name of the child.
        'tutor' => ['dues' => ':business: :whose :month Tk :sum. Please give it when it suits you.', 'child' => 'the fee for your child\'s lessons', 'self' => 'the fee for your lessons', 'month' => 'for :month,', 'until' => 'up to :month,'],
    ],
    'receipt' => [
        'title' => 'SMS of the receipt', 'sent' => 'An SMS went to the guardian on :date.', 'sending' => 'The SMS is on its way.', 'failed' => 'An SMS was sent but did not arrive.', 'cost' => 'It takes :segments SMS. You have :balance left.', 'send' => 'Send SMS',
        'later' => 'It is night, so the SMS has not gone. It goes by itself in the morning.', 'not_agreed' => 'The guardian has not agreed to SMS, so none has gone.', 'no_mobile' => 'The guardian has no mobile or wants no SMS, so none has gone.', 'told' => 'It was tried once today. You can send it again tomorrow.', 'off' => 'SMS of receipts are off.', 'open' => 'Switch on',
    ],
    'student' => ['title' => 'SMS that went to the guardian', 'none' => 'No SMS has gone yet.'],
    'states' => ['sending' => 'On its way', 'sent' => 'Sent', 'failed' => 'Did not arrive'],
    'sms_empty' => ['title' => 'The SMS of the institution are used up', 'body' => 'No SMS go to guardians now. They go again when you buy SMS.'],
    'done' => ['sent' => 'SMS went to :sent people.', 'failed' => 'It did not go to :failed people.', 'settings' => 'Saved.'],
    'errors' => [
        'absent_off' => 'SMS on lessons missed are off. Switch them on on the page "SMS to guardians".', 'absent_old' => 'An SMS can only be sent for a lesson of today or yesterday.',
        'off' => 'SMS on dues are off. Switch them on in the box below first.', 'hours' => 'SMS can be sent between :from AM and :until PM.', 'nobody' => 'None of those you chose can get an SMS now.', 'balance' => 'There are not enough SMS. Buy SMS first.',
        'words' => 'An SMS on dues cannot speak of exams or of striking a name off. Write the hours of the office or how to reach it.',
        'receipt_off' => 'SMS of receipts are off.', 'receipt_undone' => 'This receipt was taken back, so no SMS goes.', 'receipt_told' => 'The SMS of this receipt has gone already, or was tried once today.', 'receipt_not_agreed' => 'The guardian has not agreed to SMS.', 'receipt_no_mobile' => 'The guardian has no mobile or wants no SMS.',
    ],
    'hidden' => 'About fees of a student; you may not see it',
    'hidden_absent' => 'About the attendance of a student; you may not see it',
    'audit' => ['settings' => ':count settings of SMS to guardians changed', 'sms_dues' => 'SMS on dues sent to :n guardians', 'sms_receipt' => 'SMS of a receipt sent to :n guardians', 'sms_absent' => 'SMS on lessons missed sent to the guardians of :n'],

    // Batch 44 (M75): a private tutor says some things in his own words (Houses::say).
    'tutor' => [
        'intro' => 'When you are shy to ask for your fee, an SMS says it for you in gentle words. No name and no number of the student stands in it.',
        'nav' => ['dues' => 'Fees owed'],
        'dues' => ['none' => 'Nobody owes a fee now.', 'hidden' => 'To see who owes how much you need permission to see students and fees.'],
        'settings' => ['cost' => 'Every SMS is taken from the SMS you bought. So everything is off at the start.', 'dues' => 'SMS on the fee can be sent', 'receipt_help' => 'It goes by itself once the money is written, only for money of today or yesterday. For money taken at night it goes the next morning.',
            'words_help' => 'For example: same bKash number as before. Do not write anybody\'s name. Longer text takes more SMS.', 'example' => 'An SMS on the fee looks like this (:n SMS for one person)',
            'remind' => 'By itself on the fee date', 'remind_help' => 'Never before the date. Never more than twice for a month. Not any more once it is paid. Only to those who agreed to SMS.',
            'again' => 'Once more when it is still owed', 'again_0' => 'No, only once', 'again_n' => 'After :n days', 'places' => 'For which places', 'due' => 'Fee date: :due', 'no_places' => 'No place is written yet.'],
        'text' => ['receipt' => ':business: we received the fee of Tk :sum (:date), receipt :number. Thank you.'],
        'fields' => ['dues' => 'SMS on the fee', 'words' => 'Your own words at the end'],
        'went' => ['dues' => 'About the fee'],
        'errors' => ['off' => 'SMS on the fee are off. Tick the box below to switch them on first.'],
        'sms_empty' => ['title' => 'Your SMS are used up'],
    ],
];
