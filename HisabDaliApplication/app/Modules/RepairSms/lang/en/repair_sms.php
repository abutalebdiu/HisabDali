<?php

// M63.03 Telling customers that their thing is repaired. Added by hand (batch 38).
return [
    'title' => 'Whom to tell',
    'intro' => 'Customers whose things are ready. Call or send a message, then press "Told".',
    'nav' => ['index' => 'List of today', 'settings' => 'SMS and words'],
    'kinds' => ['ready' => 'Ready', 'failed' => 'Not repaired'],
    'days' => ':n days', 'since_today' => 'Ready since today',
    'no_due' => 'none',
    'text' => '{business}: your {thing} (ticket {ticket}) is ready. Please come and collect it.',
    'text_failed' => '{business}: please come and collect your {thing} (ticket {ticket}).',
    'words' => ['name' => 'name of the customer', 'business' => 'name of the shop', 'ticket' => 'ticket number', 'thing' => 'what it is and its model', 'due' => 'money due'],
    'list' => [
        'none' => 'There is nobody to tell now. When a thing is ready the customer comes into this list.',
        'more' => 'There are more. They come when these are done.',
        'ticket' => 'Ticket :n', 'due' => ':sum due',
        'call' => 'Call', 'own_sms' => 'SMS from your own phone', 'text' => 'Press and hold this text to copy it', 'told' => 'Told', 'left' => 'No need',
        'by_itself' => 'The SMS goes by itself', 'failed' => 'The SMS did not go, please call', 'not_fixed' => 'Not repaired, so no SMS goes. Please call.', 'no_mobile' => 'No mobile number', 'not_agreed' => 'Not asked about SMS yet', 'opted_out' => 'Wants no SMS',
        'agree' => 'Said yes', 'done_title' => 'Done today', 'undo' => 'Bring back', 'limit' => 'The SMS limit of the day or the month is reached. You can call the others.',
    ],
    'states' => ['told' => 'Told', 'left' => 'No need', 'sending' => 'SMS on its way', 'sent' => 'SMS sent', 'failed' => 'SMS did not go'],
    'consent' => ['ask' => 'The customer agrees to an SMS when the repair is ready', 'question' => 'Does the customer agree to an SMS when the repair is ready?', 'yes' => 'Yes', 'no' => 'No', 'said_yes' => 'Gets an SMS when the repair is ready', 'said_no' => 'Wants no SMS', 'change' => 'Change'],
    'empty_sms' => 'Your SMS are used up, so no SMS goes to customers now. They go again when you buy more. You can call until then.',
    'settings' => [
        'title' => 'SMS and words',
        'help' => 'Switched on, messages go by themselves out of the SMS you bought. They go only to those who agreed, from 9 AM to 9 PM. What is ready at night is told in the morning. One message for a ticket. For a thing that could not be repaired no SMS goes; please call.',
        'cost' => 'At most :messages messages a month, so at most :month SMS (one message is :parts SMS at most).',
        'balance' => 'You have :n SMS now.', 'buy' => 'Buy SMS', 'used' => 'Sent today: :day, this month: :month.',
        'switch' => 'SMS to customers is on',
        'words_title' => 'What the message says', 'words_help' => 'Write it your own way if you like. The real name or number takes the place of what stands in { }. Leave it empty to get the first words back. The IMEI and the fault are never in an SMS.', 'words_locale' => 'It goes in the language of the papers of your business, now: :locale.', 'locale' => ['bn' => 'Bangla', 'en' => 'English'],
        'sample' => 'Sample:', 'parts' => '{1} With the longest name it is :n SMS.|[2,*] With the longest name it is :n SMS.', 'save' => 'Save',
    ],
    'sms_empty' => ['title' => 'No SMS goes to your customers', 'body' => 'Your SMS are used up. They go again when you buy more. Until then you can call from the list.'],
    'fields' => ['sms' => 'SMS', 'sms_day' => 'Most messages a day', 'sms_month' => 'Most messages a month', 'ready_bn' => 'Words in Bangla', 'ready_en' => 'Words in English'],
    'done' => ['told' => 'Written down as told.', 'left' => 'Taken off the list.', 'undone' => 'It is in the list again.', 'yes' => ':name agrees to SMS; it is written down.', 'no' => ':name gets no SMS; it is written down.', 'sms_on' => 'Saved. SMS is on.', 'sms_off' => 'Saved. SMS is off.'],
    'errors' => [
        'gone' => 'This is not in the list any more. The customer was told already, or collected it.', 'undo' => 'This cannot be brought back.', 'party' => 'This customer was not found.',
        'unknown_word' => 'These cannot be used here: :words.', 'too_long' => 'The text is too long, it takes :parts SMS. Keep it within :max.',
    ],
    'audit' => ['settings' => ':count settings of the repair SMS changed', 'yes' => ':name agrees to an SMS when a repair is ready', 'no' => ':name wants no SMS from the shop'],
];
