<?php

namespace App\Modules\Parties\Support;

/**
 * M10.03 Party links: settings. config('hisabdali.party_links.*') first,
 * then these defaults (batch 8 report, CONFIG block party_links).
 *
 *  - requests_per_day: party.link_requests_per_day (FR-M10.03-01).
 *  - request_days: party.link_request_days (FR-M10.03-02).
 *  - statement_codes: the party accounts the linked person may see
 *    (FR-M10.03-08: customer and supplier accounts; no worker or loan
 *    accounts in R1).
 *  - user_page_size: the user's list pages 50 at a time.
 *  - statement_days: the default period of the statement.
 */
final class PartyLinkSettings
{
    public const DEFAULTS = [
        'requests_per_day' => 20,
        'request_days' => 30,
        'statement_codes' => ['1100', '2010'],
        'user_page_size' => 50,
        'statement_days' => 90,
        'statement_rows' => 200,
        'expire_at' => '01:00',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.party_links.'.$key, data_get(self::DEFAULTS, $key));
    }
}
