<?php

// M84.05 SMS of a garage to its customers. Added by hand (batch 47).
return [
    'title' => 'SMS to customers',
    'help' => 'Once switched on they go by themselves out of the SMS you bought: only to those who agreed, and between 9 AM and 8 PM. Money is never mentioned in an SMS.',
    'switches' => ['ready' => 'SMS when the vehicle is ready', 'service' => 'SMS before the next service'],
    'switch_help' => ['ready' => 'It goes some minutes after "ready" was pressed, so that a press by mistake can be taken back. Once for a job card.', 'service' => 'Once for a service, and never on the day it is written down.'],
    'fields' => ['ready' => 'SMS that it is ready', 'service' => 'SMS of a service', 'before' => 'Days before the service', 'sms_day' => 'Most in a day', 'sms_month' => 'Most in a month', 'ready_bn' => 'Bangla text', 'ready_en' => 'English text', 'service_bn' => 'Bangla text', 'service_en' => 'English text'],
    'limits' => 'To switch SMS on you have to write the two limits yourself.',
    'cost' => 'At most :messages messages in a month, that is at most :month SMS (one message is at most :parts SMS).', 'cost_open' => 'One message is at most :parts SMS. Once you write the limits, the most a month can cost is shown here.',
    'balance' => 'SMS left now: :n.', 'buy' => 'Buy SMS', 'used' => 'Sent today: :day, this month: :month.',
    'empty' => 'No SMS are left, so none go to customers now. They go again once you buy SMS. You can call in the meantime.',
    'words_title' => ['ready' => 'What it says when the vehicle is ready', 'service' => 'What it says before a service'],
    'words_help' => 'Write it your own way if you like. The real words take the places in { }. Leave it empty and the first text comes back.', 'words_locale' => 'It goes in the language of the papers of your business, now: :locale.', 'locale' => ['bn' => 'Bangla', 'en' => 'English'],
    'words' => ['name' => 'name of the customer', 'business' => 'name of the garage', 'vehicle' => 'number or kind of the vehicle', 'job' => 'number of the job card', 'work' => 'which work', 'when' => 'when (a guess is called a guess)'],
    'sample' => 'Sample:', 'length' => 'With the longest names it counts as SMS: :n.',
    'text' => ['ready' => '{business}: your vehicle {vehicle} is ready (job card {job}). Please collect it when it suits you.', 'service' => '{business}: your vehicle {vehicle} is due for {work} {when}. Please come when it suits you.'],
    'on_day' => 'on :day', 'about_day' => 'around :day (a guess)', 'soon' => 'soon',
    'consent' => ['ask' => 'The customer agrees to an SMS when the vehicle is ready and before the next service', 'question' => 'Does the customer agree to an SMS when the vehicle is ready and before the next service?', 'yes' => 'Agrees', 'no' => 'Does not', 'said_yes' => 'The customer agrees to SMS', 'said_no' => 'The customer does not agree to SMS'],
    'ready' => ['waits' => 'The SMS that it is ready goes in a moment.', 'later' => 'The SMS that it is ready goes after 9 AM.', 'sent' => 'The SMS that it is ready was sent.', 'sending' => 'The SMS that it is ready is on its way.', 'failed' => 'The SMS that it is ready did not go, please call.', 'told' => 'The customer was told.'],
    'why' => ['no_mobile' => 'No mobile number', 'archived' => 'This customer is archived', 'opted_out' => 'Does not want SMS', 'not_agreed' => 'Not asked about SMS yet'],
    'list' => ['send' => 'Send an SMS (:n)', 'agree' => 'The customer agrees to SMS', 'told' => 'Told by phone', 'untold' => 'Not told after all', 'copy' => 'Press and hold the text to copy it', 'no_more' => 'Wants no more SMS'],
    'sms_empty' => ['title' => 'No SMS go to customers', 'body' => 'You have no SMS left. They go again once you buy SMS. In the meantime you can call from the list.'],
    'done' => ['saved' => 'Kept.', 'sent' => 'The SMS was sent.', 'told' => 'Written down as told.', 'untold' => 'Taken back.', 'yes' => 'Written down: :name agrees to SMS.', 'no' => 'Written down: :name gets no SMS.'],
    'errors' => ['unknown_word' => 'These cannot stand here: :words.', 'too_long' => 'The text is too long, it needs :parts SMS. Keep it within :max.', 'limit' => 'Write this to switch SMS on.'],
    'audit' => ['settings' => 'The SMS settings of the garage were changed', 'yes' => ':name agrees to SMS of the garage', 'no' => ':name does not agree to SMS of the garage'],
];
