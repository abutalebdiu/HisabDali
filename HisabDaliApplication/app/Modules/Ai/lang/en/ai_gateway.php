<?php

// M36.01 AI gateway: messages in English. Added by hand. The SRS texts (MSG-M36.01-xx, MSG-M36.07-01 to -03, -06), Laravel :param style.

return [
    'errors' => [
        'paused' => 'AI entry is switched off right now. Please make the entry by hand.',
        'module_disabled' => 'AI entry is not switched on for this business.',
        'home_off' => 'AI may not read this book. Its owner can allow it on the page "Privacy and AI".',
        'forbidden' => 'You do not have permission to use AI here.',
        'consent_required' => 'To use AI entry, first allow AI processing in your privacy settings.',
        'input_empty' => 'Please say or type something first.',
        'input_too_long' => 'You can type at most :max characters',
        'pictures_off' => 'Entry from a photo is not available now. Type it or use the form.',
        'pictures_invalid' => 'The photo could not be taken. Use fewer photos or take it again.',
        'user_minute_limit' => 'Please slow down. Try again in :seconds seconds.',
        'user_day_limit' => 'You have made :limit AI entries today; today\'s limit is used up. You can use AI again tomorrow.',
        'platform_budget' => 'AI entry is paused for this month. Please make entries by hand.',
        'business_limit' => 'This month\'s free AI drafts (:limit) are used up and there is not enough AI credit. Buy credit, or free drafts start again on :date. Please make entries by hand for now.',
        'person_off' => 'AI paid by HisabDali is not on now.',
        'person_month' => 'Your :limit times of this month are used. You have them again from :date.',
        'platform_day' => 'Everybody\'s share of today is used. Please try again tomorrow.',
        'provider_down' => 'The AI service is not responding. Try again later, or make the entry by hand.',
        'timeout' => 'The answer took too long. Please try again. This attempt was not counted against your monthly limit.',
        'provider_error' => 'The AI service is not responding. Try again later, or make the entry by hand.',
        'invalid_output' => 'We could not understand that. Please say or type it again, a little more clearly.',
        'masking_failed' => 'This text could not be prepared safely for AI. Please make the entry by hand.',
        'not_understood' => 'We could not understand that. Please say or type it again, a little more clearly.',
    ],
    'provider_down_audit' => ':provider is not working and there is no fallback. AI entry is unavailable.',
    'price_missing' => 'No price is set for :model; AI costs are not being calculated',
    'masking_anomaly' => ':n numbers that had not been masked were found in an AI answer; they were masked',
];
