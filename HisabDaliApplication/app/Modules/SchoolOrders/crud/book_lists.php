<?php

// M66.03 The book list of a class of a school: goods with how many for one pupil. Generated with: php artisan hisab:crud book_lists. Changed by
// hand after that (batch 39; keep when regenerating): school_id, the lines (book_list_lines) come in the same form, Support\BookLists is the only
// writer, one list for a school, class, year and section, and no list is ever proposed.

return [
    'model' => 'BookList',
    'table' => 'book_lists',
    'route' => 'book_lists',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M66.03',
    'permission' => 'commerce.book_shop.school',
    'menu' => false,
    'order_by' => ['year' => 'desc'],

    'fields' => [
        'class_key' => ['type' => 'select', 'options' => ['child', 'c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7', 'c8', 'c9', 'c10', 'c11', 'c12', 'admission', 'job', 'other'], 'required' => true, 'filter' => true],
        'year' => ['type' => 'integer', 'min' => 2000, 'max' => 2100, 'required' => true],
        'section' => ['type' => 'text', 'max' => 60, 'searchable' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বইয়ের তালিকা', 'singular' => 'বইয়ের তালিকা', 'fields' => ['class_key' => 'শ্রেণি', 'year' => 'সাল', 'section' => 'শাখা বা বিভাগ', 'note' => 'নোট'],
            'options' => ['class_key' => ['child' => 'শিশু শ্রেণি', 'c1' => '১ম শ্রেণি', 'c2' => '২য় শ্রেণি', 'c3' => '৩য় শ্রেণি', 'c4' => '৪র্থ শ্রেণি', 'c5' => '৫ম শ্রেণি', 'c6' => '৬ষ্ঠ শ্রেণি', 'c7' => '৭ম শ্রেণি', 'c8' => '৮ম শ্রেণি', 'c9' => '৯ম শ্রেণি', 'c10' => '১০ম শ্রেণি', 'c11' => '১১শ শ্রেণি', 'c12' => '১২শ শ্রেণি', 'admission' => 'ভর্তি', 'job' => 'চাকরি', 'other' => 'অন্য']]],
        'en' => ['title' => 'Book lists', 'singular' => 'Book list', 'fields' => ['class_key' => 'Class', 'year' => 'Year', 'section' => 'Section or group', 'note' => 'Note'],
            'options' => ['class_key' => ['child' => 'Pre-school', 'c1' => 'Class 1', 'c2' => 'Class 2', 'c3' => 'Class 3', 'c4' => 'Class 4', 'c5' => 'Class 5', 'c6' => 'Class 6', 'c7' => 'Class 7', 'c8' => 'Class 8', 'c9' => 'Class 9', 'c10' => 'Class 10', 'c11' => 'Class 11', 'c12' => 'Class 12', 'admission' => 'Admission', 'job' => 'Job tests', 'other' => 'Other']]],
    ],

    'examples' => [['class_key' => 'c6', 'year' => 2027], ['class_key' => 'c9', 'year' => 2027, 'section' => 'বিজ্ঞান']],
];
