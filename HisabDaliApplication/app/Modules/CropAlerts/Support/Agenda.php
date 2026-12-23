<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\PlaceForecast;
use App\Modules\Weather\Support\WorkAdvice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * M28.02 The crop calendar of the next days with the weather beside each
 * piece of work, for the morning. Work that is late stands on top. Reads
 * only. Added by hand (batch 25).
 */
final class Agenda
{
    /**
     * @return array{late: list<array<string, mixed>>, days: list<array{date: string, sky: list<array{place: string, day: DayForecast}>, tasks: list<array<string, mixed>>}>, count: int, sample: bool, stale: bool, fetched: ?CarbonImmutable, weather: bool}
     */
    public static function of(Business $business, ?Sky $sky = null): array
    {
        $sky ??= new Sky($business);
        $today = AlertSettings::today();
        $from = CarbonImmutable::parse($today);
        $until = $from->addDays((int) AlertSettings::get('agenda_days') - 1)->toDateString();

        $items = collect(ScheduleEngine::dueItems((string) $business->getKey(), $from->subDays((int) AlertSettings::get('late_back'))->toDateString(), $until, [
            'schedule_types' => [Schedule::CROP_TASK], 'statuses' => [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED],
        ]))->filter(fn (array $i) => $i['schedule'] !== null && $i['schedule']->status === Schedule::ACTIVE);

        (new Collection($items->pluck('schedule')->unique(fn ($s) => spl_object_id($s))->values()->all()))->load([
            'asset' => fn ($q) => $q->withoutGlobalScope('business'),
            'operation' => fn ($q) => $q->withoutGlobalScope('business')->with(['crop', 'asset' => fn ($a) => $a->withoutGlobalScope('business')]),
        ]);

        $over = OperationSettings::finalStatuses();
        $late = [];
        $byDay = [];
        $places = [];

        foreach ($items as $item) {
            $schedule = $item['schedule'];
            $cycle = $schedule->operation;

            if ($cycle === null || in_array($cycle->status, $over, true)) {
                continue;
            }

            /** @var ?Asset $plot */
            $plot = $schedule->asset ?? $cycle->asset;
            $forecast = $sky->over($plot);
            $due = $item['due_on'];
            $task = ['schedule' => $schedule, 'occurrence' => $item['occurrence'], 'cycle' => $cycle, 'due_on' => $due,
                'where' => AlertWords::where(['crop_bn' => $cycle->crop?->name_bn, 'crop_en' => $cycle->crop?->name_en, 'plot' => $plot?->name]),
                'advice' => $forecast === null || $due < $today ? null : self::advice((string) $schedule->activity_type, $forecast, $due)];

            if ($forecast !== null) {
                $places[$sky->placeKey($plot)] = $forecast;
            }

            $due < $today ? $late[] = $task : $byDay[$due][] = $task;
        }

        if ($places === [] && ($own = $sky->over(null)) !== null) {
            $places[] = $own;
        }

        $days = [];

        for ($day = $from; $day->toDateString() <= $until; $day = $day->addDay()) {
            $date = $day->toDateString();
            $told = array_values(array_filter(array_map(fn (PlaceForecast $f) => ($d = $f->day($date)) === null ? null : ['place' => $f->place, 'day' => $d], array_values($places))));
            $days[] = ['date' => $date, 'sky' => $told, 'tasks' => $byDay[$date] ?? []];
        }

        $all = collect($places);

        return ['late' => $late, 'days' => $days, 'count' => count($late) + array_sum(array_map(count(...), $byDay)), 'weather' => $places !== [],
            'sample' => $all->contains(fn (PlaceForecast $f) => $f->isSample()), 'stale' => $all->contains(fn (PlaceForecast $f) => $f->stale), 'fetched' => $all->min('fetched_at')];
    }

    /** Null where the weather says nothing about it. @return array{level: string, reason: ?string, known: bool}|null */
    private static function advice(string $type, PlaceForecast $forecast, string $day): ?array
    {
        $advice = WorkAdvice::of($type, $forecast->days, $day);

        return $advice['known'] ? $advice : null;
    }
}
