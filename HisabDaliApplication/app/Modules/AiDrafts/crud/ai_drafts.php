<?php

// M36.02 Entry draft from Bangla text (SRS R1 Part 5b M36.02, page PG-A58 "বলে এন্ট্রি"; web twin
// /panel/ai-drafts). The user types one sentence such as "আজ রহিমের কাছে ৫ মণ ধান বিক্রি করলাম
// ৬০০০ টাকায়, ২০০০ বাকি"; the AI gateway (App\Modules\Ai, M36.01) reads it and the server turns the
// answer into a draft of a sale, purchase, expense, income, collection or supplier payment, matched
// against the business's own parties, items, categories and money accounts. Nothing is saved until
// the user confirms; the voucher is then made by the type's own service with origin 'ai'.
// One row per request (the SRS "ai_requests" columns of M36.02/M36.08, kept in this module's own
// table ai_drafts because App\Modules\Ai owns ai_calls). Only masked text is stored.
// Generated with the hisab:crud generator (php /tmp/w/gen.php), then hand-edited (keep when
// regenerating): no plain create/edit/delete; the pages are the text box, the draft card (answer,
// recompute, confirm, discard) and the user's own history; statuses drafted, confirmed (no change),
// changed (edited before confirm), discarded, failed.

return [
    'model' => 'AiDraft',
    'table' => 'ai_drafts',
    'route' => 'ai_drafts',
    'area' => 'panel',
    'module' => 'M36.02',
    'permission' => 'ai.assistant.entry',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'input_text_masked' => ['type' => 'longtext', 'max' => 600, 'searchable' => true],
        'input_mode' => ['type' => 'select', 'options' => ['text', 'voice', 'photo'], 'default' => 'text', 'form' => false],
        'draft_kind' => ['type' => 'select', 'options' => ['sale', 'purchase', 'expense', 'income', 'collection', 'supplier_payment'], 'form' => false],
        'status' => ['type' => 'select', 'options' => ['drafted', 'confirmed', 'changed', 'discarded', 'failed'], 'form' => false],
        'discard_reason' => ['type' => 'select', 'options' => ['wrong_kind', 'wrong_amount', 'wrong_quantity', 'wrong_party', 'wrong_item', 'wrong_date', 'not_understood', 'changed_mind', 'other', 'superseded', 'timeout', 'consent_withdrawn', 'module_off'], 'form' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'বলে এন্ট্রি',
            'singular' => 'AI-খসড়া',
            'fields' => [
                'input_text_masked' => 'আপনি লিখেছেন',
                'input_mode' => 'কীভাবে',
                'draft_kind' => 'ধরন',
                'status' => 'অবস্থা',
                'discard_reason' => 'বাতিলের কারণ',
            ],
            'options' => [
                'input_mode' => ['text' => 'লিখে', 'voice' => 'বলে', 'photo' => 'ছবি থেকে'],
                'draft_kind' => ['sale' => 'বিক্রি', 'purchase' => 'কেনা', 'expense' => 'খরচ', 'income' => 'আয়', 'collection' => 'টাকা পেলাম', 'supplier_payment' => 'টাকা দিলাম'],
                'status' => ['drafted' => 'খসড়া খোলা', 'confirmed' => 'নিশ্চিত (বদল ছাড়া)', 'changed' => 'নিশ্চিত (বদল করে)', 'discarded' => 'বাতিল', 'failed' => 'বোঝা যায়নি'],
                'discard_reason' => [
                    'wrong_kind' => 'ভুল ধরন', 'wrong_amount' => 'ভুল টাকা', 'wrong_quantity' => 'ভুল পরিমাণ', 'wrong_party' => 'ভুল পক্ষ',
                    'wrong_item' => 'ভুল পণ্য', 'wrong_date' => 'ভুল তারিখ', 'not_understood' => 'বোঝেনি', 'changed_mind' => 'মত বদলেছি', 'other' => 'অন্য কারণ',
                    'superseded' => 'আবার বলা হয়েছে', 'timeout' => 'সময় পেরিয়ে গেছে', 'consent_withdrawn' => 'AI-এর অনুমতি তুলে নেওয়া', 'module_off' => 'AI বন্ধ',
                ],
            ],
            'help' => [],
        ],
        'en' => [
            'title' => 'Say an entry',
            'singular' => 'AI draft',
            'fields' => [
                'input_text_masked' => 'You wrote',
                'input_mode' => 'How',
                'draft_kind' => 'Kind',
                'status' => 'Status',
                'discard_reason' => 'Reason discarded',
            ],
            'options' => [
                'input_mode' => ['text' => 'Typed', 'voice' => 'Spoken', 'photo' => 'From a photo'],
                'draft_kind' => ['sale' => 'Sale', 'purchase' => 'Purchase', 'expense' => 'Expense', 'income' => 'Income', 'collection' => 'Money received', 'supplier_payment' => 'Money paid'],
                'status' => ['drafted' => 'Open draft', 'confirmed' => 'Confirmed (no change)', 'changed' => 'Confirmed (changed)', 'discarded' => 'Discarded', 'failed' => 'Not understood'],
                'discard_reason' => [
                    'wrong_kind' => 'Wrong kind', 'wrong_amount' => 'Wrong amount', 'wrong_quantity' => 'Wrong quantity', 'wrong_party' => 'Wrong party',
                    'wrong_item' => 'Wrong item', 'wrong_date' => 'Wrong date', 'not_understood' => 'Not understood', 'changed_mind' => 'Changed my mind', 'other' => 'Other',
                    'superseded' => 'Said again', 'timeout' => 'Timed out', 'consent_withdrawn' => 'AI consent withdrawn', 'module_off' => 'AI switched off',
                ],
            ],
            'help' => [],
        ],
    ],

    'examples' => [
        ['input_text_masked' => '[PERSON_1]র কাছে ৫ মণ ধান বিক্রি করলাম ৬০০০ টাকায়', 'input_mode' => 'text', 'draft_kind' => 'sale', 'status' => 'drafted', 'discard_reason' => null],
        ['input_text_masked' => 'টিলারের ডিজেল ৫৫০ টাকা', 'input_mode' => 'text', 'draft_kind' => 'expense', 'status' => 'confirmed', 'discard_reason' => null],
    ],
];
