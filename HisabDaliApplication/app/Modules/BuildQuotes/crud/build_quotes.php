<?php

// M64.05 What a quotation for a big order of building materials has beside an ordinary one: the work, the site, who carries, how long the price is held.
// Generated with: php artisan hisab:crud build_quotes. Changed by hand after that (batch 39; keep when regenerating): one row beside one
// quotation of M12.07 (quotation_id unique), goods, prices, sending, answer, order and invoice are those of Quotations, Support\Quotes is
// the only writer, and there is no delete (a quotation is cancelled or lost with a reason).

return [
    'model' => 'BuildQuote',
    'table' => 'build_quotes',
    'route' => 'build_quotes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M64.05',
    'permission' => 'core.sales.quotation',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'work' => ['type' => 'text', 'max' => 120, 'searchable' => true],
        'carrying' => ['type' => 'select', 'options' => ['with_us', 'own', 'open'], 'required' => true, 'default' => 'open', 'filter' => true],
        'hold_days' => ['type' => 'integer', 'required' => true],
        'reprice' => ['type' => 'boolean', 'default' => true],
        'loading' => ['type' => 'text', 'max' => 200, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'বড় অর্ডারের কোটেশন', 'singular' => 'কোটেশন', 'fields' => ['work' => 'কোন কাজ', 'carrying' => 'গাড়ি কার', 'hold_days' => 'দাম কয় দিন ধরা থাকবে', 'reprice' => 'কোম্পানি দাম বদলালে দাম আবার ঠিক হবে', 'loading' => 'ওঠানো-নামানো'], 'options' => ['carrying' => ['with_us' => 'আমাদের গাড়ি', 'own' => 'গ্রাহকের নিজের গাড়ি', 'open' => 'এখনো ঠিক হয়নি']]],
        'en' => ['title' => 'Quotations for big orders', 'singular' => 'Quotation', 'fields' => ['work' => 'Which work', 'carrying' => 'Whose vehicle', 'hold_days' => 'Days the price is held', 'reprice' => 'If the company changes its price, the price is set again', 'loading' => 'Loading and unloading'], 'options' => ['carrying' => ['with_us' => 'Our vehicle', 'own' => 'The customer brings a vehicle', 'open' => 'Not agreed yet']]],
    ],

    'examples' => [['work' => '৬ তলা ভবন (নমুনা)', 'carrying' => 'open', 'hold_days' => 7], ['work' => 'সীমানা দেয়াল (নমুনা)', 'carrying' => 'own', 'hold_days' => 3]],
];
