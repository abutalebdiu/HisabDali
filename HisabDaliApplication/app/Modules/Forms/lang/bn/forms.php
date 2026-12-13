<?php

// M31.07 Form generated from field definitions: Bangla texts. Added by hand (batch 8).
// client_messages and checks are sent to the phone in the form schema under
// core.registry.form.* and core.validation.*; {field}, {value}, {date} and
// {fields} are filled by the client.

return [
    'more_info' => 'আরও তথ্য (ঐচ্ছিক)',
    'old_values' => 'পুরনো তথ্য',
    'update_app' => 'এই তথ্য দেখাতে app-এর নতুন সংস্করণ লাগবে',
    'option_retired' => '(বাদ দেওয়া বিকল্প)',
    'estimated' => 'আনুমানিক',
    'read_only' => 'হিসাব করে বসানো হয়, বদলানো যায় না',
    'not_set' => 'এখনো হিসাব হয়নি',

    'client_messages' => [
        'more_info' => 'আরও তথ্য (ঐচ্ছিক)',
        'old_values' => 'পুরনো তথ্য',
        'update_app' => 'এই তথ্য দেখাতে app-এর নতুন সংস্করণ লাগবে',
        'draft_restored' => '{date}-এর অসমাপ্ত এন্ট্রি খোলা হয়েছে',
        'draft_fields_changed' => 'ফর্ম বদলেছে: {fields} আর নেই, তাই বাদ দেওয়া হয়েছে',
        'discard_draft' => 'অসমাপ্ত এন্ট্রিটি মুছে ফেলবেন?',
        'option_retired' => '(বাদ দেওয়া বিকল্প)',
        'estimated' => 'আনুমানিক',
    ],

    'checks' => [
        'required' => '{field} দিতে হবে',
        'min_length' => '{field} কমপক্ষে {value} অক্ষর হতে হবে',
        'max_length' => '{field} সর্বোচ্চ {value} অক্ষর',
        'pattern' => '{field}-এর লেখার ধরন ঠিক নেই',
        'decimals' => '{field}-এ দশমিকের পরে সর্বোচ্চ {value} ঘর',
        'min' => '{field} {value}-এর কম হতে পারবে না',
        'max' => '{field} {value}-এর বেশি হতে পারবে না',
        'date' => '{field} সঠিক তারিখ নয়',
        'date_future' => 'ভবিষ্যতের তারিখ দেওয়া যাবে না',
        'exists' => 'বাছাই করা {field} পাওয়া যায়নি',
        'not_before_field' => '{field}-এর আগের হতে পারবে না',
        'not_after_field' => '{field}-এর পরের হতে পারবে না',
    ],

    'validation' => [
        'not_before_field' => ':field-এর আগের হতে পারবে না',
        'not_after_field' => ':field-এর পরের হতে পারবে না',
        'not_less_than_field' => ':field-এর চেয়ে কম হতে পারবে না',
        'not_more_than_field' => ':field-এর চেয়ে বেশি হতে পারবে না',
    ],

    'api' => [
        'not_found' => 'এই ধরনের ফর্ম পাওয়া যায়নি, অথবা এর মডিউল বন্ধ আছে।',
        'validation_failed' => 'কিছু তথ্য ঠিক নেই। লাল লেখাগুলো দেখুন।',
        'unknown_field' => 'ফর্মে নেই এমন ঘর পাঠানো হয়েছে: :fields',
        'stale' => 'ফর্ম বদলেছে। নতুন ফর্ম নিয়ে আবার দেখুন।',
    ],

    'preview' => [
        'title' => 'ফর্মের নমুনা',
        'intro' => 'একটি ধরনের ফর্ম app ও ওয়েবে যেমন দেখাবে। এখানে কিছু জমা হয় না।',
        'nav' => 'ফর্মের নমুনা',
        'entity' => 'তালিকা',
        'type' => 'ধরন',
        'only_all_types' => 'শুধু সব ধরনের ঘর',
        'business_type' => 'ব্যবসার ধরন',
        'all_business_types' => 'সব ধরনের ব্যবসা',
        'show' => 'দেখান',
        'form' => 'ফর্ম',
        'schema' => 'app যে তথ্য পায় (JSON)',
        'fields_count' => ':count টি ঘর',
        'version' => 'ঘরের সংস্করণ :version',
        'pick' => 'তালিকা ও ধরন বেছে নিন।',
        'not_found' => 'এই ধরন পাওয়া যায়নি বা বাতিল করা হয়েছে।',
        'no_fields' => 'এই ধরনের কোনো বাড়তি ঘর নেই; শুধু মূল ঘরগুলো থাকবে।',
        'back' => 'ধরনের তালিকায় ফিরুন',
    ],
];
