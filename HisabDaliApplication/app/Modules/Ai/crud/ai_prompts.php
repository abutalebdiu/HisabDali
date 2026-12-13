<?php

// M36.01 AI gateway: prompt versions (SRS R1 Part 5b M36.01, admin page PG-D18
// tab "প্রম্পট"; table ai_prompts, the batch-7 stand-in for ai_prompt_versions).
// One row per version of one prompt key (entry_draft …): the body is the
// system prompt the gateway sends; {name} words in it are filled from the
// call's variables, and the user's words always go in <user_input> tags
// (BR-M36.01-10). A version is draft, active or retired; at most one active
// per key (partial unique index). Generated with the hisab:crud generator
// (php /tmp/w/gen.php), then hand-edited (keep when regenerating): version
// numbers are given by the server; only a draft can be edited or deleted;
// activate (the old active one is retired in the same transaction) and
// retire (not the only active one, MSG-M36.01-11), each with a reason and
// audited (admin.ai_prompt.activated / retired).

return [
    'model' => 'AiPrompt',
    'table' => 'ai_prompts',
    'route' => 'ai_prompts',
    'area' => 'admin',
    'module' => 'M36.01',
    'permission' => 'admin.settings',
    'menu' => false,
    'order_by' => ['key' => 'asc', 'version' => 'desc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 40, 'required' => true, 'searchable' => true, 'help' => true],
        'version' => ['type' => 'integer', 'min' => 1, 'max' => 9999, 'form' => false],
        'body' => ['type' => 'longtext', 'max' => 20000, 'required' => true, 'searchable' => true, 'help' => true, 'list' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'help' => true, 'list' => false],
        'status' => ['type' => 'select', 'options' => ['draft', 'active', 'retired'], 'form' => false, 'default' => 'draft'],
    ],

    'labels' => [
        'bn' => [
            'title' => 'AI প্রম্পট',
            'singular' => 'প্রম্পট',
            'fields' => [
                'key' => 'কাজের কোড',
                'version' => 'সংস্করণ',
                'body' => 'প্রম্পটের লেখা',
                'notes' => 'নোট',
                'status' => 'অবস্থা',
            ],
            'options' => [
                'status' => ['draft' => 'খসড়া', 'active' => 'চালু', 'retired' => 'বাতিল'],
            ],
            'help' => [
                'key' => 'কোন কাজের প্রম্পট, যেমন entry_draft। ছোট হাতের ইংরেজি অক্ষর, সংখ্যা আর _।',
                'body' => 'AI-কে যে নির্দেশ পাঠানো হয়। {today}, {allowed_kinds} এর মতো শব্দ কল থেকে বসে। ব্যবহারকারীর কথা সবসময় আলাদা করে পাঠানো হয়।',
                'notes' => 'কী বদলালেন, কেন — পরে যিনি দেখবেন তাঁর জন্য।',
            ],
        ],
        'en' => [
            'title' => 'AI prompts',
            'singular' => 'Prompt',
            'fields' => [
                'key' => 'Feature code',
                'version' => 'Version',
                'body' => 'Prompt text',
                'notes' => 'Notes',
                'status' => 'Status',
            ],
            'options' => [
                'status' => ['draft' => 'Draft', 'active' => 'Active', 'retired' => 'Retired'],
            ],
            'help' => [
                'key' => 'Which feature the prompt is for, for example entry_draft. Lower-case English letters, digits and _.',
                'body' => 'The instructions sent to the AI. Words like {today} and {allowed_kinds} are filled in from the call. The user\'s words are always sent separately.',
                'notes' => 'What changed and why, for whoever reads it later.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'entry_draft', 'body' => 'তুমি একজন হিসাবরক্ষকের সহকারী। ব্যবহারকারীর কথা থেকে শুধু JSON খসড়া দাও।', 'notes' => 'প্রথম সংস্করণ'],
        ['key' => 'entry_draft', 'body' => 'তুমি একজন হিসাবরক্ষকের সহকারী। ব্যবহারকারীর কথা থেকে শুধু JSON খসড়া দাও। হিসাব নিজে কোরো না।', 'notes' => 'হিসাব না করার নির্দেশ'],
    ],
];
