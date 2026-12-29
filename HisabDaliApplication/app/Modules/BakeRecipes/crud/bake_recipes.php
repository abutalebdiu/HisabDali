<?php

// M67.01 Recipes of a bakery: so much of one good. Generated with: php artisan hisab:crud bake_recipes. Changed by hand after that
// (batch 40; keep when regenerating): item_id is one of the made goods, the materials stand in bake_recipe_lines, a change after use
// makes a new version (version, state used or old), Support\Recipes is the only writer, a recipe is never deleted, only put away.

return [
    'model' => 'BakeRecipe',
    'table' => 'bake_recipes',
    'route' => 'bake_recipes',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M67.01',
    'permission' => 'commerce.bakery.recipe',
    'menu' => false,
    'order_by' => ['created_at' => 'asc'],

    'fields' => [
        'yield_qty' => ['type' => 'quantity', 'required' => true],
        'method' => ['type' => 'longtext', 'max' => 2000, 'searchable' => true, 'list' => false],
    ],

    'labels' => [
        'bn' => ['title' => 'রেসিপি', 'singular' => 'রেসিপি', 'fields' => ['yield_qty' => 'কত বানাতে', 'method' => 'কীভাবে বানায়']],
        'en' => ['title' => 'Recipes', 'singular' => 'Recipe', 'fields' => ['yield_qty' => 'For how much', 'method' => 'How it is made']],
    ],

    'examples' => [
        ['yield_qty' => 100, 'method' => 'নমুনা'],
        ['yield_qty' => 10],
    ],
];
