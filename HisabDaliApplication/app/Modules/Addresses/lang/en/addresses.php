<?php

// M03.10 Saved addresses: words in English. In the shape of "php artisan hisab:crud addresses", written by hand (batch 13).

return [
    'title' => 'My addresses',
    'singular' => 'Address',
    'intro' => 'Home, shop, office: save them once and pick one with a tap when you order.',
    'back' => 'My account',
    'add' => 'New address',
    'edit' => 'Change address',
    'edit_short' => 'Change',
    'manage' => 'See and change addresses',
    'save' => 'Save',
    'cancel' => 'Go back',
    'delete' => 'Delete',
    'delete_confirm' => 'Delete the address ":label"? The address written on earlier orders does not change.',
    'default' => 'Default',
    'make_default' => 'Make default',
    'empty' => 'No saved address yet.',
    'first_is_default' => 'Your first address becomes the default one.',
    'numbered' => 'Address :number',
    'limit_note' => 'You can save at most :max addresses.',
    'full' => 'You can save at most :max addresses. Delete one to add another.',
    'saved' => 'The address ":label" is saved.',
    'made_default' => '":label" is your default address now.',
    'deleted' => 'The address ":label" is deleted.',
    'invalid' => 'Some fields need fixing.',
    'fields' => [
        'label' => 'Name',
        'district' => 'District',
        'upazila' => 'Upazila / City Corporation',
        'address_line' => 'Address',
        'is_default' => 'This is my default address',
    ],
    'help' => [
        'label' => 'For example: Home, Shop, Office.',
        'address_line' => 'House, road, village or area, and what is near it.',
        'is_default' => 'This address is filled in when you order.',
    ],
    'audit' => [
        'created' => 'Saved address added: :label',
        'updated' => 'Saved address changed: :label',
        'deleted' => 'Saved address deleted: :label',
    ],
];
