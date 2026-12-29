<?php

// M33.01 Asset register. Messages: SRS Part 3a M33.01 §5.
return [
    'title' => 'Assets',
    'intro' => 'Land, machines, ponds, stores, vehicles — what the work is done with. Each has its own code.',
    'new' => 'New asset',
    'edit' => 'Edit',
    'save' => 'Save',
    'back' => 'Back',
    'all' => 'All',
    'delete' => 'Delete',
    'restore' => 'Make active again',
    'close' => 'Close it',
    'close_title' => 'Archive, sell or retire',
    'close_in_use' => 'It is still in use; finish those first.',
    'added_on' => 'Added on',
    'new_party' => '+ New party',
    'none_yet' => 'No assets yet',
    'search_placeholder' => 'Search by name or code',
    'section_info' => 'Details',
    'section_place' => 'Where',
    'section_type' => ':type details',
    'code_help' => 'The code is given when you save, for example MC-001.',
    'in_use_title' => 'Where it is in use now',
    'cost_badge' => 'Information only, not in the books',
    'confirm_title' => 'Check before saving',
    'confirm_yes' => 'Yes, save',
    'delete_confirm' => 'Delete ":name"? This cannot be undone.',
    'delete_help' => 'It cannot be deleted if it has past records; archive it then.',

    'filters' => [
        'active' => 'Active',
        'inactive' => 'Closed',
    ],

    'fields' => [
        'asset_type' => 'Type',
        'code' => 'Code',
        'name' => 'Name',
        'ownership' => 'Held as',
        'owner_party_id' => 'Held from',
        'purchase_date' => 'Purchase date',
        'purchase_cost' => 'Purchase cost (৳)',
        'district_id' => 'District',
        'upazila_id' => 'Upazila',
        'union_id' => 'Union',
        'village_id' => 'Village',
        'address' => 'Address',
        'notes' => 'Note',
        'status' => 'Status',
        'status_reason' => 'Reason',
        'status_on' => 'Date',
    ],

    'help' => [
        'name' => 'For example: irrigation pump, power tiller',
        'owner_party_id' => 'Whom it is leased, sharecropped or hired from',
        'status_reason' => 'Give a reason when sold or retired',
    ],

    'ownerships' => [
        'own' => 'Own',
        'lease' => 'Leased in',
        'borga' => 'Borga (sharecropped)',
        'hired' => 'Hired in',
    ],

    'statuses' => [
        'active' => 'Active',
        'sold' => 'Sold',
        'retired' => 'Retired',
        'archived' => 'Archived',
    ],

    'close_as' => [
        'archived' => 'Archive (no longer used)',
        'sold' => 'I sold it',
        'retired' => 'Broken or retired',
    ],

    'status_done' => [
        'archived' => '":name" has been archived; its past records stay',
        'sold' => '":name" marked as sold; its past records stay',
        'retired' => '":name" retired; its past records stay',
    ],

    'types' => [
        'land' => 'Land plot',
        'pond' => 'Pond',
        'machine' => 'Machine',
        'vehicle' => 'Vehicle',
        'building' => 'Building',
        'store' => 'Store building',
        'animal' => 'Animal',
        'flat' => 'Flat',
        'rent_house' => 'House to let',
        'rent_unit' => 'Flat or unit to let',
        'hotel_room' => 'Room of a hotel', // batch 41
        'event_gear' => 'Things of a decorator',
        'animal_group' => 'Animal group',
        'equipment' => 'Equipment',
        'other' => 'Other',
    ],

    'uses' => [
        'status' => 'status: :status',
        'schedules' => ':n active reminders or task lists',
    ],

    'saved' => ':code ":name" has been saved',
    'name_exists' => 'Another :type called ":name" already exists',
    'counterparty_required' => 'Choose whom it is held from',
    'cost_info_only' => 'The cost is kept for information only; use "Purchase" or "Opening balance" to put it in the books',
    'in_use' => '":name" is still in use: :uses. It can be archived when these are finished.',
    'delete_blocked' => 'It has past records, so it cannot be deleted. Archive it instead.',
    'cost_cleared' => 'The purchase cost is kept only for owned assets; it will be cleared. OK?',
    'not_active' => 'It is already closed',
    'restored' => '":name" is active again',
    'deleted' => '":name" has been deleted',

    'audit' => [
        'created' => 'Asset added: :code :name',
        'updated' => 'Asset changed: :code :name',
        'archived' => 'Asset archived: :code :name',
        'sold' => 'Asset sold: :code :name',
        'retired' => 'Asset retired: :code :name',
        'restored' => 'Asset made active again: :code :name',
        'deleted' => 'Asset deleted: :code :name',
    ],
];
