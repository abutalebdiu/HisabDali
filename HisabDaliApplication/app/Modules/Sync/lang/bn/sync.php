<?php

// M25.05 pull and push, M31.04 server checks (sync API). Added by hand (batch 8, Agent C).
// Keys match lang/en/sync.php.

return [
    'errors' => [
        'unauthenticated' => 'আবার লগইন করুন',
        'device_revoked' => 'এই ফোন থেকে লগআউট করা হয়েছে; আবার লগইন করুন',
        'forbidden' => 'এই কাজের অনুমতি আপনার নেই',
        'module_disabled' => 'এই সুবিধা এই ব্যবসায় বন্ধ আছে',
        'business_suspended' => 'ব্যবসাটি বন্ধ বা স্থগিত, নতুন কিছু লেখা যাবে না',
        'business_limited' => 'বিল বাকি থাকায় এখন নতুন হিসাব পাঠানো যাবে না',
        'not_found' => 'খুঁজে পাওয়া যায়নি',
        'id_conflict' => 'একই আইডিতে অন্য তথ্য আগে এসেছে',
        'version_conflict' => 'অন্য কেউ এটা বদলেছে; মিলিয়ে নিন',
        'invalid_transition' => 'এই অবস্থা থেকে এটা করা যায় না',
        'period_locked' => 'এই তারিখের হিসাব বন্ধ করা আছে',
        'insufficient_stock' => 'মজুদে এত মাল নেই',
        'dependency_rejected' => 'আগের একটা বদল যায়নি, তাই এটাও পাঠানো গেল না',
        'validation_failed' => 'তথ্য ঠিক নেই, দেখে আবার পাঠান',
        'unknown_entity' => 'এই ধরনের তথ্য সিঙ্ক হয় না',
        'unsupported_action' => 'ফোন থেকে এটা করা যায় না; ওয়েবে করুন',
        'app_version_unsupported' => 'অ্যাপ আপডেট করুন, তারপর পাঠানো যাবে',
        'rate_limited' => 'একটু পরে আবার চেষ্টা করুন',
        'server_error' => 'সার্ভারে সমস্যা হয়েছে; পরে আবার পাঠানো হবে',
        'bad_cursor' => 'আগের সিঙ্কের চিহ্ন পড়া যায়নি; পুরো তথ্য আবার নামাতে হবে',
        'batch_too_big' => 'একবারে :n টার বেশি বদল পাঠানো যায় না',
        'change_shape' => 'বদলটার ধরন ঠিক নেই',
        'changes_list' => 'বদলের তালিকা পাওয়া যায়নি',
        'client_uuid' => 'ফোনের আইডি ঠিক নেই',
        'json_needed' => 'তথ্য JSON আকারে পাঠান',
        'reason_required' => 'কারণ লিখুন',
        'sale_missing' => 'যে বিক্রির ফেরত, সেটা পাওয়া যায়নি',
        'status_alone' => 'অবস্থা বদলানোর সাথে অন্য কিছু বদলানো যায় না; আলাদা করে পাঠান',
        'to_required' => 'কোন অবস্থায় যাবে তা দিন',
        'voucher_type' => 'এই ধরনের ভাউচার ফোন থেকে করা যায় না',
    ],

    // MSG-M25.05-01..05
    'msg' => [
        'resync_running' => 'কিছু তথ্য নতুন করে নামানো হচ্ছে; কাজ চালিয়ে যেতে পারেন',
        'full_resync' => 'অনেকদিন পর সিঙ্ক হচ্ছে, তাই পুরো ব্যবসার তথ্য আবার নামানো হচ্ছে',
        'purged_no_access' => 'আপনার ভূমিকা বদলেছে, তাই কিছু তথ্য এই ফোন থেকে সরানো হয়েছে',
        'history_online' => ':date-এর আগের তথ্য দেখতে internet লাগবে',
        'local_change_pending' => 'আপনার বদল এখনো পাঠানো হয়নি; পাঠানো হলে সার্ভারের সাথে মেলানো হবে',
        // MSG-M31.04-03
        'hidden_data' => '":module" বন্ধ থাকায় এর তথ্য লুকানো আছে',
    ],

    // MSG-M31.04-01, -02 and core.registry.module.disabled (Part 1 §3.0.13)
    'module' => [
        'disabled' => 'এই সুবিধা এই ব্যবসায় বন্ধ আছে',
        'enabled' => '":module" চালু হয়েছে; তথ্য নামানো হচ্ছে',
        'not_in_pilot' => 'এই সুবিধা এখন শুধু পরীক্ষামূলক ব্যবসাগুলোর জন্য',
    ],

    'audit' => [
        'batch' => 'ফোন থেকে :n টা বদল এসেছে, :applied টা লেখা হয়েছে',
        'module_blocked' => 'বন্ধ সুবিধা ":module" ব্যবহারের চেষ্টা',
    ],
];
