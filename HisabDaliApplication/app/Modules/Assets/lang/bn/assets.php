<?php

// M33.01 Asset register (সম্পদ). Messages: SRS Part 3a M33.01 §5.
return [
    'title' => 'সম্পদ',
    'intro' => 'জমি, যন্ত্র, পুকুর, গুদাম, গাড়ি — যা দিয়ে কাজ হয়। প্রতিটির নিজের কোড থাকে।',
    'new' => 'নতুন সম্পদ',
    'edit' => 'বদলান',
    'save' => 'সংরক্ষণ',
    'back' => 'ফিরে যান',
    'all' => 'সব',
    'delete' => 'মুছুন',
    'restore' => 'আবার চালু করুন',
    'close' => 'বন্ধ করুন',
    'close_title' => 'বন্ধ, বিক্রি বা বাদ',
    'close_in_use' => 'এটি এখনো ব্যবহার হচ্ছে; আগে সেগুলো শেষ করুন।',
    'added_on' => 'যোগের দিন',
    'new_party' => '+ নতুন পার্টি',
    'none_yet' => 'এখনো কোনো সম্পদ নেই',
    'search_placeholder' => 'নাম বা কোড দিয়ে খুঁজুন',
    'section_info' => 'তথ্য',
    'section_place' => 'কোথায়',
    'section_type' => ':type-এর তথ্য',
    'code_help' => 'সংরক্ষণ করলে কোড নিজে থেকে বসবে, যেমন MC-001।',
    'in_use_title' => 'এখন যেখানে ব্যবহার হচ্ছে',
    'cost_badge' => 'শুধু তথ্য, হিসাবে ওঠেনি',
    'confirm_title' => 'সংরক্ষণের আগে দেখে নিন',
    'confirm_yes' => 'হ্যাঁ, সংরক্ষণ করুন',
    'delete_confirm' => '":name" মুছে ফেলবেন? এটি ফেরত আনা যাবে না।',
    'delete_help' => 'আগের কোনো হিসাব থাকলে মোছা যায় না; তখন বন্ধ করুন।',

    'filters' => [
        'active' => 'চালু',
        'inactive' => 'বন্ধ',
    ],

    'fields' => [
        'asset_type' => 'ধরন',
        'code' => 'কোড',
        'name' => 'নাম',
        'ownership' => 'কীভাবে আছে',
        'owner_party_id' => 'কার কাছ থেকে',
        'purchase_date' => 'কেনার তারিখ',
        'purchase_cost' => 'কেনার দাম (৳)',
        'district_id' => 'জেলা',
        'upazila_id' => 'উপজেলা',
        'union_id' => 'ইউনিয়ন',
        'village_id' => 'গ্রাম',
        'address' => 'ঠিকানা',
        'notes' => 'নোট',
        'status' => 'অবস্থা',
        'status_reason' => 'কারণ',
        'status_on' => 'তারিখ',
    ],

    'help' => [
        'name' => 'যেমন: সেচ পাম্প, পাওয়ার টিলার',
        'owner_party_id' => 'যার কাছ থেকে লিজ, বর্গা বা ভাড়া নেওয়া',
        'status_reason' => 'বিক্রি বা বাদ দিলে কারণ লিখুন',
    ],

    'ownerships' => [
        'own' => 'নিজের',
        'lease' => 'লিজ নেওয়া',
        'borga' => 'বর্গা নেওয়া',
        'hired' => 'ভাড়া নেওয়া',
    ],

    'statuses' => [
        'active' => 'চালু',
        'sold' => 'বিক্রি হয়েছে',
        'retired' => 'বাদ দেওয়া',
        'archived' => 'বন্ধ',
    ],

    'close_as' => [
        'archived' => 'বন্ধ (আর ব্যবহার হয় না)',
        'sold' => 'বিক্রি করেছি',
        'retired' => 'নষ্ট বা বাদ দিয়েছি',
    ],

    'status_done' => [
        'archived' => '":name" বন্ধ করা হয়েছে; আগের হিসাব থাকছে',
        'sold' => '":name" বিক্রি হয়েছে বলে রাখা হলো; আগের হিসাব থাকছে',
        'retired' => '":name" বাদ দেওয়া হলো; আগের হিসাব থাকছে',
    ],

    // Fallback names when entity_types has no row for the type.
    'types' => [
        'land' => 'জমি',
        'pond' => 'পুকুর',
        'machine' => 'যন্ত্র',
        'vehicle' => 'গাড়ি',
        'building' => 'ঘর',
        'store' => 'গুদাম ঘর',
        'animal' => 'পশু',
        'flat' => 'ফ্ল্যাট',
        'rent_house' => 'ভাড়ার বাড়ি',
        'rent_unit' => 'ভাড়ার ফ্ল্যাট বা ইউনিট',
        'hotel_room' => 'হোটেলের রুম', // batch 41
        'event_gear' => 'ডেকোরেটরের জিনিস',
        'animal_group' => 'পশুর দল',
        'equipment' => 'সরঞ্জাম',
        'other' => 'অন্যান্য',
    ],

    'uses' => [
        'status' => 'অবস্থা: :status',
        'schedules' => ':nটি চালু মনে করানো বা তালিকা',
    ],

    // Messages (MSG-M33.01-01..09).
    'saved' => ':code ":name" সংরক্ষিত হয়েছে',
    'name_exists' => '":name" নামে আরেকটি :type আগেই আছে',
    'counterparty_required' => 'কার কাছ থেকে নেওয়া, তা বেছে নিন',
    'cost_info_only' => 'দামটি শুধু তথ্যের জন্য রাখা হলো; হিসাবে তুলতে "কেনা" বা "শুরুর হিসাব" ব্যবহার করুন',
    'in_use' => '":name" এখনো ব্যবহার হচ্ছে: :uses। এগুলো শেষ হলে বন্ধ করা যাবে।',
    'delete_blocked' => 'এর সাথে আগের হিসাব আছে, তাই মোছা যাবে না। বন্ধ (archive) করুন।',
    'cost_cleared' => 'নিজের না হলে কেনার দাম রাখা হয় না; দামটি মুছে যাবে। ঠিক আছে?',
    'not_active' => 'এটি আগেই বন্ধ করা আছে',
    'restored' => '":name" আবার চালু হলো',
    'deleted' => '":name" মুছে ফেলা হয়েছে',

    'audit' => [
        'created' => 'সম্পদ যোগ: :code :name',
        'updated' => 'সম্পদ বদল: :code :name',
        'archived' => 'সম্পদ বন্ধ: :code :name',
        'sold' => 'সম্পদ বিক্রি: :code :name',
        'retired' => 'সম্পদ বাদ: :code :name',
        'restored' => 'সম্পদ আবার চালু: :code :name',
        'deleted' => 'সম্পদ মোছা: :code :name',
    ],
];
