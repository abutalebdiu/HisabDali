<?php

// M10.03 Link a party to a platform account (অ্যাপে যুক্ত): requests a
// business sends to a party's number, the person's answer in their own
// account and the business's confirmation (SRS R1 Part 4a M10.03).
// Generated with: php artisan hisab:crud party_links. Hand-added after
// generating (keep when regenerating): no add form of its own (sent from
// the party page, section "অ্যাপে যুক্ত"); the list shows the business's
// requests and links; the person's side lives on the website account area
// (/account/party-links); mobile_hash is the HMAC of the party's number, so
// the business never learns whether the number has an account; status
// changes only through PartyLinks (pending, accepted, refused, expired,
// cancelled, linked, ended), with a daily expiry job.

return [
    'model' => 'PartyLink',
    'table' => 'party_links',
    'route' => 'party_links',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M10.03',
    'permission' => 'core.party.party',
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['pending', 'accepted', 'refused', 'expired', 'cancelled', 'linked', 'ended'], 'required' => true, 'default' => 'pending', 'form' => false],
        'allow_statement' => ['type' => 'boolean', 'default' => true],
        'expires_at' => ['type' => 'date', 'form' => false],
        'end_reason' => ['type' => 'text', 'max' => 40, 'form' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => [
            'title' => 'অ্যাপে যুক্ত পার্টি',
            'singular' => 'অ্যাপে যুক্ত করার অনুরোধ',
            'fields' => [
                'party_id' => 'পার্টি',
                'status' => 'অবস্থা',
                'allow_statement' => 'হিসাব দেখতে দিন',
                'expires_at' => 'শেষ সময়',
                'end_reason' => 'বাদের কারণ',
            ],
            'options' => [
                'status' => ['pending' => 'অপেক্ষায়', 'accepted' => 'রাজি হয়েছেন', 'refused' => 'অপেক্ষায়', 'expired' => 'সাড়া পাওয়া যায়নি', 'cancelled' => 'বাতিল', 'linked' => 'যাচাই করা', 'ended' => 'যোগ বাদ'],
            ],
        ],
        'en' => [
            'title' => 'Parties linked in the app',
            'singular' => 'Link request',
            'fields' => [
                'party_id' => 'Party',
                'status' => 'Status',
                'allow_statement' => 'Let them see their account',
                'expires_at' => 'Expires',
                'end_reason' => 'Why it ended',
            ],
            'options' => [
                'status' => ['pending' => 'Waiting', 'accepted' => 'Agreed', 'refused' => 'Waiting', 'expired' => 'No answer', 'cancelled' => 'Cancelled', 'linked' => 'Verified', 'ended' => 'Link ended'],
            ],
        ],
    ],
    'examples' => [
        ['status' => 'pending', 'allow_statement' => true],
        ['status' => 'linked', 'allow_statement' => false],
    ],

    'menu' => false,
];
