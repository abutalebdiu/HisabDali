<?php

/** SMS to the owner of an animal before a vaccine day (M78.03). No name of a vaccine or an illness in it. Written by hand (batch 45). */
return [
    'title' => 'SMS before a vaccine day',
    'text' => ':clinic: the vaccine day of your animal is :day. Animals: :n.',
    'help' => 'When it is on, SMS go by themselves out of those you bought, only to owners who agreed, between 9 in the morning and 9 at night. An owner gets one for a day even with several animals. No vaccine and no illness is named.',
    'sample' => 'What goes out:',
    'cost' => 'At most :messages messages a month, which can cost up to :month SMS (one message is at most :parts SMS).',
    'balance' => 'SMS left now: :n.',
    'buy' => 'Buy SMS',
    'used' => 'Sent today: :day, this month: :month.',
    'switch' => 'Send SMS to owners before a vaccine day',
    'empty' => 'No SMS are left, so none go to owners now. They go again when you buy some. You may call in the meantime.',
    'fields' => ['sms' => 'SMS', 'before' => 'How many days before', 'sms_day' => 'Most messages a day', 'sms_month' => 'Most messages a month'],
    'list' => ['tell' => 'Tell the owner', 'copy' => 'Press and hold the text to copy it', 'send' => 'Send SMS (costs :n SMS)', 'told' => 'I told the owner', 'untold' => 'Not told yet', 'agree' => 'Agreed to get SMS', 'no_more' => 'Wants no more SMS'],
    'states' => ['told' => 'Told', 'sending' => 'The SMS is going', 'sent' => 'The SMS went', 'failed' => 'The SMS did not go, you may call'],
    'why' => ['no_mobile' => 'There is no mobile number', 'opted_out' => 'The owner does not want SMS', 'not_agreed' => 'Please ask first whether the owner wants an SMS before a vaccine day.'],
    'done' => ['on' => 'Saved. SMS are on.', 'off' => 'Saved. SMS are off.', 'sent' => 'The SMS was sent.', 'told' => 'Written: the owner was told.', 'untold' => 'On the list again.', 'yes' => 'Written: :name agreed to get SMS.', 'no' => 'Written: :name gets no SMS.'],
    'sms_empty' => ['title' => 'No SMS go to owners', 'body' => 'No SMS are left. They go again when you buy some. In the meantime you may call from the list.'],
    'audit' => ['settings' => 'The settings of SMS before a vaccine day were changed', 'yes' => ':name agreed to SMS before a vaccine day', 'no' => ':name wants no SMS on vaccines'],
];
