<?php

// Bangla validation messages. Keys the SRS defines use its exact text
// (Part 1 §3.0.13, MSG-M04.05-01/02, MSG-M31.07-08/09). Laravel uses these when
// APP_LOCALE=bn; any rule missing here falls back to English.
// Numbers in these messages come from the rule (for example :max) and are
// shown as written; showing them in Bangla digits is a display task.

return [
    'required' => ':attribute দিতে হবে',
    'required_if' => ':attribute দিতে হবে',
    'required_with' => ':attribute দিতে হবে',
    'numeric' => ':attribute-এ সঠিক সংখ্যা লিখুন',
    'integer' => ':attribute পূর্ণ সংখ্যায় দিন, দশমিক ছাড়া।',
    'decimal' => ':attribute-এ দশমিকের পরে সর্বোচ্চ :decimal ঘর',
    'min' => [
        'numeric' => ':attribute :min-এর কম হতে পারবে না',
        'string' => ':attribute কমপক্ষে :min অক্ষর হতে হবে।',
        'array' => ':attribute-এ কমপক্ষে :min টি থাকতে হবে।',
        'file' => ':attribute কমপক্ষে :min কিলোবাইট হতে হবে।',
    ],
    'max' => [
        'numeric' => ':attribute :max-এর বেশি হতে পারবে না',
        'string' => ':attribute সর্বোচ্চ :max অক্ষর',
        'array' => ':attribute-এ সর্বোচ্চ :max টি থাকতে পারবে।',
        'file' => ':attribute সর্বোচ্চ :max কিলোবাইট হতে পারবে।',
    ],
    'between' => [
        'numeric' => ':attribute :min থেকে :max-এর মধ্যে হতে হবে।',
        'string' => ':attribute :min থেকে :max অক্ষরের মধ্যে হতে হবে।',
    ],
    'string' => ':attribute লেখা হিসেবে দিন।',
    'email' => 'সঠিক ইমেইল ঠিকানা দিন।',
    'regex' => ':attribute-এর লেখার ধরন ঠিক নেই।',
    'in' => 'বাছাই করা :attribute ঠিক নেই।',
    'date' => ':attribute সঠিক তারিখ নয়।',
    'date_format' => ':attribute সঠিক তারিখ নয় (YYYY-MM-DD)।',
    'before_or_equal' => 'ভবিষ্যতের তারিখ দেওয়া যাবে না',
    'after_or_equal' => ':attribute :date-এর আগে হতে পারবে না।',
    'unique' => 'এই :attribute আগেই আছে',
    'exists' => 'বাছাই করা :attribute পাওয়া যায়নি',
    'confirmed' => ':attribute দুবার একই দিতে হবে।',
    'boolean' => ':attribute হ্যাঁ বা না হতে হবে।',
    'array' => ':attribute তালিকা হিসেবে দিন।',
    'digits' => ':attribute :digits অঙ্কের হতে হবে।',
    'gt' => [
        'numeric' => ':attribute :value-এর বেশি হতে হবে।',
    ],
    'gte' => [
        'numeric' => ':attribute :value বা তার বেশি হতে হবে।',
    ],
    'lte' => [
        'numeric' => ':attribute :value বা তার কম হতে হবে।',
    ],
    'image' => ':attribute ছবি হতে হবে।',
    'mimes' => ':attribute শুধু :values ধরনের ফাইল হতে পারবে।',
    'not_before_field' => ':attribute :date-এর আগের হতে পারবে না',
    'not_after_field' => ':attribute :date-এর পরের হতে পারবে না',
    'mobile_invalid' => 'সঠিক মোবাইল নম্বর দিন (যেমন ০১৭১২৩৪৫৬৭৮)',

    'attributes' => [
        'amount' => 'টাকার পরিমাণ',
        'quantity' => 'পরিমাণ',
        'qty' => 'পরিমাণ',
        'rate' => 'দর',
        'price' => 'দাম',
        'discount' => 'ছাড়',
        'mobile' => 'মোবাইল নম্বর',
        'phone' => 'ফোন নম্বর',
        'name' => 'নাম',
        'email' => 'ইমেইল',
        'address' => 'ঠিকানা',
        'note' => 'নোট',
        'date' => 'তারিখ',
        'password' => 'পাসওয়ার্ড',
    ],
];
