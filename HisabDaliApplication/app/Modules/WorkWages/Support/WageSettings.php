<?php

namespace App\Modules\WorkWages\Support;

/** M70.03, M71.03, M72.03 Limits of the pages of wages: config hisabdali.work_wages over these. No wage is proposed by the software. Added by hand (batch 42). */
final class WageSettings
{
    private const DEFAULTS = [
        'per_page' => 30,
        // People and pieces of work of one reckoning at most.
        'people_max' => 60,
        'entries_max' => 3000,
        // The most for one rate, and for one sum by hand or one payment, in taka.
        'max_rate' => 100000,
        'max_sum' => 1000000,
        'qty_max' => 100000000,
        // Several who did one piece of work, and the largest share of one.
        'makers_max' => 10,
        'share_max' => 100,
        // Orders one reckoning of one person can name (lines of the voucher).
        'orders_max' => 150,
        // Batch 47: a mechanic has a job card for every vehicle.
        'orders_max_garage' => 450,
        // Months back that days of the attendance book are looked at for day wages.
        'months_back' => 12,
        // Pieces of work on the page of one person, and in the list.
        'entries_on_page' => 100,
        // Days back that work can be written.
        'back_days' => 365,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.work_wages.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
