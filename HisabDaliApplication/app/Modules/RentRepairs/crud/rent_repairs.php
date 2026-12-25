<?php

// M55.06 Repairs of a landlord's houses.
// Generated with: php artisan hisab:crud rent_repairs. Changed by hand after that (batch 34; keep when regenerating): Support\Repairs is the only
// writer, what is wrong and the sum asked from a tenant are encrypted, costs are expense vouchers beside it, pictures lie on the private disk.

return [
    'model' => 'RentRepair',
    'table' => 'rent_repairs',
    'route' => 'rent_repairs',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M55.06',
    'permission' => 'home.rent.repair',
    'menu' => false,
    'order_by' => ['asked_on' => 'desc'],

    'fields' => [
        'kind' => ['type' => 'select', 'options' => ['water', 'power', 'paint', 'door', 'roof', 'lift', 'clean', 'other'], 'required' => true, 'default' => 'water'],
        'words' => ['type' => 'text', 'max' => 500, 'required' => true, 'searchable' => true],
        'asked_on' => ['type' => 'date', 'required' => true],
        'state' => ['type' => 'select', 'options' => ['open', 'running', 'done'], 'required' => true, 'default' => 'open'],
        'done_on' => ['type' => 'date'],
        'payer' => ['type' => 'select', 'options' => ['owner', 'tenant'], 'required' => true, 'default' => 'owner'],
    ],

    'labels' => [
        'bn' => ['title' => 'মেরামত', 'singular' => 'মেরামত',
            'fields' => ['kind' => 'কী ধরনের', 'words' => 'কী হয়েছে', 'asked_on' => 'কবে জানা গেল', 'state' => 'এখন কী অবস্থা', 'done_on' => 'কবে শেষ হলো', 'payer' => 'খরচ কে দেবেন'],
            'options' => ['kind' => ['water' => 'পানির লাইন', 'power' => 'বিদ্যুৎ', 'paint' => 'রং', 'door' => 'দরজা-জানালা', 'roof' => 'ছাদ', 'lift' => 'লিফট', 'clean' => 'পরিষ্কার', 'other' => 'অন্য'],
                'state' => ['open' => 'করতে হবে', 'running' => 'কাজ চলছে', 'done' => 'হয়ে গেছে'], 'payer' => ['owner' => 'আমি', 'tenant' => 'ভাড়াটিয়া']]],
        'en' => ['title' => 'Repairs', 'singular' => 'Repair',
            'fields' => ['kind' => 'What kind', 'words' => 'What is wrong', 'asked_on' => 'Known since', 'state' => 'How it stands', 'done_on' => 'Finished on', 'payer' => 'Who pays'],
            'options' => ['kind' => ['water' => 'Water line', 'power' => 'Electricity', 'paint' => 'Paint', 'door' => 'Doors and windows', 'roof' => 'Roof', 'lift' => 'Lift', 'clean' => 'Cleaning', 'other' => 'Other'],
                'state' => ['open' => 'To be done', 'running' => 'Being done', 'done' => 'Done'], 'payer' => ['owner' => 'I do', 'tenant' => 'The tenant']]],
    ],

    'examples' => [
        ['kind' => 'water', 'words' => 'রান্নাঘরের কল দিয়ে পানি পড়ে', 'state' => 'open', 'payer' => 'owner'],
        ['kind' => 'door', 'words' => 'বারান্দার দরজার কাচ বদল', 'state' => 'done', 'payer' => 'tenant'],
    ],
];
