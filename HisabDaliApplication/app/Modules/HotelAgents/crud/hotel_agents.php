<?php

// M69.05 Online agents that send guests to a hotel. Generated with: php artisan hisab:crud hotel_agents. Changed by hand after that (batch 41;
// keep when regenerating): the agent hangs on a party (party_id, unique) whose name and mobile stay there, percent is typed as 12.5 and kept
// as hundredths of a percent, nothing is proposed, Support\Agents is the only writer, one with bookings is closed instead of deleted, and
// what it owes and is owed is read from the books by Support\AgentBook.

return [
    'model' => 'HotelAgent',
    'table' => 'hotel_agents',
    'route' => 'hotel_agents',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M69.05',
    'permission' => 'service.hotel.agent',
    'menu' => false,
    'order_by' => ['created_at' => 'desc'],

    'fields' => [
        'percent' => ['type' => 'percent'],
        'base' => ['type' => 'select', 'options' => ['rooms', 'all'], 'required' => true, 'default' => 'rooms'],
        'taker' => ['type' => 'select', 'options' => ['hotel', 'agent'], 'required' => true, 'default' => 'hotel', 'filter' => true],
        'state' => ['type' => 'select', 'options' => ['open', 'closed'], 'required' => true, 'default' => 'open', 'filter' => true],
        'note' => ['type' => 'text', 'max' => 200, 'list' => false, 'searchable' => true],
    ],

    'labels' => [
        'bn' => ['title' => 'অনলাইন এজেন্ট', 'singular' => 'এজেন্ট', 'fields' => ['percent' => 'কমিশন (%)', 'base' => 'কীসের ওপর কমিশন', 'taker' => 'অতিথির টাকা কে নেয়', 'state' => 'অবস্থা', 'note' => 'নোট'],
            'options' => ['base' => ['rooms' => 'শুধু রুম ভাড়া', 'all' => 'রুম ও বাকি সব'], 'taker' => ['hotel' => 'হোটেল নেয়', 'agent' => 'এজেন্ট নেয়'], 'state' => ['open' => 'চালু', 'closed' => 'বন্ধ']]],
        'en' => ['title' => 'Online agents', 'singular' => 'Agent', 'fields' => ['percent' => 'Commission (%)', 'base' => 'Commission on what', 'taker' => 'Who takes the money of the guest', 'state' => 'State', 'note' => 'Note'],
            'options' => ['base' => ['rooms' => 'Rooms only', 'all' => 'Rooms and the rest'], 'taker' => ['hotel' => 'The hotel', 'agent' => 'The agent'], 'state' => ['open' => 'Open', 'closed' => 'Closed']]],
    ],

    'examples' => [['percent' => '10', 'base' => 'rooms', 'taker' => 'hotel', 'state' => 'open'], ['base' => 'rooms', 'taker' => 'agent', 'state' => 'open']],
];
