<?php

namespace App\Modules\AssetCare\Support;

use App\Modules\AssetCare\Models\AssetService;
use App\Support\Display;
use Carbon\CarbonImmutable;

/** M33.03 The lines about services that several pages show. Added by hand (batch 21). */
final class Words
{
    /** "প্রতি ২ মাস বা ৩,০০০ কিমি, যেটা আগে আসে". */
    public static function every(AssetService $service): string
    {
        $parts = [];

        if ($service->every_n !== null) {
            $parts[] = trans_choice('asset_care.every.'.$service->every_unit, $service->every_n, ['n' => Display::number($service->every_n)]);
        }
        if ($service->every_run !== null) {
            $parts[] = self::run($service->every_run, $service->run_kind);
        }

        return (string) __('asset_care.every.'.(count($parts) === 2 ? 'both' : 'one'), ['a' => $parts[0], 'b' => $parts[1] ?? '']);
    }

    /** "৩,০০০ কিমি". */
    public static function run(float $value, string $kind): string
    {
        return Display::quantity($value).' '.__('asset_care.kinds.'.$kind);
    }

    /**
     * When it is due, by day and by km.
     *
     * @param  array<string, mixed>  $at  of ServiceState
     * @return list<string>
     */
    public static function due(AssetService $service, array $at): array
    {
        $lines = [];

        if ($service->next_on !== null) {
            $key = match (true) {
                $at['days'] < 0 => 'day_late',
                $at['days'] === 0 => 'day_today',
                default => 'day_left',
            };
            $lines[] = (string) trans_choice('asset_care.due.'.$key, abs($at['days']), ['day' => Display::date($service->next_on), 'n' => Display::number(abs($at['days']))]);
        }

        if ($at['next_value'] !== null) {
            $values = ['next' => self::run($at['next_value'], $service->run_kind)];
            $lines[] = (string) match (true) {
                $at['no_reading'] => __('asset_care.due.no_reading', $values),
                $at['run_left'] <= 0 => __('asset_care.due.run_over', $values + ['over' => self::run(abs($at['run_left']), $service->run_kind)]),
                $at['about_on'] !== null => __('asset_care.due.run_about', $values + ['left' => self::run($at['run_left'], $service->run_kind), 'day' => Display::date(CarbonImmutable::parse($at['about_on']))]),
                default => __('asset_care.due.run_left', $values + ['left' => self::run($at['run_left'], $service->run_kind)]),
            };
        }

        return $lines;
    }
}
