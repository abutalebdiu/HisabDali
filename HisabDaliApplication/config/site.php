<?php

// Public website settings. Until the admin panel (M24.04) manages them, they
// come from .env. A contact detail left empty is not shown on the contact page.

return [
    // Play Store link of the Android app; set it when the app is published.
    'app_url' => env('SITE_APP_URL', '#'),

    'contact' => [
        'address' => env('SITE_CONTACT_ADDRESS', ''),
        'phone' => env('SITE_CONTACT_PHONE', ''),
        'email' => env('SITE_CONTACT_EMAIL', ''),
    ],
];
