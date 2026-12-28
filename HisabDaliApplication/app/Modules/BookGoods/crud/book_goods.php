<?php

// M66.01 Goods of a shop of books and stationery: what it has to know of an item (M09) beside the item itself: author, publisher, class,
// subject, edition, ISBN, printed price. Generated with: php artisan hisab:crud book_goods. Changed by hand after that (batch 39; keep when
// regenerating): the item is item_id (unique), made in the same form by Items\Support\ItemBook, Support\BookShelf is the only writer, isbn_odd
// and newer_item_id, printed_paisa in whole paisa, pages are addressed by the item (/panel/book_goods/{good}).

return [
    'model' => 'BookGood',
    'table' => 'book_goods',
    'route' => 'book_goods',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M66.01',
    'permission' => 'core.inventory.item',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['book', 'guide', 'story', 'religious', 'exercise_book', 'pen_pencil', 'art', 'school_thing', 'other'], 'required' => true, 'default' => 'book'],
        'author' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'publisher' => ['type' => 'text', 'max' => 100, 'searchable' => true],
        'class_key' => ['type' => 'select', 'options' => ['child', 'c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7', 'c8', 'c9', 'c10', 'c11', 'c12', 'admission', 'job', 'other']],
        'subject' => ['type' => 'text', 'max' => 80],
        'edition' => ['type' => 'text', 'max' => 40, 'list' => false],
        'year' => ['type' => 'integer', 'min' => 1900, 'max' => 2100],
        'isbn' => ['type' => 'text', 'max' => 20, 'searchable' => true, 'list' => false],
        'printed_paisa' => ['type' => 'integer', 'min' => 0, 'max' => 100000000, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বই ও স্টেশনারি', 'singular' => 'বই বা পণ্য', 'fields' => ['kind' => 'কী জিনিস', 'author' => 'লেখক', 'publisher' => 'প্রকাশক', 'class_key' => 'শ্রেণি', 'subject' => 'বিষয়', 'edition' => 'সংস্করণ', 'year' => 'সাল', 'isbn' => 'ISBN', 'printed_paisa' => 'গায়ের দাম'],
            'options' => ['kind' => ['book' => 'বই', 'guide' => 'সহায়ক বই', 'story' => 'গল্প ও উপন্যাস', 'religious' => 'ধর্মীয় বই', 'exercise_book' => 'খাতা', 'pen_pencil' => 'কলম ও পেন্সিল', 'art' => 'আঁকার জিনিস', 'school_thing' => 'স্কুলের জিনিস', 'other' => 'অন্য'],
                'class_key' => ['child' => 'শিশু', 'c1' => '১ম', 'c2' => '২য়', 'c3' => '৩য়', 'c4' => '৪র্থ', 'c5' => '৫ম', 'c6' => '৬ষ্ঠ', 'c7' => '৭ম', 'c8' => '৮ম', 'c9' => '৯ম', 'c10' => '১০ম', 'c11' => '১১শ', 'c12' => '১২শ', 'admission' => 'ভর্তি', 'job' => 'চাকরি', 'other' => 'অন্য']]],
        'en' => ['title' => 'Books and stationery', 'singular' => 'Book or good', 'fields' => ['kind' => 'What it is', 'author' => 'Author', 'publisher' => 'Publisher', 'class_key' => 'Class', 'subject' => 'Subject', 'edition' => 'Edition', 'year' => 'Year', 'isbn' => 'ISBN', 'printed_paisa' => 'Printed price'],
            'options' => ['kind' => ['book' => 'Book', 'guide' => 'Guide book', 'story' => 'Stories and novels', 'religious' => 'Religious book', 'exercise_book' => 'Exercise book', 'pen_pencil' => 'Pens and pencils', 'art' => 'Art things', 'school_thing' => 'School things', 'other' => 'Other'],
                'class_key' => ['child' => 'Pre-school', 'c1' => 'Class 1', 'c2' => 'Class 2', 'c3' => 'Class 3', 'c4' => 'Class 4', 'c5' => 'Class 5', 'c6' => 'Class 6', 'c7' => 'Class 7', 'c8' => 'Class 8', 'c9' => 'Class 9', 'c10' => 'Class 10', 'c11' => 'Class 11', 'c12' => 'Class 12', 'admission' => 'Admission', 'job' => 'Job tests', 'other' => 'Other']]],
    ],

    'examples' => [
        ['kind' => 'book', 'author' => 'নমুনা লেখক', 'publisher' => 'নমুনা প্রকাশনী', 'class_key' => 'c6', 'subject' => 'গণিত', 'year' => 2026],
        ['kind' => 'exercise_book', 'publisher' => 'নমুনা কাগজ'],
    ],
];
