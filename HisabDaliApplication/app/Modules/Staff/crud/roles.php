<?php

// M02.03 Roles and permissions (SRS R1 Part 2a, PG-W21 "Roles" tab).
// Business panel. Every business starts with Owner (locked) and the three
// templates Manager, Data entry and Viewer (Permissions::TEMPLATE_ROLES).
// Generated with: php artisan hisab:crud roles. Hand-added after generating
// (keep when regenerating): the permission checklist (role_permissions),
// the locked Owner role, "in use" delete refusal, at most 20 roles,
// Role::options() and optionLabel().

return [
    'model' => 'Role',
    // Used by other modules too, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'roles',
    'route' => 'roles',
    'area' => 'panel',
    'scope' => 'business',
    'permission' => 'core.business.role',
    'module' => 'M02.03',
    'order_by' => ['is_system' => 'desc', 'name_bn' => 'asc'],

    'fields' => [
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'unique' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'searchable' => true, 'list' => false],
        // owner / manager / data_entry / viewer for the system roles, empty for custom ones.
        'key' => ['type' => 'code', 'max' => 40, 'form' => false, 'list' => false],
        'is_system' => ['type' => 'boolean', 'form' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ভূমিকা',
            'singular' => 'ভূমিকা',
            'fields' => [
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'key' => 'কোড',
                'is_system' => 'শুরু থেকে আছে',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'ভূমিকা ঠিক করে কে কী দেখবে আর কী করবে। মালিক সব পারেন। নিজের মতো নতুন ভূমিকা বানাতে পারেন।',
            'permissions' => 'অনুমতি',
            'permissions_help' => 'যা যা করতে দেবেন তাতে টিক দিন। তালা চিহ্ন দেওয়া কাজগুলো শুধু মালিক পারেন।',
            'owner_only' => 'শুধু মালিক',
            'all_in_group' => 'সব',
            'members' => 'কর্মী',
            'members_count' => ':count জন',
            'keys_count' => ':count / :total',
            'owner_all' => 'সব অনুমতি (বদলানো যায় না)',
            'owner_locked' => 'মালিকের ভূমিকা বদলানো বা মুছে ফেলা যায় না।',
            'in_use' => 'এই ভূমিকায় :count জন কর্মী আছেন। আগে তাদের অন্য ভূমিকা দিন।',
            'last_role' => 'অন্য কোনো ভূমিকা নেই, তাই এটা মুছে ফেলা যাবে না।',
            'too_many' => 'একটা ব্যবসায় সর্বোচ্চ :max টা ভূমিকা রাখা যায়।',
            'bad_permission' => 'এই অনুমতি এই ভূমিকায় দেওয়া যায় না।',
            'copy_from' => 'যেটা থেকে শুরু করবেন',
            'start_empty' => 'খালি থেকে',
            'who' => 'এই ভূমিকায় যারা আছেন',
            'nobody' => 'এখনো কেউ নেই।',
            'system_badge' => 'শুরু থেকে',
        ],
        'en' => [
            'title' => 'Roles',
            'singular' => 'Role',
            'fields' => [
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'key' => 'Code',
                'is_system' => 'Built in',
            ],
            // Hand-added messages (kept when the definition is regenerated).
            'intro' => 'A role decides who sees and does what. The owner can do everything. You can make your own roles.',
            'permissions' => 'Permissions',
            'permissions_help' => 'Tick what this role may do. Items with a lock are for the owner only.',
            'owner_only' => 'Owner only',
            'all_in_group' => 'All',
            'members' => 'Staff',
            'members_count' => ':count',
            'keys_count' => ':count of :total',
            'owner_all' => 'Every permission (can\'t be changed)',
            'owner_locked' => 'The owner role can\'t be changed or deleted.',
            'in_use' => ':count staff members have this role. Give them another role first.',
            'last_role' => 'There is no other role, so this one can\'t be deleted.',
            'too_many' => 'A business can have at most :max roles.',
            'bad_permission' => 'This permission can\'t be given to this role.',
            'copy_from' => 'Start from',
            'start_empty' => 'Empty',
            'who' => 'People with this role',
            'nobody' => 'Nobody yet.',
            'system_badge' => 'Built in',
        ],
    ],

    'examples' => [
        ['name_bn' => 'ক্যাশিয়ার', 'name_en' => 'Cashier'],
        ['name_bn' => 'গুদাম রক্ষক', 'name_en' => 'Store keeper'],
    ],
];
