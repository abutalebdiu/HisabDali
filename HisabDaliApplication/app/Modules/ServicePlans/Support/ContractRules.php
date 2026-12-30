<?php

namespace App\Modules\ServicePlans\Support;

/** M81.16 Fixed numbers of yearly contracts; config('hisabdali.services.contracts.<key>') may say something else. None of them costs anybody money. Added by hand (batch 48). */
final class ContractRules
{
    private const FIXED = [
        'per_page' => 25,
        // Units in one contract, and requests of one person that wait for an answer.
        'units_max' => 50,
        'open_per_person' => 5,
        // The first visit can be wished for in one of so many months, this one included.
        'months_ahead' => 6,
        // So many days before the end a contract counts as ending, and can be renewed; so many days after the end it still can.
        'ending_days' => 30,
        'renew_after_days' => 30,
        // Which text of the terms a contract carries (lang service_contracts.text); a draft until a lawyer has read it.
        'text_version' => '2026-12-30-draft',
        'job_batch' => 500,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.services.contracts.'.$key, self::FIXED[$key] ?? null);
    }
}
