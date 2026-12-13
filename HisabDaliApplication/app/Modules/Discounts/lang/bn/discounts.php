<?php

// M12.05 Discount: words in Bangla. Added by hand.
// msg.over_amount is MSG-M12.05-02 (key core.sales.discount.over_amount in the SRS); MSG-M12.05-01
// (core.sales.discount.over_role_limit) is sales.errors.discount_over_limit in the Sales module.

return [
    'title' => 'ছাড়ের হিসাব',
    'menu' => 'ছাড়ের হিসাব',
    'intro' => 'কোন সময়ে বিক্রিতে কত ছাড় দেওয়া হলো, কে দিলেন, আর তাঁর ছাড়ের সীমা কত। ছাড় বিক্রির আয় থেকেই কমে, আলাদা খরচ হয় না।',
    'from' => 'কবে থেকে',
    'to' => 'কবে পর্যন্ত',
    'person' => 'কে দিলেন',
    'all_people' => 'সবাই',
    'show' => 'দেখুন',
    'system' => 'সিস্টেম',
    'sales_count' => 'মোট বিক্রি',
    'discounted_count' => 'ছাড়সহ বিক্রি',
    'discount_total' => 'মোট ছাড়',
    'discount_percent' => 'বিক্রির কত % ছাড়',
    'by_person' => 'কে কত ছাড় দিলেন',
    'sales_list' => 'ছাড়সহ বিক্রি',
    'empty' => 'এই সময়ে কোনো বিক্রিতে ছাড় নেই।',
    'limit' => 'সীমা',
    'highest' => 'এক বিক্রিতে সর্বোচ্চ',
    'over_limit' => 'এখনকার সীমার বেশি',
    'percent' => ':value%',
    'cols' => [
        'number' => 'নম্বর',
        'date' => 'তারিখ',
        'party' => 'ক্রেতা',
        'by' => 'কে দিলেন',
        'subtotal' => 'ছাড়ের আগে',
        'discount' => 'ছাড়',
        'percent' => '%',
        'sales' => 'বিক্রি',
    ],
    'cash_buyer' => 'নগদ ক্রেতা',
    'owner_role' => 'মালিক',
    'owner_fixed' => ':limit% (সবসময়, বদলানো যায় না)',
    'msg' => [
        'over_amount' => 'ছাড় দামের চেয়ে বেশি হতে পারবে না',
        'server_computed' => 'মোট ছাড় সার্ভার নিজে হিসাব করে; পাঠাবেন না।',
    ],
];
