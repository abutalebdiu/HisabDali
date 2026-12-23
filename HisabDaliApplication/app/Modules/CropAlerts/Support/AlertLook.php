<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropCycles\Support\CropCalendar;
use App\Modules\Weather\Support\DayForecast;
use App\Modules\Weather\Support\WorkAdvice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M28.02 Looks at the running crops of one business and says what should be
 * told now; it writes nothing (Alerts does) and never tells a thing twice.
 *
 *  - tasks(): work of the crop calendar in the next days beside the weather
 *    of its plot. The evening before, always; earlier only when the weather
 *    is against it, and again only when it got worse;
 *  - dangers(): the rules of config crop_alerts.dangers against the warnings
 *    of the forecast. Neighbouring plots under the same sky are one alert;
 *  - late(): work nobody wrote down some days after its day;
 *  - noList(): a crop begun or planted without any list of work.
 *
 * Without weather the calendar part works alone. Added by hand (batch 25).
 *
 * @phpstan-type Found array{kind: string, rule: string, severity: int, for_day: string, until_day: string, operation_id: ?string, schedule_occurrence_id: ?string, data: array<string, mixed>, told_key: string}
 */
final class AlertLook
{
    private const RUNNING = ['active', 'harvesting'];

    private readonly Sky $sky;

    /** @var array<string, mixed> */
    private readonly array $set;

    private ?Collection $cycles = null;

    /** @var array<string, string> cycle => last day it was harvested */
    private array $harvested = [];

    /** @var array<string, true> cycles with seedlings already in the field */
    private array $planted = [];

    public function __construct(private readonly Business $business, private readonly string $today, ?Sky $sky = null)
    {
        $this->sky = $sky ?? new Sky($business);
        $this->set = AlertSettings::of($business);
    }

    /** @return list<Found> the worst first */
    public function evening(): array
    {
        $parts = [
            CropAlert::DANGER => fn () => $this->dangers($this->day(1), null),
            CropAlert::TASK => fn () => $this->tasks(),
            CropAlert::LATE => fn () => $this->late(),
            CropAlert::NO_LIST => fn () => $this->noList(),
        ];

        return array_merge(...array_values(array_map(fn (string $kind) => in_array($kind, $this->set['kinds'], true) ? $parts[$kind]() : [], array_keys($parts))));
    }

    /** Dangers of today and tomorrow that cannot wait for the evening. @return list<Found> */
    public function sudden(): array
    {
        return in_array(CropAlert::DANGER, $this->set['kinds'], true) ? $this->dangers($this->today, $this->day(1), (array) AlertSettings::get('sudden_warnings')) : [];
    }

    /** @return list<Found> */
    private function tasks(): array
    {
        $rows = $this->occurrences(fn ($q) => $q->where('status', ScheduleOccurrence::PENDING)->whereBetween('due_on', [$this->day(1), $this->day((int) $this->set['ahead'])]))->get();
        $told = CropAlert::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('kind', CropAlert::TASK)
            ->whereIn('schedule_occurrence_id', $rows->modelKeys())->get(['schedule_occurrence_id', 'for_day', 'severity', 'told_key']);
        $out = [];

        foreach ($rows as $row) {
            $due = $row->due_on->toDateString();
            $cycle = $row->schedule->operation;
            $plot = $row->schedule->asset ?? $cycle->asset;
            $forecast = $this->sky->over($plot);
            $type = (string) $row->schedule->activity_type;
            $advice = $forecast === null ? ['level' => WorkAdvice::OK, 'known' => false] : WorkAdvice::of($type, $forecast->days, $due);
            $severity = ['ok' => 0, 'care' => 1, 'no' => 2][$advice['level']];
            $before = $told->filter(fn (CropAlert $a) => (string) $a->schedule_occurrence_id === (string) $row->getKey() && $a->for_day->toDateString() === $due);
            $eve = $due === $this->day(1);

            if ($eve ? $before->contains(fn ($a) => str_ends_with($a->told_key, ':eve')) : $severity === 0 || $before->max('severity') >= $severity) {
                continue;
            }

            $out[] = $this->found(CropAlert::TASK, $severity === 0 ? 'due' : 'weather', $severity, $due, $due, $cycle, $row, [
                'title' => (string) $row->schedule->title, 'type' => $type, 'known' => $advice['known'],
                'better' => $severity === 0 ? null : $this->better($type, $forecast->days, $due), 'sample' => $advice['known'] && $forecast->isSample(),
            ] + ($advice['known'] ? $this->reasons($type, $forecast->days, $due) : []) + $this->where($cycle, $plot?->name), 'task:'.$row->getKey().':'.$due.':'.($eve ? 'eve' : $severity));
        }

        // The worst first, then the day.
        usort($out, fn ($a, $b) => [$b['severity'], $a['for_day']] <=> [$a['severity'], $b['for_day']]);

        return $out;
    }

    /**
     * @param  ?string  $last  null: as far as each rule looks ahead
     * @param  ?list<string>  $only  only these warnings
     * @return list<Found>
     */
    private function dangers(string $from, ?string $last, ?array $only = null): array
    {
        $cycles = $this->cycles();
        $told = $this->toldDangers();
        $groups = [];
        $covered = [];

        foreach ((array) AlertSettings::get('dangers') as $rule => $set) {
            $until = $last ?? $this->day(min((int) $set['ahead'], (int) $this->set['ahead']));

            foreach ($cycles as $cycle) {
                $forecast = $this->fits($cycle, $set) ? $this->sky->over($cycle->asset) : null;

                if ($forecast === null) {
                    continue;
                }

                $id = (string) $cycle->getKey();
                $days = array_values(array_filter($forecast->days, fn (DayForecast $d) => $d->date >= $from && $d->date <= $until && ! isset($covered[$id][$d->date]) && self::matches($d, $set, $only)));

                // A storm is told once for a crop: by the rule that says most about it, the first one in the list.
                foreach ($days as $d) {
                    if ($d->warning === DayForecast::STORM) {
                        $covered[$id][$d->date] = true;
                    }
                }

                if ($days === [] || $this->isTold($told[$rule.'|'.$id] ?? [], $days[0]->date, (int) ($set['again_days'] ?? 0))) {
                    continue;
                }

                $key = $rule.'|'.$this->sky->placeKey($cycle->asset).'|'.$days[0]->date;
                $groups[$key] ??= ['rule' => $rule, 'first' => $days[0], 'until' => $days[0]->date, 'place' => $forecast->place, 'sample' => $forecast->isSample(), 'cycles' => []];
                $groups[$key]['until'] = max($groups[$key]['until'], self::rangeEnd($days));
                $groups[$key]['cycles'][] = $cycle;
            }
        }

        return array_values(array_map(function (string $key, array $g) {
            $ids = array_map(fn (Operation $c) => (string) $c->getKey(), $g['cycles']);
            sort($ids);
            $d = $g['first'];

            return $this->found(CropAlert::DANGER, $g['rule'], 2, $d->date, $g['until'], count($ids) === 1 ? $g['cycles'][0] : null, null, [
                'warning' => $d->warning ?? DayForecast::RAIN, 'rain' => $d->rain_mm, 'chance' => $d->rain_chance, 'wind' => $d->wind_kmh, 'min' => $d->min, 'max' => $d->max,
                'place' => $g['place'], 'sample' => $g['sample'], 'cycles' => $ids, 'crops' => array_map(fn (Operation $c) => $this->where($c, $c->asset?->name), $g['cycles']),
            ], 'danger:'.str_replace('|', ':', $key).':'.substr(md5(implode(',', $ids)), 0, 8));
        }, array_keys($groups), $groups));
    }

    /** @return list<Found> */
    private function late(): array
    {
        $rows = $this->occurrences(fn ($q) => $q->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])
            ->whereBetween('due_on', [$this->day(-(int) AlertSettings::get('late_back')), $this->day(-(int) $this->set['late_days'])]))
            // Watering that was done at a later date of the same plan is not late any more.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('schedule_occurrences as later')->whereColumn('later.schedule_id', 'schedule_occurrences.schedule_id')
                ->whereColumn('later.due_on', '>', 'schedule_occurrences.due_on')->where('later.status', ScheduleOccurrence::DONE))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('crop_alerts')->whereColumn('crop_alerts.schedule_occurrence_id', 'schedule_occurrences.id')->where('crop_alerts.kind', CropAlert::LATE))
            ->orderByDesc('due_on')->get()->unique('schedule_id');

        return $rows->sortBy('due_on')->map(function (ScheduleOccurrence $row) {
            $due = $row->due_on->toDateString();
            $cycle = $row->schedule->operation;

            return $this->found(CropAlert::LATE, 'late', 1, $due, $due, $cycle, $row, ['title' => (string) $row->schedule->title, 'type' => (string) $row->schedule->activity_type] + $this->where($cycle, ($row->schedule->asset ?? $cycle->asset)?->name), 'late:'.$row->getKey());
        })->values()->all();
    }

    /** @return list<Found> */
    private function noList(): array
    {
        $before = $this->day(-(int) AlertSettings::get('no_list_after'));
        $oldest = $this->day(-(int) AlertSettings::get('seedbed_days'));
        $out = [];

        foreach ($this->cycles() as $cycle) {
            if ($cycle->status !== 'active' || (int) $cycle->crop_tasks > 0 || $cycle->crop_id === null || $cycle->starts_on === null || $cycle->starts_on->toDateString() > $before || $cycle->starts_on->toDateString() < $oldest) {
                continue;
            }

            $rule = isset($this->planted[(string) $cycle->getKey()]) ? 'planted' : 'started';
            $key = 'no_list:'.$cycle->getKey().':'.$rule;

            if (CropAlert::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('told_key', $key)->exists()
                || CropCalendar::options((string) $this->business->getKey(), $cycle->crop_id, $cycle->crop_variety_id, $cycle->season_key) === []) {
                continue;
            }

            $out[] = $this->found(CropAlert::NO_LIST, $rule, 1, $this->today, $this->today, $cycle, null, ['since' => $cycle->starts_on->toDateString()] + $this->where($cycle, $cycle->asset?->name), $key);
        }

        return $out;
    }

    /** Running crops, and those harvested so lately that they may still lie to dry. @return Collection<int, Operation> */
    private function cycles(): Collection
    {
        if ($this->cycles !== null) {
            return $this->cycles;
        }

        $id = $this->business->getKey();
        $this->harvested = DB::table('harvests')->where('business_id', $id)->where('status', 'posted')->where('line_role', 'main')
            ->whereBetween('harvested_on', [$this->day(-(int) AlertSettings::get('dry_days')), $this->today])
            ->groupBy('operation_id')->selectRaw('operation_id, max(harvested_on) as last')->pluck('last', 'operation_id')->all();

        $this->cycles = Operation::query()->withoutGlobalScope('business')->where('business_id', $id)->where('operation_type', Operation::CROP_CYCLE)
            ->where(fn ($q) => $q->whereIn('status', self::RUNNING)->orWhereIn('id', array_keys($this->harvested)))
            ->with(['crop', 'asset' => fn ($q) => $q->withoutGlobalScope('business')])
            ->withCount(['schedules as crop_tasks' => fn ($q) => $q->withoutGlobalScope('business')->where('schedule_type', Schedule::CROP_TASK)])
            ->orderBy('starts_on')->orderBy('id')->get();

        $this->planted = DB::table('activities')->where('business_id', $id)->whereIn('operation_id', $this->cycles->modelKeys())->where('activity_type', 'transplanting')->where('status', Activity::DONE)
            ->distinct()->pluck('operation_id')->mapWithKeys(fn ($c) => [(string) $c => true])->all();

        return $this->cycles;
    }

    /** Is the rule about this crop, in the stage it is in? @param array<string, mixed> $set */
    private function fits(Operation $cycle, array $set): bool
    {
        $crop = $cycle->crop;

        if ((isset($set['crops']) && ! in_array($crop?->key, $set['crops'], true)) || (isset($set['groups']) && ! in_array($crop?->crop_group, $set['groups'], true)) || (isset($set['seasons']) && ! in_array($cycle->season_key, $set['seasons'], true))) {
            return false;
        }

        $running = in_array($cycle->status, self::RUNNING, true);
        $id = (string) $cycle->getKey();
        $end = $cycle->planned_end_on?->toDateString();

        return match ($set['when']) {
            'ready' => $cycle->status === 'harvesting' || ($running && $end !== null && $end <= $this->day((int) AlertSettings::get('ready_days'))),
            'drying' => isset($this->harvested[$id]),
            'seedbed' => $cycle->status === 'active' && ! isset($this->planted[$id]) && $cycle->starts_on !== null && $cycle->starts_on->toDateString() >= $this->day(-(int) AlertSettings::get('seedbed_days')),
            'flowering' => $cycle->status === 'active' && $end !== null && $end >= $this->day((int) AlertSettings::get('flowering')[0]) && $end <= $this->day((int) AlertSettings::get('flowering')[1]),
            default => $running,
        };
    }

    /** @param array<string, mixed> $set */
    private static function matches(DayForecast $day, array $set, ?array $only): bool
    {
        $warned = $day->warning !== null && in_array($day->warning, $set['warnings'] ?? [], true);

        if ($only !== null) {
            return $warned && in_array($day->warning, $only, true);
        }

        return $warned
            || (isset($set['work']) && ($advice = WorkAdvice::of($set['work'], [$day], $day->date))['known'] && $advice['level'] === WorkAdvice::NO);
    }

    /** @param list<array{0: string, 1: string, 2: string}> $told for_day, until_day, the day it was told */
    private function isTold(array $told, string $first, int $again): bool
    {
        foreach ($told as [$for, $until, $day]) {
            if (($for <= $first && $until >= $first) || ($again > 0 && $day > $this->day(-$again))) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, list<array{0: string, 1: string, 2: string}>> "rule|cycle" => what was told lately */
    private function toldDangers(): array
    {
        $out = [];
        $rows = CropAlert::query()->withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('kind', CropAlert::DANGER)->where('day', '>=', $this->day(-10))->get();

        foreach ($rows as $row) {
            foreach ((array) ($row->data['cycles'] ?? []) as $cycle) {
                $out[$row->rule.'|'.$cycle][] = [$row->for_day->toDateString(), $row->until_day->toDateString(), $row->day->toDateString()];
            }
        }

        return $out;
    }

    /** The last of the days that follow the first without a gap. @param list<DayForecast> $days */
    private static function rangeEnd(array $days): string
    {
        $end = $days[0]->date;

        foreach (array_slice($days, 1) as $d) {
            if ($d->date !== CarbonImmutable::parse($end)->addDay()->toDateString()) {
                break;
            }

            $end = $d->date;
        }

        return $end;
    }

    /** The next day on which nothing speaks against the work, or null. @param list<DayForecast> $days */
    private function better(string $type, array $days, string $due): ?string
    {
        for ($i = 1; $i <= (int) AlertSettings::get('better_days'); $i++) {
            $day = CarbonImmutable::parse($due)->addDays($i)->toDateString();
            $advice = WorkAdvice::of($type, $days, $day);

            if ($advice['known'] && $advice['level'] === WorkAdvice::OK) {
                return $day;
            }
        }

        return null;
    }

    /** The reason in both languages. @param list<DayForecast> $days @return array{reason_bn: ?string, reason_en: ?string} */
    private function reasons(string $type, array $days, string $day): array
    {
        return ['reason_bn' => AlertWords::in('bn', fn () => WorkAdvice::of($type, $days, $day)['reason']), 'reason_en' => AlertWords::in('en', fn () => WorkAdvice::of($type, $days, $day)['reason'])];
    }

    /** @return array{crop_bn: ?string, crop_en: ?string, plot: ?string} */
    private function where(Operation $cycle, ?string $plot): array
    {
        return ['crop_bn' => $cycle->crop?->name_bn, 'crop_en' => $cycle->crop?->name_en, 'plot' => $plot];
    }

    /** Dates of the crop calendar of crops that are not over. */
    private function occurrences(\Closure $which): Builder
    {
        return ScheduleOccurrence::query()->withoutGlobalScope('business')->where('schedule_occurrences.business_id', $this->business->getKey())->where($which)
            ->whereHas('schedule', fn ($q) => $q->withoutGlobalScope('business')->where('schedule_type', Schedule::CROP_TASK)->where('status', Schedule::ACTIVE)
                ->whereHas('operation', fn ($o) => $o->withoutGlobalScope('business')->whereIn('status', ['planned', ...self::RUNNING])))
            ->with(['schedule' => fn ($q) => $q->withoutGlobalScope('business')->with([
                'asset' => fn ($a) => $a->withoutGlobalScope('business'),
                'operation' => fn ($o) => $o->withoutGlobalScope('business')->with(['crop', 'asset' => fn ($a) => $a->withoutGlobalScope('business')]),
            ])])->orderBy('due_on')->orderBy('id');
    }

    /** @param array<string, mixed> $data @return Found */
    private function found(string $kind, string $rule, int $severity, string $for, string $until, ?Operation $cycle, ?ScheduleOccurrence $row, array $data, string $key): array
    {
        return ['kind' => $kind, 'rule' => $rule, 'severity' => $severity, 'for_day' => $for, 'until_day' => $until, 'operation_id' => $cycle?->getKey(), 'schedule_occurrence_id' => $row?->getKey(), 'data' => $data, 'told_key' => $key];
    }

    private function day(int $add): string
    {
        return CarbonImmutable::parse($this->today)->addDays($add)->toDateString();
    }
}
