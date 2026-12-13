<?php

// M04.01 / M04.05 Seasons (SRS R1 Part 2a M04.01 season list, FR-M04.01-03/04;
// M04.05 Bangla months). Six fixed keys: the three main seasons rabi, kharif1,
// kharif2 (Plan rule 20: keys never change) and the three rice seasons boro,
// aus, aman that sit inside them. Each has a start and an end Bangla month.
// Generated with: php artisan hisab:crud crop_seasons, then hand-edited: no
// add and no delete (the keys come from the seeder), the routes are
// admin.crops.seasons.index / edit / update, months picked from the 12
// Bangla months, Season::forDate() reads the months of the main seasons.

return [
    'model' => 'Season',
    // Crop cycles take their default season from here, so the model stays in app/Models.
    'shared_model' => true,
    'table' => 'seasons',
    'route' => 'crop_seasons',
    'area' => 'admin',
    'module' => 'M04.01',
    'permission' => 'admin.master_data',
    'menu' => false,
    'order_by' => ['sort' => 'asc'],

    'fields' => [
        'key' => ['type' => 'code', 'max' => 20, 'required' => true, 'unique' => true, 'editable' => false, 'searchable' => true],
        'name_bn' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        'name_en' => ['type' => 'text', 'max' => 60, 'required' => true, 'searchable' => true],
        // main = rabi, kharif1, kharif2; rice = boro, aus, aman (set by the seeder).
        'kind' => ['type' => 'select', 'options' => ['main', 'rice'], 'form' => false, 'default' => 'main'],
        // 1 = বৈশাখ ... 12 = চৈত্র (M04.05). A season may run past চৈত্র into বৈশাখ.
        'start_month' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'required' => true, 'help' => true],
        'end_month' => ['type' => 'integer', 'min' => 1, 'max' => 12, 'required' => true],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'sort' => ['type' => 'integer', 'min' => 0, 'max' => 32767, 'required' => true, 'default' => 0],
    ],

    'labels' => [
        'bn' => [
            'title' => 'মৌসুম',
            'singular' => 'মৌসুম',
            'fields' => [
                'key' => 'কোড',
                'name_bn' => 'নাম (বাংলা)',
                'name_en' => 'নাম (ইংরেজি)',
                'kind' => 'ধরন',
                'start_month' => 'শুরুর মাস',
                'end_month' => 'শেষের মাস',
                'notes' => 'নোট',
                'sort' => 'ক্রম',
            ],
            'options' => [
                'kind' => ['main' => 'মূল মৌসুম', 'rice' => 'ধানের মৌসুম'],
            ],
            'help' => [
                'start_month' => 'বাংলা মাস। মূল মৌসুমের মাস দেখে ফর্মে আজকের মৌসুম নিজে থেকে বসে।',
            ],
        ],
        'en' => [
            'title' => 'Seasons',
            'singular' => 'Season',
            'fields' => [
                'key' => 'Code',
                'name_bn' => 'Name (Bangla)',
                'name_en' => 'Name (English)',
                'kind' => 'Kind',
                'start_month' => 'Start month',
                'end_month' => 'End month',
                'notes' => 'Notes',
                'sort' => 'Sort order',
            ],
            'options' => [
                'kind' => ['main' => 'Main season', 'rice' => 'Rice season'],
            ],
            'help' => [
                'start_month' => 'Bangla month. Forms pick today\'s season from the months of the main seasons.',
            ],
        ],
    ],

    'examples' => [
        ['key' => 'rabi', 'name_bn' => 'রবি', 'name_en' => 'Rabi', 'start_month' => 7, 'end_month' => 11, 'sort' => 10],
        ['key' => 'kharif1', 'name_bn' => 'খরিফ-১', 'name_en' => 'Kharif-1', 'start_month' => 12, 'end_month' => 3, 'sort' => 20],
    ],
];
