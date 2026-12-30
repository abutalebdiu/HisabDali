<?php

// M81.16 Places of an office or institution that books services. The generator (php artisan hisab:crud service_office_places) knows only
// the panel and the admin area, so the pages were written by hand in its shape for the website's account area
// (/account/service_offices/{office}/places, routes account.service_offices.places.*), as those of M03.10 (Addresses). Not in this
// definition: service_office_id, the upazila checked against its district, the limit, the contact out of the people of the office, only
// for who manages it, "off the list" in place of deleting, and audit events without the address line. Batch 48.

return [
    'model' => 'OfficePlace',
    'table' => 'service_office_places',
    'route' => 'service_office_places',
    'area' => 'panel',
    'menu' => false,
    'module' => 'M81.16',
    'order_by' => ['label' => 'asc'],

    'fields' => [
        'label' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true, 'help' => true],
        'district' => ['type' => 'text', 'max' => 40, 'required' => true],
        'upazila' => ['type' => 'text', 'max' => 80, 'required' => true, 'searchable' => true],
        'address_line' => ['type' => 'text', 'max' => 300, 'required' => true, 'searchable' => true, 'help' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'জায়গা / শাখা', 'singular' => 'জায়গা', 'fields' => ['label' => 'নাম', 'district' => 'জেলা', 'upazila' => 'উপজেলা / সিটি কর্পোরেশন', 'address_line' => 'ঠিকানা'], 'options' => [], 'help' => ['label' => 'যেমন: গুলশান শাখা', 'address_line' => 'বাড়ি, রাস্তা, কত তলা।']],
        'en' => ['title' => 'Places', 'singular' => 'Place', 'fields' => ['label' => 'Name', 'district' => 'District', 'upazila' => 'Upazila / City Corporation', 'address_line' => 'Address'], 'options' => [], 'help' => ['label' => 'For example: Gulshan branch', 'address_line' => 'House, road, which floor.']],
    ],

    'examples' => [
        ['label' => 'গুলশান শাখা', 'district' => 'dhaka', 'upazila' => 'ঢাকা উত্তর সিটি কর্পোরেশন', 'address_line' => 'বাড়ি ১২, রোড ৩, ২য় তলা'],
    ],
];
