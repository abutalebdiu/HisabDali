<?php

// M55.03 The account of one tenant. Added by hand (batch 34).
return [
    'title' => 'ভাড়াটিয়ার হিসাব',
    'owes' => 'বাকি :sum',
    'ahead' => 'আগাম :sum',
    'clear' => 'কিছু বাকি নেই',
    'open' => 'যে বিলগুলো বাকি',
    'moves' => 'সব লেখা, নতুনটা আগে',
    'none' => 'এখনো কিছু লেখা নেই।',
    'after' => 'এরপর: :state',
    'of' => ':sum-এর মধ্যে',
    'columns' => ['date' => 'তারিখ', 'what' => 'কী', 'number' => 'নম্বর', 'bill' => 'বিল', 'paid' => 'পাওয়া বা কাটা', 'after' => 'এরপর'],
    'types' => ['rent_bill' => 'বিল', 'rent_take' => 'টাকা পাওয়া গেছে', 'rent_set_off' => 'অগ্রিম থেকে কাটা', 'rent_let_off' => 'মাফ', 'rent_start' => 'হিসাবডালি শুরুর আগের বাকি', 'rent_move' => 'অন্য ইউনিটের হিসাব আনা বা নেওয়া', 'rent_advance' => 'অগ্রিম', 'rent_advance_back' => 'অগ্রিম ফেরত', 'rent_general' => 'সাধারণ পাতার জমা এখানে ধরা হলো', 'other' => 'অন্য লেখা'],
    'audit' => ['exported' => 'ভাড়াটিয়ার হিসাব Excel-এ নেওয়া হলো', 'printed' => 'ভাড়াটিয়ার হিসাব ছাপানো হলো'],
];
