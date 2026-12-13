<?php

// M31.07 Form generated from field definitions: English texts. Added by hand (batch 8).
// client_messages and checks are sent to the phone in the form schema under
// core.registry.form.* and core.validation.*; {field}, {value}, {date} and
// {fields} are filled by the client.

return [
    'more_info' => 'More details (optional)',
    'old_values' => 'Older details',
    'update_app' => 'A newer app version is needed to show this',
    'option_retired' => '(retired option)',
    'estimated' => 'Estimated',
    'read_only' => 'Worked out by the system; it cannot be changed',
    'not_set' => 'Not worked out yet',

    'client_messages' => [
        'more_info' => 'More details (optional)',
        'old_values' => 'Older details',
        'update_app' => 'A newer app version is needed to show this',
        'draft_restored' => 'The unfinished entry from {date} has been opened',
        'draft_fields_changed' => 'The form has changed: {fields} no longer exist and were removed',
        'discard_draft' => 'Delete the unfinished entry?',
        'option_retired' => '(retired option)',
        'estimated' => 'Estimated',
    ],

    'checks' => [
        'required' => 'Enter {field}',
        'min_length' => '{field} must be at least {value} characters',
        'max_length' => '{field} can be at most {value} characters',
        'pattern' => '{field} is not in the right form',
        'decimals' => '{field} can have at most {value} digits after the point',
        'min' => '{field} cannot be less than {value}',
        'max' => '{field} cannot be more than {value}',
        'date' => '{field} is not a valid date',
        'date_future' => 'A future date is not allowed',
        'exists' => 'The chosen {field} was not found',
        'not_before_field' => 'Cannot be before {field}',
        'not_after_field' => 'Cannot be after {field}',
    ],

    'validation' => [
        'not_before_field' => 'Cannot be before :field',
        'not_after_field' => 'Cannot be after :field',
        'not_less_than_field' => 'Cannot be less than :field',
        'not_more_than_field' => 'Cannot be more than :field',
    ],

    'api' => [
        'not_found' => 'No form for this type, or its module is off.',
        'validation_failed' => 'Some details are not right. See the red notes.',
        'unknown_field' => 'Fields that are not on the form were sent: :fields',
        'stale' => 'The form has changed. Get the new form and check again.',
    ],

    'preview' => [
        'title' => 'Form preview',
        'intro' => 'How the form of a type looks in the app and on the web. Nothing is saved here.',
        'nav' => 'Form preview',
        'entity' => 'List',
        'type' => 'Type',
        'only_all_types' => 'Only the fields of every type',
        'business_type' => 'Business type',
        'all_business_types' => 'All business types',
        'show' => 'Show',
        'form' => 'Form',
        'schema' => 'What the app receives (JSON)',
        'fields_count' => ':count fields',
        'version' => 'Fields version :version',
        'pick' => 'Choose a list and a type.',
        'not_found' => 'This type was not found or has been retired.',
        'no_fields' => 'This type has no extra fields; only the core fields are shown.',
        'back' => 'Back to the types',
    ],
];
