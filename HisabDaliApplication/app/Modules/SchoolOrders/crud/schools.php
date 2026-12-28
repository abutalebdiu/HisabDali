<?php

// M66.03 Schools and institutions that order and take on credit. Generated with: php artisan hisab:crud schools. Changed by hand after that
// (batch 39; keep when regenerating): the school hangs on a customer (party_id, unique), days to pay are the customer's own credit_days,
// Support\Schools is the only writer, who orders is a post in words (never a name or a mobile), a school with lists or orders is closed instead
// of deleted, and what it owes is read from the books by Support\SchoolDues.

return [
    'model' => 'School',
    'table' => 'schools',
    'route' => 'schools',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M66.03',
    'permission' => 'commerce.book_shop.school',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['school', 'college', 'madrasa', 'coaching', 'office', 'other'], 'required' => true, 'default' => 'school', 'filter' => true],
        'eiin' => ['type' => 'text', 'max' => 6, 'searchable' => true],
        'contact_post' => ['type' => 'text', 'max' => 80, 'list' => false],
        'discount_percent' => ['type' => 'percent'],
        'state' => ['type' => 'select', 'options' => ['open', 'closed'], 'required' => true, 'default' => 'open', 'filter' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'স্কুল ও প্রতিষ্ঠান', 'singular' => 'স্কুল', 'fields' => ['kind' => 'কী ধরনের', 'eiin' => 'EIIN (৬ অঙ্ক)', 'contact_post' => 'কে অর্ডার দেন (পদ)', 'discount_percent' => 'সাধারণ ছাড় (%)', 'state' => 'অবস্থা', 'note' => 'নোট'],
            'options' => ['kind' => ['school' => 'স্কুল', 'college' => 'কলেজ', 'madrasa' => 'মাদ্রাসা', 'coaching' => 'কোচিং', 'office' => 'অফিস', 'other' => 'অন্য'], 'state' => ['open' => 'চালু', 'closed' => 'বন্ধ']]],
        'en' => ['title' => 'Schools and institutions', 'singular' => 'School', 'fields' => ['kind' => 'Kind', 'eiin' => 'EIIN (6 digits)', 'contact_post' => 'Who orders (post)', 'discount_percent' => 'Usual discount (%)', 'state' => 'State', 'note' => 'Note'],
            'options' => ['kind' => ['school' => 'School', 'college' => 'College', 'madrasa' => 'Madrasa', 'coaching' => 'Coaching', 'office' => 'Office', 'other' => 'Other'], 'state' => ['open' => 'Open', 'closed' => 'Closed']]],
    ],

    'examples' => [['kind' => 'school', 'contact_post' => 'প্রধান শিক্ষক', 'discount_percent' => '5', 'state' => 'open'], ['kind' => 'madrasa', 'state' => 'open']],
];
