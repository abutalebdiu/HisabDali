<?php

// M46.03 Proofs of printing jobs. Added by hand (batch 29).

return [
    'title' => 'Proofs',
    'number' => 'Proof :n',
    'add' => 'A proof was shown, write it down',
    'save' => 'Save the proof',
    'agreed' => 'The customer agreed',
    'change' => 'It has to be changed',
    'withdraw' => 'Take this proof back',
    'write_answer' => 'Write the answer',
    'shown' => 'shown on :date, :way',
    'today' => 'Shown today',
    'waited' => 'Waiting for an answer for :n days',
    'tabs' => ['waiting' => 'Waiting for an answer', 'change' => 'To be changed and shown again'],
    'none' => ['waiting' => 'No proof is waiting for an answer. A new proof is written on the page of the job.', 'change' => 'No proof has to be changed.'],
    'states' => ['waiting' => 'Waiting for an answer', 'agreed' => 'Agreed', 'change' => 'To be changed', 'withdrawn' => 'Taken back'],
    'ways' => ['paper' => 'On paper', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail', 'meeting' => 'In person', 'other' => 'Another way'],
    'fields' => ['form_key' => 'Form', 'shown_on' => 'Day it was shown', 'way' => 'How', 'what' => 'What was shown', 'file_place' => 'Where the file is', 'state' => 'Answer', 'answered_on' => 'Day', 'answer_by' => 'Who agreed', 'answer' => 'What to change', 'change' => 'What to change'],
    'help' => ['what' => 'For example: 2nd version, front page', 'file_place' => 'No picture of the proof is kept here. Only write where the file is.'],
    'message' => [
        'title' => 'Text for the customer',
        'copy' => 'Copy the text',
        'copied' => 'Copied',
        'help' => 'The software sends nothing itself. Copy the text and send it yourself.',
        'text' => 'Dear customer, this is :business. Proof no. :n:what of your job ":job" :how on :date. If all is well, please answer "OK". If something has to be changed, please write what. The printing goes on once we have your yes.',
        'ways' => ['paper' => 'was given to you on paper', 'whatsapp' => 'was sent by WhatsApp', 'email' => 'was sent by e-mail', 'meeting' => 'was shown to you in person', 'other' => 'was shown to you'],
    ],
    'done' => ['given' => ':n is written down.', 'agreed' => 'The yes to :n is written down.', 'change' => ':n has to be changed, it is written down.', 'withdrawn' => ':n is taken back.'],
    'audit' => ['agreed' => 'Printing job :code: yes to :n', 'change' => 'Printing job :code: :n to be changed', 'withdrawn' => 'Printing job :code: :n taken back'],
];
