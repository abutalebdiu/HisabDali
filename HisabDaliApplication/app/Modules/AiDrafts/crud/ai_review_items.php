<?php

// M36.08 Quality check: review queue of sampled AI drafts (SRS R1 Part 5b M36.08, admin page PG-D18 tab
// "পর্যালোচনা"). Every Monday a sample of last week's drafts (mostly discarded and changed ones) lands
// here; a rollout admin reads the masked text and the masked draft and labels what went wrong
// (verdict: correct, model_error, transcription_error, number_parse_error, name_match_error,
// masking_gap, unclear_input, user_changed_mind) with the fields in error and a note. Reviewers never
// see the business name, the user name, candidate party names or the saved voucher.
// Generated with the hisab:crud generator (php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): no add or delete; rows come from the sampler; review and skip forms with the
// pending-only check; masking_gap clears the request's text at once; notes are masked on save.

return [
    'model' => 'AiReviewItem',
    'table' => 'ai_review_items',
    'route' => 'ai_review',
    'area' => 'admin',
    'module' => 'M36.08',
    'permission' => 'admin.ai_review',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'stratum' => ['type' => 'select', 'options' => ['discarded', 'edited', 'unchanged', 'failed'], 'form' => false],
        'status' => ['type' => 'select', 'options' => ['pending', 'reviewed', 'skipped', 'expired'], 'form' => false],
        'verdict' => ['type' => 'select', 'required' => true, 'options' => ['correct', 'model_error', 'transcription_error', 'number_parse_error', 'name_match_error', 'masking_gap', 'unclear_input', 'user_changed_mind']],
        'note' => ['type' => 'longtext', 'max' => 500, 'list' => false, 'searchable' => true],
        'eval_suggestion' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'AI খসড়ার পর্যালোচনা',
            'singular' => 'নমুনা',
            'fields' => [
                'stratum' => 'কোন দল থেকে',
                'status' => 'অবস্থা',
                'verdict' => 'ফলাফল',
                'note' => 'মন্তব্য',
                'eval_suggestion' => 'পরীক্ষার নমুনার প্রস্তাব',
            ],
            'options' => [
                'stratum' => ['discarded' => 'বাতিল খসড়া', 'edited' => 'বদল করে নিশ্চিত', 'unchanged' => 'বদল ছাড়া নিশ্চিত', 'failed' => 'বোঝা যায়নি'],
                'status' => ['pending' => 'বাকি', 'reviewed' => 'দেখা হয়েছে', 'skipped' => 'বাদ', 'expired' => 'মেয়াদ শেষ'],
                'verdict' => [
                    'correct' => 'খসড়া ঠিক ছিল', 'model_error' => 'AI ভুল পড়েছে', 'transcription_error' => 'কথা লেখায় ভুল',
                    'number_parse_error' => 'সংখ্যা পড়ায় ভুল', 'name_match_error' => 'নাম মেলানোয় ভুল', 'masking_gap' => 'ব্যক্তিগত তথ্য লুকানো হয়নি',
                    'unclear_input' => 'কথাই অস্পষ্ট', 'user_changed_mind' => 'ব্যবহারকারী মত বদলেছেন',
                ],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'AI draft review',
            'singular' => 'Sample',
            'fields' => [
                'stratum' => 'From group',
                'status' => 'Status',
                'verdict' => 'Verdict',
                'note' => 'Note',
                'eval_suggestion' => 'Suggested evaluation case',
            ],
            'options' => [
                'stratum' => ['discarded' => 'Discarded drafts', 'edited' => 'Confirmed with changes', 'unchanged' => 'Confirmed unchanged', 'failed' => 'Not understood'],
                'status' => ['pending' => 'Pending', 'reviewed' => 'Reviewed', 'skipped' => 'Skipped', 'expired' => 'Expired'],
                'verdict' => [
                    'correct' => 'Draft was right', 'model_error' => 'AI read it wrong', 'transcription_error' => 'Transcription error',
                    'number_parse_error' => 'Number read wrong', 'name_match_error' => 'Name matched wrong', 'masking_gap' => 'Personal data not hidden',
                    'unclear_input' => 'Input was unclear', 'user_changed_mind' => 'User changed their mind',
                ],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['stratum' => 'discarded', 'status' => 'pending', 'verdict' => 'model_error', 'note' => 'দর ভুল পড়েছে', 'eval_suggestion' => null],
        ['stratum' => 'edited', 'status' => 'reviewed', 'verdict' => 'number_parse_error', 'note' => null, 'eval_suggestion' => null],
    ],
];
