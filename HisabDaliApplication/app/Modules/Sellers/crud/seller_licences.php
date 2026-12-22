<?php

// M15.02 Licences of a seller: one row per licence, type and premises (a
// shop or branch of M14.04, or a place typed by name), retail or wholesale,
// with its number and dates. The paper itself is a document of M34.
// Generated with: php artisan hisab:crud seller_licences. Hand-added after
// generating (keep when regenerating): document upload to M34, admin check
// and status (submitted, approved, rejected, expired, revoked), renewal,
// expiry job, admin queue /admin/seller-licences.

$types = ['trade', 'pesticide', 'seed', 'fertilizer', 'drug', 'vet_drug', 'food', 'other'];

return [
    'model' => 'SellerLicence',
    'table' => 'seller_licences',
    'route' => 'seller_licences',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M15.02',
    'permission' => 'commerce.seller.licence',
    'order_by' => ['expires_on' => 'asc'],

    'fields' => [
        'licence_type' => ['type' => 'select', 'options' => $types, 'required' => true, 'default' => 'trade'],
        'trade_scale' => ['type' => 'select', 'options' => ['retail', 'wholesale', 'both'], 'required' => true, 'default' => 'retail'],
        'outlet_id' => ['type' => 'relation', 'model' => 'Outlet', 'table' => 'pos_outlets', 'help' => true, 'list' => false],
        'premises_name' => ['type' => 'text', 'max' => 120, 'help' => true, 'list' => false],
        'number' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'issuer' => ['type' => 'text', 'max' => 120, 'required' => true, 'searchable' => true, 'help' => true, 'list' => false],
        'issued_on' => ['type' => 'date', 'required' => true, 'list' => false],
        'expires_on' => ['type' => 'plan_date', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['submitted', 'approved', 'rejected', 'expired', 'revoked'], 'required' => true, 'default' => 'submitted', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'লাইসেন্স',
            'singular' => 'লাইসেন্স',
            'fields' => [
                'licence_type' => 'লাইসেন্সের ধরন', 'trade_scale' => 'খুচরা না পাইকারি', 'outlet_id' => 'কোন দোকান বা শাখার',
                'premises_name' => 'দোকান বা জায়গার নাম', 'number' => 'লাইসেন্স নম্বর', 'issuer' => 'কে দিয়েছে',
                'issued_on' => 'দেওয়ার তারিখ', 'expires_on' => 'মেয়াদ শেষ', 'status' => 'অবস্থা',
            ],
            'options' => [
                'licence_type' => ['trade' => 'ট্রেড লাইসেন্স', 'pesticide' => 'বালাইনাশকের লাইসেন্স', 'seed' => 'বীজ ডিলারের নিবন্ধন', 'fertilizer' => 'সার ডিলারের নিবন্ধন', 'drug' => 'ড্রাগ লাইসেন্স', 'vet_drug' => 'পশুর ওষুধের লাইসেন্স', 'food' => 'খাদ্য ব্যবসার লাইসেন্স', 'other' => 'অন্য লাইসেন্স'],
                'trade_scale' => ['retail' => 'খুচরা', 'wholesale' => 'পাইকারি', 'both' => 'দুটোই'],
                'status' => ['submitted' => 'যাচাইয়ের অপেক্ষায়', 'approved' => 'ঠিক আছে', 'rejected' => 'গ্রহণ হয়নি', 'expired' => 'মেয়াদ শেষ', 'revoked' => 'বাতিল'],
            ],
            'help' => [
                'outlet_id' => 'লাইসেন্স একটা দোকান বা জায়গার জন্য। খালি রাখলে ব্যবসার মূল ঠিকানার জন্য ধরা হবে।',
                'premises_name' => 'শাখা তালিকায় না থাকলে লাইসেন্সে লেখা দোকানের নাম দিন।',
                'issuer' => 'যেমন সিটি কর্পোরেশন, ইউনিয়ন পরিষদ, কৃষি সম্প্রসারণ অধিদপ্তর।',
            ],
        ],
        'en' => [
            'title' => 'Licences',
            'singular' => 'Licence',
            'fields' => [
                'licence_type' => 'Type of licence', 'trade_scale' => 'Retail or wholesale', 'outlet_id' => 'For which shop or branch',
                'premises_name' => 'Name of the shop or place', 'number' => 'Licence number', 'issuer' => 'Issued by',
                'issued_on' => 'Issued on', 'expires_on' => 'Valid until', 'status' => 'Status',
            ],
            'options' => [
                'licence_type' => ['trade' => 'Trade licence', 'pesticide' => 'Pesticide licence', 'seed' => 'Seed dealer registration', 'fertilizer' => 'Fertiliser dealer registration', 'drug' => 'Drug licence', 'vet_drug' => 'Animal medicine licence', 'food' => 'Food business licence', 'other' => 'Another licence'],
                'trade_scale' => ['retail' => 'Retail', 'wholesale' => 'Wholesale', 'both' => 'Both'],
                'status' => ['submitted' => 'Waiting for review', 'approved' => 'Checked', 'rejected' => 'Not accepted', 'expired' => 'Expired', 'revoked' => 'Cancelled'],
            ],
            'help' => [
                'outlet_id' => 'A licence is for one shop or place. Leave empty for the business\'s main address.',
                'premises_name' => 'If the branch is not on the list, type the shop name written on the licence.',
                'issuer' => 'For example the city corporation, the union parishad or the Department of Agricultural Extension.',
            ],
        ],
    ],

    'examples' => [
        ['licence_type' => 'trade', 'trade_scale' => 'retail', 'number' => 'TRAD/DNCC/012345/2026', 'issuer' => 'ঢাকা উত্তর সিটি কর্পোরেশন', 'issued_on' => '2026-07-01', 'expires_on' => '2027-06-30'],
        ['licence_type' => 'pesticide', 'trade_scale' => 'both', 'number' => 'PEST-5521', 'issuer' => 'কৃষি সম্প্রসারণ অধিদপ্তর', 'issued_on' => '2026-01-10', 'expires_on' => '2027-12-31'],
    ],

    'menu' => false, // PanelMenu links it only when M15 is on (shared.md)
];
