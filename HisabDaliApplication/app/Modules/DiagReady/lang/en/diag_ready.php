<?php

// M77.05 Papers of a diagnostic centre: ready, handed over, SMS. By hand (batch 45). "sms" goes to patients: never a name, a test, the word report or a sum.

return [
    'title' => 'Handing over papers',
    'intro' => 'Tick papers when they are ready and write down when they are handed over. What is in a paper is not written here.',
    'lists' => ['waiting' => 'Not ready', 'ready' => 'Not collected', 'handed' => 'Handed over'],
    'late_n' => ':n are over their time',
    'by_bill' => 'By bill', 'by_test' => 'By test',
    'find' => 'Bill number', 'all' => 'See all',
    'empty' => ['waiting' => 'No papers are left to do.', 'ready' => 'No papers wait to be collected.', 'handed' => 'No papers were handed over in the last days.', 'n' => 'There is no bill with this number.'],
    'papers' => ['none' => 'Taken back', 'waiting' => 'Not ready', 'part' => 'Some are ready', 'ready' => 'Ready, not collected', 'handed' => 'Handed over'],
    'line' => ['waiting' => 'Not ready', 'ready' => 'Ready :time', 'handed' => 'Handed over :time'],
    'promised' => 'Promised for :time', 'late' => 'Over its time',
    'how' => ['self' => 'The patient', 'slip' => 'Somebody else with the receipt'],
    'do' => [
        'all_ready' => 'All ready', 'some_ready' => 'The ticked ones are ready', 'unready' => 'The ticked ones are not ready', 'hand' => 'Hand over what is ready', 'hand_some' => 'Hand over the ticked ones only',
        'undo' => 'Take back what was handed over today', 'sms' => 'SMS or text', 'more' => 'Put a mistake right', 'many' => 'The ticked ones are ready',
    ],
    'owed' => ':sum is owed.', 'take' => 'Take the money', 'sure' => 'I hand the papers over with money owed',
    'fields' => ['how' => 'Who took them', 'sms_name' => 'Name of the centre in an SMS', 'hours' => 'Opening hours', 'again' => 'Once more when not collected', 'sms' => 'SMS', 'owed' => 'That something is owed'],
    'done' => [
        'ready' => ':bill: papers are ready.', 'unready' => ':bill: written as not ready.', 'handed' => ':bill: papers are handed over.', 'back' => ':bill: waits to be collected again.', 'many' => 'Papers of :n bills are ready.',
        'sms' => ':bill: the SMS was sent.', 'settings' => 'The rules of the SMS are saved.',
    ],
    'sms' => [
        'ready' => 'Your papers are ready. Bill :n.', 'part' => 'Some of your papers are ready. Bill :n.', 'again' => 'Your papers are ready and not collected yet. Bill :n.',
        'hours' => 'Hours: :hours.', 'owed' => 'Something is still to be paid.',
    ],
    'message' => [
        'title' => 'News that the papers are ready', 'sent' => 'SMS sent', 'send' => 'Send the SMS', 'buy' => 'Buy SMS', 'cost' => 'It takes :segments SMS. You have :balance.',
        'copy' => 'You can copy this text and send it yourself. It has no name and no test in it; please add none.',
    ],
    'settings' => [
        'title' => 'SMS that the papers are ready', 'help' => 'SMS go out of the SMS you bought, only to a patient who agreed. No name of a patient, no name of a test and no sum stands in them.',
        'shut' => 'Mobile numbers of patients cannot be kept now, so no SMS goes. The rules can be written already.', 'balance' => 'You have :n SMS now.',
        'sms' => 'Send an SMS by itself when all papers of a bill are ready', 'sms_help' => 'It goes 30 minutes after the last tick, so that a slip can be put right. Once for a bill, between 9 AM and 9 PM. One text mostly takes 1 or 2 SMS.',
        'owed' => 'Say "something is still to be paid" when money is owed', 'owed_help' => 'How much is never written.',
        'name_help' => 'No SMS goes without this name. A name without "diagnostic" or "lab" tells less to somebody else who sees the SMS.', 'hours_help' => 'For example: 8 AM to 9 PM. Can be left empty.',
        'again' => ['0' => 'Do not send again', '3' => 'Once more after 3 days', '7' => 'Once more after 7 days'], 'again_help' => 'When nobody came after the first SMS.', 'look' => 'The SMS looks like this:',
    ],
    'link_settings' => 'Rules of the SMS',
    'hidden' => 'An SMS that papers are ready. It has a permission of its own.',
    'sms_empty' => ['title' => 'SMS on papers do not go', 'body' => 'Your SMS are used up. They go again when you buy SMS.'],
    'errors' => [
        'gone' => 'This bill or test does not stand any more. Look at the page again.', 'nothing' => 'Tick which ones.', 'handed' => 'This one is handed over. Take that back first.', 'not_ready' => 'It is not ready yet, so it cannot be handed over.',
        'how' => 'Choose who took them.', 'old' => 'Papers handed over on an earlier day cannot be taken back.', 'owed' => ':bill: some money is owed. Hand over all the same? Tick the box and press again.',
        'sms_name' => 'First write the name that stands in an SMS.', 'words' => 'An SMS may not speak of a test or report. Write the hours only.',
        'sms_shut' => 'Mobile numbers of patients cannot be kept now, so no SMS goes.', 'sms_nobody' => 'There is no name of a patient on this bill.', 'sms_not_agreed' => 'It is not written that the patient agreed to SMS.', 'sms_no_mobile' => 'No mobile of the patient is written.',
        'sms_sms_name' => 'First write on the page "Rules of the SMS" which name stands in an SMS.', 'sms_over' => 'No papers of this bill wait to be collected, so no SMS is needed.', 'sms_told' => 'The SMS on this bill was sent already.', 'sms_hours' => 'SMS go from :from to :until. Try again then.',
        'sms_balance' => 'There are not enough SMS. Nothing was sent.', 'sms_failed' => 'The SMS did not go. Try again in a while.',
    ],
    'audit' => [
        'ready' => ':bill: :n papers are ready', 'unready' => ':bill: :n papers are not ready', 'handed' => ':bill: :n papers handed over', 'back' => ':bill: handing over of :n papers taken back',
        'sms' => ':bill: SMS that papers are ready was sent', 'settings' => ':count rules of the SMS on papers were changed',
    ],
];
