<?php

// M23.04 Location-wise report (RPT-14 business report, RPT-15 platform report PG-D22). Added by hand.
// Same keys in lang/en/location_reports.php. MSG-M23.04-xx texts noted beside their keys.

return [
    'levels' => [
        'division' => 'বিভাগ',
        'district' => 'জেলা',
        'upazila' => 'উপজেলা',
        'union' => 'ইউনিয়ন',
        'village' => 'গ্রাম',
    ],
    'units' => [
        'area_dec' => 'শতাংশ',
        'kg' => 'কেজি',
    ],
    'export' => [
        'csv' => 'CSV',
        'xlsx' => 'Excel',
    ],
    'msg' => [
        // MSG-M23.04-03
        'no_names' => 'এখানে কোনো ব্যবসা বা মানুষের নাম আর টাকার অঙ্ক নেই। :min-টির কম ব্যবসার ঘরে সংখ্যা দেখানো হয় না।',
        // MSG-M23.04-04
        'stale' => 'আজকের হিসাব এখনো তৈরি হয়নি; :time-এর হিসাব দেখানো হচ্ছে',
        // MSG-M23.04-09
        'other_crops' => 'অন্যান্য ফসল',
        // MSG-M23.04-10
        'lowest_level' => 'এর নিচের স্তর দেখানো হয় না',
        'no_areas' => 'এই স্তরে কোনো এলাকা পাওয়া যায়নি',
        'format_not_allowed' => 'এই ধরনের ফাইল এখানে হয় না',
        'too_many_rows' => 'সারি অনেক বেশি (সর্বোচ্চ :max); একটি নিচের স্তর বা কম মাপকাঠি বেছে নিন',
    ],
    'platform' => [
        'title' => 'লোকেশন অনুযায়ী প্ল্যাটফর্ম রিপোর্ট',
        'computed_at' => 'হিসাব তৈরি: :time',
        'period_kind' => 'সময়ের ধরন',
        'period' => 'সময়',
        'kinds' => [
            'month' => 'মাস',
            'season' => 'মৌসুম',
            'crop_year' => 'ফসল বছর',
        ],
        'business_type' => 'ব্যবসার ধরন',
        'all_types' => 'সব ধরন',
        'crop' => 'ফসল',
        'all_crops' => 'সব ফসল',
        'metrics' => 'কী গুনবেন',
        'show' => 'দেখুন',
        'area' => 'এলাকা',
        'bangladesh' => 'বাংলাদেশ',
        'level' => 'দেখানো হচ্ছে: :level',
        'total' => 'মোট',
    ],
    'area' => [
        'level' => 'এলাকার স্তর',
        'buyers' => 'ক্রেতা',
        'net_sales' => 'নিট বিক্রি',
        // MSG-M23.04-07
        'dues_column' => 'ক্রেতার বাকি',
        // MSG-M23.04-05
        'unknown_area' => 'এলাকা জানা নেই',
        // MSG-M23.04-06
        'unknown_hint' => ':n জন পক্ষের ঠিকানা নেই; পক্ষের তথ্যে এলাকা দিলে এখানে ঠিক জায়গায় দেখাবে',
        // MSG-M23.04-08
        'empty' => 'এই সময়ে কোনো বিক্রি বা বাকি নেই',
        'cash_buyer' => 'নগদ ক্রেতা',
        'total' => 'মোট',
        'note' => 'ক্রেতার এলাকা তার গ্রামের নাম থেকে ধরা হয়, এখন যেমন আছে। ক্রেতার বাকি = সময়ের শেষ দিনে পাওনা (১১০০)। মোট বিক্রি বিক্রির রিপোর্টের সাথে মেলে।',
    ],
];
