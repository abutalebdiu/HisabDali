<?php

namespace App\Modules\Livestock\Support;

use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Carbon;

/** M30.02 Settings from config('hisabdali.livestock.*'), with these values when one is not there. Added by hand (batch 25). */
final class LivestockSettings
{
    private const DEFAULTS = [
        // Kinds to choose from, by form.
        'kinds' => [
            'animal' => ['cow', 'buffalo', 'goat', 'sheep', 'other'],
            'group' => ['chicken', 'duck', 'pigeon', 'goat', 'sheep', 'cow', 'other'],
            'pond' => ['fish'],
        ],
        // What the kinds may give; the others are not asked for it.
        'milk' => ['cow', 'buffalo', 'goat', 'sheep', 'other'],
        'eggs' => ['chicken', 'duck', 'pigeon', 'other'],
        // Headings of the books by kind of record.
        'accounts' => ['feed' => '5981', 'treatment' => '5982', 'vaccine' => '5982', 'worming' => '5982', 'water' => '5982', 'breeding' => '5982'],
        // Deaths of one day above so much of a flock of so many or more: the page says to tell the livestock office.
        'deaths' => ['pct' => 2, 'least' => 50],
        'remind_days' => 1,
        'remind_days_max' => 30,
        'next_max_days' => 1100,
        'back_years' => 15,
        'heads_max' => 1000000,
        'wait_max_days' => 365,
        'fish_rows' => 8,
        'sheet_max' => 60,
        'items_max' => 300,
        'photo_kb' => 8192,
        'photo_side' => 1200,
        'per_page' => 25,
        // Most animals one feeding or vaccine is written for at once (Records::writeMany, batch 35).
        'group_max' => 100,
        'last_records' => 12,
        // So many days after a flock is over or an animal is gone it still stands in the list of an expense: bills come late (batch 51).
        'late_days' => 60,
        'reason' => [3, 200],
        // Weights the line is drawn from.
        'line_points' => 60,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.livestock.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /** What may be added here: a pond only with M30 itself or a fish farm (M85, batch 47), not on a poultry or dairy farm (batch 35); a fish farm alone has only ponds. @return list<string> */
    public static function forms(): array
    {
        $business = CurrentBusiness::get();

        if ($business === null || ModuleSwitch::on($business, 'M30')) {
            return LivestockUnit::FORMS;
        }

        $fish = ModuleSwitch::on($business, 'M85');
        $others = ModuleSwitch::on($business, 'M57') || ModuleSwitch::on($business, 'M58') || ModuleSwitch::on($business, 'M59');

        return $fish && ! $others ? [LivestockUnit::POND] : ($fish ? LivestockUnit::FORMS : array_values(array_diff(LivestockUnit::FORMS, [LivestockUnit::POND])));
    }

    /** @return list<string> */
    public static function kinds(string $form): array
    {
        return array_values((array) self::get('kinds.'.$form));
    }

    public static function givesMilk(string $kind): bool
    {
        return in_array($kind, (array) self::get('milk'), true);
    }

    public static function givesEggs(string $kind): bool
    {
        return in_array($kind, (array) self::get('eggs'), true);
    }

    /** Heading of the books for the cost of a kind of record, or null when it has none. */
    public static function heading(string $record): ?string
    {
        return ((array) self::get('accounts'))[$record] ?? null;
    }
}
