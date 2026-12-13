<?php

namespace App\Modules\Forms\Support;

/**
 * M31.07 Form builder settings, from config('hisabdali.forms.*') with these
 * defaults. Added by hand (batch 8). The lead copies DEFAULTS into
 * config/hisabdali.php under 'forms'.
 *
 *     FormSettings::get('more_after')   // 4
 */
final class FormSettings
{
    public const DEFAULTS = [
        // Bumped when the JSON shape of a form schema changes (the app checks it).
        'schema_version' => 1,
        // FR-M31.07-03: optional type fields after the fourth go under "আরও তথ্য (ঐচ্ছিক)".
        'more_after' => 4,
        // FR-M31.07-08: a select with this many active options or fewer shows chips on the phone.
        'chips_max' => 5,
        // Workflow "Drafts": a local draft of a create form is kept this many days (phone only).
        'draft_days' => 7,
        // Built schemas are kept in the cache this long; the key holds fields.version, so an admin change is seen at once.
        'cache_seconds' => 600,
        // "schema" draws <x-form.custom-fields> with the M31.07 builder (<x-forms::fields>);
        // "legacy" keeps the M31.06 component (<x-entity_types::custom-fields>).
        'web_renderer' => 'schema',
        // Most entity types in one GET /panel/api/forms answer.
        'bundle_max_types' => 200,
        // Validate endpoint: largest attributes object, in fields.
        'max_fields' => 100,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.forms.'.$key, data_get(self::DEFAULTS, $key));
    }
}
