<?php

// M43.06 Telling customers that their clothes are ready. Added by hand (batch 27).
return [
    'title' => 'Who to tell today',
    'intro' => 'Customers whose clothes are ready. Call or send a message, then press "Told".',
    'nav' => ['index' => 'List of today', 'settings' => 'SMS and words'],
    'kinds' => ['ready' => 'Ready', 'first' => 'Not collected yet', 'second' => 'Waiting for long'],
    'days' => ':n days', 'since_today' => 'Ready since today',
    'no_due' => 'none',
    'texts' => [
        'ready' => '{business}: {pieces} pieces of your order {order} are ready. Money due: {due}.',
        'again' => '{business}: {pieces} pieces of your order {order} are ready since {day}. Please collect them. Money due: {due}.',
    ],
    'words' => ['name' => 'name of the customer', 'business' => 'name of the laundry', 'order' => 'order number', 'pieces' => 'how many pieces', 'due' => 'money due', 'day' => 'the day they were ready', 'days' => 'how many days ago'],
    'list' => [
        'none' => 'There is nobody to tell now. When clothes are ready the customer comes into this list.',
        'more' => 'There are more. They come when these are done.',
        'order' => 'Order :n', 'pieces' => ':n pieces', 'due' => ':sum due',
        'call' => 'Call', 'own_sms' => 'SMS from your own phone', 'text' => 'Press and hold this text to copy it', 'told' => 'Told', 'left' => 'No need',
        'by_itself' => 'The SMS goes by itself', 'failed' => 'The SMS did not go, please call', 'no_mobile' => 'No mobile number', 'nobody' => 'This customer has no account, so no SMS goes', 'not_agreed' => 'Not asked about SMS yet', 'opted_out' => 'Wants no SMS',
        'agree' => 'Said yes', 'done_title' => 'Done today', 'undo' => 'Bring back', 'limit' => 'The SMS limit of the day or the month is reached. You can call the others.',
    ],
    'states' => ['told' => 'Told', 'left' => 'No need', 'sending' => 'SMS on its way', 'sent' => 'SMS sent', 'failed' => 'SMS did not go'],
    'consent' => ['ask' => 'The customer agrees to an SMS when the clothes are ready', 'question' => 'Does the customer agree to an SMS when the clothes are ready?', 'yes' => 'Yes', 'no' => 'No', 'said_yes' => 'Gets an SMS when the clothes are ready', 'said_no' => 'Wants no SMS', 'change' => 'Change'],
    'empty_sms' => 'Your SMS are used up, so no SMS goes to customers now. They go again when you buy more. You can call until then.',
    'settings' => [
        'title' => 'SMS and words',
        'help' => 'Switched on, messages go by themselves out of the SMS you bought. They go only to those who agreed, from 9 AM to 9 PM. Clothes ready at night are told in the morning. For one order: once that it is ready, and at most two reminders when it is not collected.',
        'cost' => 'At most :messages messages a month, so at most :month SMS (one message is :parts SMS at most).',
        'balance' => 'You have :n SMS now.', 'buy' => 'Buy SMS', 'used' => 'Sent today: :day, this month: :month.',
        'switch' => 'SMS to customers is on',
        'days_title' => 'Tell again when not collected', 'days_help' => 'How many days after it was ready an order comes into the list again. 0 = not. This works without SMS too.',
        'words_title' => 'What the message says', 'words_help' => 'Write it your own way if you like. The real name or number takes the place of what stands in { }. Leave it empty to get the first words back.', 'words_locale' => 'It goes in the language of the papers of your business, now: :locale.', 'locale' => ['bn' => 'Bangla', 'en' => 'English'],
        'which' => ['ready' => 'Clothes are ready', 'again' => 'Not collected yet'], 'sample' => 'Sample:', 'parts' => '{1} With the longest name it is :n SMS.|[2,*] With the longest name it is :n SMS.', 'save' => 'Save',
    ],
    'sms_empty' => ['title' => 'No SMS goes to your customers', 'body' => 'Your SMS are used up. They go again when you buy more. Until then you can call from the list.'],
    'fields' => ['sms' => 'SMS', 'sms_day' => 'Most messages a day', 'sms_month' => 'Most messages a month', 'first_days' => 'First time after how many days', 'second_days' => 'Second time after how many days', 'ready_bn' => 'Words in Bangla', 'ready_en' => 'Words in English', 'again_bn' => 'Words in Bangla', 'again_en' => 'Words in English'],
    'done' => ['told' => 'Written down as told.', 'left' => 'Taken off the list.', 'undone' => 'It is in the list again.', 'yes' => ':name agrees to SMS; it is written down.', 'no' => ':name gets no SMS; it is written down.', 'sms_on' => 'Saved. SMS is on.', 'sms_off' => 'Saved. SMS is off.'],
    'errors' => [
        'gone' => 'This is not in the list any more. The customer was told already, or collected the clothes.', 'undo' => 'This cannot be brought back.', 'party' => 'This customer was not found.', 'second_later' => 'The second time has to be after the first.',
        'unknown_word' => 'These cannot be used here: :words.', 'too_long' => 'The text is too long, it takes :parts SMS. Keep it within :max.',
    ],
    'audit' => ['settings' => ':count settings of the laundry SMS changed', 'yes' => ':name agrees to an SMS when clothes are ready', 'no' => ':name wants no SMS from the laundry'],
];
