<?php

namespace App\Modules\Operations\Support;

/**
 * Settings of operations, activities, schedules and crop cycles, from
 * config('hisabdali.operations.*'), with the batch-3 defaults below used
 * until that block is added to config/hisabdali.php (see the batch report,
 * CONFIG). Code reads these settings only through here. Values marked
 * [PROPOSED] in the SRS keep their SRS default.
 */
final class OperationSettings
{
    public const DEFAULTS = [
        // M41.03 (FR-M41.03-01, -04, -05)
        'schedule' => [
            'horizon_days' => 60,
            'missed_after_days' => 3,
            'generate_time' => '01:30',
            'reminder_time' => '07:00',
            // An activity may fulfil an open task of its type within this many days (FR-M41.02-05 link suggestion)
            'match_window_days' => 7,
            'max_preview' => 5,
            'max_occurrences_per_run' => 400,
            // Batch 21: dates settled on their own page; types that are nobody's task; which news a due date sends (ReminderJob).
            'own_page' => ['home_saving_pay', 'home_saving_end', 'loan_due', 'instalment_due', 'asset_service', 'animal_care', 'care_task', 'dairy_breeding', 'travel_due', 'event_day', 'vet_vaccine', 'garage_service'],
            'own_news' => ['travel_due', 'event_day'],
            'quiet_types' => ['daily_target', 'subscription', 'saving', 'member_loan', 'flat_charge', 'flat_reserve', 'flat_extra', 'my_task'],
            'no_days' => ['subscription', 'saving', 'member_loan', 'flat_charge', 'flat_reserve', 'flat_extra'],
            'news' => ['home_saving_pay' => 'home.saving_pay', 'home_saving_end' => 'home.saving_end', 'loan_due' => 'loan.due', 'lease_due' => 'lease.due', 'instalment_due' => 'instalment.due', 'asset_service' => 'asset.service_due', 'animal_care' => 'livestock.care'],
        ],
        // M06.01 (BR-M06.01-02, -06; BR-M06.02-04)
        'crop_cycle' => [
            'season_windows' => ['kharif2' => '07-16', 'rabi' => '10-16', 'kharif1' => '03-16'],
            'budget_warn_pct' => 90,
            'irrigation_hours_warn' => 24,
            'name_template' => '{crop} {season} {year} – {plot}',
        ],
        // M06.04 (BR-M06.04-06, FR-M06.04-11)
        'calendar' => [
            'on_time_days' => 2,
            'projection_days' => 365,
            'max_range_days' => 92,
            'per_page' => 100,
        ],
        // Number series: PREFIX-YY-DEVICE-NNNN; web entries use device "SRV0" (M25 stand-in)
        'code_device' => 'SRV0',
        'prefixes' => [
            'crop_cycle' => 'CC',
            'trip' => 'TP',
            'rental_booking' => 'RB',
            'job_card' => 'JC',
            'instalment_purchase' => 'KS',
        ],
        // Batch 26: prefixes a type had before; those numbers stay valid and the counter goes on after them.
        'old_prefixes' => ['trip' => ['TR']],
        // Used only when the type has no entity_types row (yet)
        'fallback_flow' => [
            'statuses' => ['planned', 'active', 'completed', 'cancelled'],
            'transitions' => [
                ['from' => 'planned', 'to' => 'active'],
                ['from' => 'active', 'to' => 'completed'],
                ['from' => 'planned', 'to' => 'cancelled'],
                ['from' => 'active', 'to' => 'cancelled'],
                ['from' => 'completed', 'to' => 'active'],
            ],
            'final' => ['completed', 'cancelled'],
        ],
        // Every final status any type uses: no new entries online (FR-M41.01-06)
        'final_statuses' => ['completed', 'abandoned', 'cancelled', 'closed'],
        // Status a closing transition ends the type's open schedules with
        'close_schedule_status' => ['completed' => 'completed', 'abandoned' => 'cancelled', 'cancelled' => 'cancelled', 'closed' => 'completed'],
        // Which status a first activity moves a planned operation to (FR-M06.01-12)
        'auto_start' => ['crop_cycle' => ['from' => 'planned', 'to' => 'active']],
        // Permission resource of each type, as <prefix>.view / .create / .update / .reverse
        'permission_prefix' => [
            'crop_cycle' => 'agri.crop_cycle.cycle',
        ],
        'activity_permission_prefix' => [
            'crop_cycle' => 'agri.crop_cycle.activity',
        ],
        // Per-type hook (status change, activity saved): class with optional methods
        'hooks' => [
            'crop_cycle' => \App\Modules\CropCycles\Support\CropCycleHook::class,
        ],
        // M41.02 cash-cost activity: expense heading by activity type (account code)
        'expense_heads' => [
            'farm' => [
                'land_preparation' => '5160',
                'seedbed' => '5100',
                'sowing' => '5100',
                'transplanting' => '5100',
                'irrigation' => '5130',
                'fertilizer' => '5110',
                'pesticide' => '5120',
                'weeding' => '5140',
                'labour_attendance' => '5140',
                'machine_use' => '5150',
                'other' => '5290',
            ],
        ],
        'expense_head_default' => '5290',
        'payment_account_default' => '1010',
        'reason' => [10, 250],
        'notes_max' => 500,
        'own_edit_same_day' => true,
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.operations.'.$key, data_get(self::DEFAULTS, $key, $default));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = (array) self::get($key);

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    /** @return list<string> */
    public static function finalStatuses(): array
    {
        return array_values((array) self::get('final_statuses'));
    }

    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }
}
