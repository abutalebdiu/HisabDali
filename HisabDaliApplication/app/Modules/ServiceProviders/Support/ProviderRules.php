<?php

namespace App\Modules\ServiceProviders\Support;

/** M81.02, M81.03, M81.10 Fixed numbers of the provider's pages and checks; config('hisabdali.services.provider.<key>') may say something else. Added by hand (batch 22). */
final class ProviderRules
{
    private const FIXED = [
        'number_prefix' => 'SP',
        'number_pad' => 5,
        'per_page' => 25,
        // Most districts and upazilas of one provider; lines of its labour and parts list; empty lines the form offers.
        'areas_max' => 200,
        'rates_max' => 100,
        'rates_blank' => 5,
        // Providers shown for one service in one place, after sorting.
        'cards_max' => 60,
        // Days off can be written this many days ahead.
        'off_ahead' => 365,
        'about_max' => 1000,
        'years_max' => 60,
        'at_once_max' => 50,
        // M81.10 A police clearance counts so many months from the date on it; so many days before that a newer one is asked for.
        'police_months' => 12,
        'police_ask_days' => 30,
        // Who was let in before a rule became stricter has so many days; it is said so many days before they are over.
        'grace_days' => 60,
        'grace_tell_days' => 14,
        // Days the picture and the number of a paper stay after a yes (police clearance, trade licence) and after a no. The photo stays while the provider does.
        'keep_paper_days' => 30,
        'keep_refused_days' => 7,
        'photo_kb' => 6144,
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_least' => 400,
        'photo_side' => 1600,
        // Which text of /services/provider-terms the owner agrees to; move it on when lang service_provider_checks.terms.parts changes.
        'terms_version' => '2026-12-29',
        'job_time' => '04:05',
        'batch' => 500,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.provider.'.$key, self::FIXED[$key] ?? null);
    }
}
