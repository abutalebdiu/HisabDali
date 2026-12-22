<?php

// M36.03 entry draft from a photo of a receipt, memo or challan: labels in English. Added by hand (batch 11).

return [
    'title' => 'Entry from a photo',
    'type_instead' => 'Type the entry',
    'new_photo' => 'Give a new photo',
    'camera' => 'Take with the camera',
    'read' => 'Read the photo and make a draft',
    'reading' => 'Reading…',
    'remaining' => ':n more AI drafts this month.',
    'page' => 'Page :n',

    'fields' => [
        'paper' => 'What paper is it?',
        'photos' => 'Photo of the paper',
        'notice' => 'I understand and agree to send the photo',
        'same_is_fine' => 'The same photo, read it again anyway',
    ],

    'papers' => [
        'receipt' => 'Receipt for something bought or spent',
        'memo' => 'My own memo',
        'challan' => 'Delivery note for goods received',
        'unsure' => 'Not sure',
    ],
    'paper_help' => [
        'receipt' => 'Another shop or person gave it to me',
        'memo' => 'I gave it to a customer (a sale or money received)',
        'challan' => 'It has no prices; you give the rates',
        'unsure' => 'The AI works out the kind from the paper',
    ],

    'photos_help' => 'Up to :n pages of one paper, each up to :mb MB. Take it straight, in good light, with the whole paper in view.',
    'notice' => 'The photo is sent to the AI service as it is. Unlike typed words, names, mobile numbers and other numbers in a photo cannot be hidden first. Cover any NID, bank or card number before you take the photo. We remove the place and phone details stored with the photo.',

    'errors' => [
        'required' => 'Give at least one photo of the paper.',
        'too_many' => 'At most :n pages at a time.',
        'too_big' => 'The photo is too large. Keep it under :mb MB.',
        'kind' => 'Give a JPG, PNG or WebP photo.',
        'notice' => 'Tick the box if you agree to send the photo.',
    ],

    'messages' => [
        'photo_off' => 'Entry from a photo is not available now. Type it or use the form.',
        'photo_unreadable' => 'The photo cannot be opened. Take it again.',
        'photo_same' => 'A draft or entry was already made from this photo.',
        'photo_gone' => 'The photo is no longer kept. Give a new one.',
    ],

    'failed' => [
        'not_understood' => 'The writing in the photo could not be read. Take it again, straight and in good light, or write the entry by hand.',
        'invalid_output' => 'The writing in the photo could not be read. Take it again, straight and in good light, or write the entry by hand.',
        'unsupported' => 'An entry cannot be made from this kind of paper yet. Write it by hand.',
        'kind_not_allowed' => 'The paper looks like another kind. Change the kind beside it and read it again, or write the entry by hand.',
    ],

    'same_entry' => 'Entry :number was already made from this photo.',
    'same_draft' => 'A draft from this photo is still open.',
    'open_same' => 'Open it',

    'photo_deleted' => 'The photo has been deleted.',
    'what_was_read' => 'What was read from the photo',
    'read_as' => 'Another kind of paper?',
    'read_again' => 'Read again',
    'read_again_help' => 'A new draft is made and this one is closed. It uses one more draft of the month.',
    'total_off' => 'The paper says :paper in total, but the lines give :lines. See if a line was left out or misread.',
    'similar' => 'An entry of the same day and amount is already there. Is it being entered twice?',
    'of_entry' => 'Photo of the paper',
    'log_text' => ':n photos of a paper',
];
