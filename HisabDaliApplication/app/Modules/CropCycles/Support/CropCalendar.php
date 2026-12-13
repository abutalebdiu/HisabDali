<?php

namespace App\Modules\CropCycles\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CropCycles\Models\CropTaskTemplate;
use App\Modules\CropCycles\Models\CropTaskTemplateLine;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M06.04 The crop calendar: pick a crop task list, turn its lines into
 * crop_task schedules, keep their dates in step with sowing and
 * transplanting, and compare planned with actual (SRS R1 Part 3b M06.04).
 * Added by hand.
 *
 *  - suggest(): BR-M06.04-01 (business list for variety+season → business
 *    crop+season → platform variety+season → platform crop+season →
 *    platform crop, no season; most recently approved first);
 *  - apply(): BR-M06.04-02, -04 (no dates before the day of applying; a
 *    repeating line starts at its first date on or after it, count reduced);
 *    one open schedule per list line (partial UNIQUE schedules_line_once);
 *  - anchors(): FR-M06.04-07 (start = real start else planned start;
 *    sowing / transplanting = earliest done activity else start + estimate);
 *  - reanchor(): BR-M06.04-05;
 *  - planVsActual(): BR-M06.04-06 classes, computed when read.
 */
final class CropCalendar
{
    /** Result of the last apply() in this request, for the form's message (MSG-M06.04-02/-03). */
    public static ?array $lastApply = null;

    /** The list BR-M06.04-01 suggests for a crop, variety and season, or null. */
    public static function suggest(?string $businessId, ?string $cropId, ?string $varietyId, ?string $season): ?CropTaskTemplate
    {
        if (! $cropId) {
            return null;
        }

        $base = fn () => CropTaskTemplate::query()->where('status', CropTaskTemplate::APPROVED)->where('crop_id', $cropId)
            ->orderByDesc('approved_at')->orderByDesc('updated_at');

        $levels = [
            fn () => $businessId && $varietyId ? $base()->where('business_id', $businessId)->where('crop_variety_id', $varietyId)->where('season_key', $season)->first() : null,
            fn () => $businessId ? $base()->where('business_id', $businessId)->whereNull('crop_variety_id')->where('season_key', $season)->first() : null,
            fn () => $varietyId ? $base()->whereNull('business_id')->where('crop_variety_id', $varietyId)->where('season_key', $season)->first() : null,
            fn () => $base()->whereNull('business_id')->whereNull('crop_variety_id')->where('season_key', $season)->first(),
            fn () => $base()->whereNull('business_id')->whereNull('crop_variety_id')->whereNull('season_key')->first(),
        ];

        foreach ($levels as $level) {
            if ($found = $level()) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Lists a cycle may use: approved platform and own lists of the crop,
     * for its variety or none, its season or none. id => name.
     *
     * @return array<string, string>
     */
    public static function options(?string $businessId, ?string $cropId, ?string $varietyId = null, ?string $season = null): array
    {
        if (! $cropId) {
            return [];
        }

        return CropTaskTemplate::query()->visibleTo($businessId)->where('crop_id', $cropId)
            ->where(fn ($q) => $q->whereNull('crop_variety_id')->when($varietyId, fn ($v) => $v->orWhere('crop_variety_id', $varietyId)))
            ->where(fn ($q) => $q->whereNull('season_key')->when($season, fn ($s) => $s->orWhere('season_key', $season)))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (CropTaskTemplate $t) => [(string) $t->getKey() => $t->name])->all();
    }

    /** An approved list the business may use, or null. */
    public static function visibleTemplate(Business $business, string $id): ?CropTaskTemplate
    {
        return CropTaskTemplate::query()->visibleTo($business->getKey())->whereKey($id)->first();
    }

    /**
     * The anchor dates of a cycle (FR-M06.04-07).
     *
     * @return array{start: string, sowing: string, transplanting: string, sowing_recorded: bool, transplanting_recorded: bool}
     */
    public static function anchors(Operation $cycle, int $sowingEstimate = 0, ?int $transplantEstimate = null): array
    {
        $start = ($cycle->status === 'planned' ? $cycle->planned_start_on : $cycle->starts_on) ?? $cycle->starts_on ?? $cycle->planned_start_on;
        $start = CarbonImmutable::parse($start ?? OperationSettings::today());

        $first = fn (string $type) => Activity::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())->where('activity_type', $type)
            ->where('status', Activity::DONE)->min('done_on');

        $sown = $first('sowing');
        $planted = $first('transplanting');

        return [
            'start' => $start->toDateString(),
            'sowing' => $sown ? CarbonImmutable::parse($sown)->toDateString() : $start->addDays($sowingEstimate)->toDateString(),
            'transplanting' => $planted ? CarbonImmutable::parse($planted)->toDateString() : $start->addDays((int) ($transplantEstimate ?? $sowingEstimate))->toDateString(),
            'sowing_recorded' => $sown !== null,
            'transplanting_recorded' => $planted !== null,
        ];
    }

    /** First date F of a list line for a cycle: A + offset_days. */
    public static function firstDate(Operation $cycle, CropTaskTemplate $template, CropTaskTemplateLine $line): string
    {
        $a = self::anchors($cycle, (int) $template->sowing_estimate_days, $template->transplant_estimate_days);

        return CarbonImmutable::parse($a[$line->anchor] ?? $a['sowing'])->addDays((int) $line->offset_days)->toDateString();
    }

    /**
     * Apply a list to a cycle: one crop_task schedule per chosen line not
     * already open on the cycle (FR-M06.04-04, -05, -06).
     *
     * @param  list<string>|null  $lineIds  null = every line
     * @return array{created: int, left_out: int, first: ?string, already: bool}
     */
    public static function apply(Operation $cycle, CropTaskTemplate $template, ?array $lineIds = null, ?string $today = null): array
    {
        $today ??= OperationSettings::today();
        $result = ['created' => 0, 'left_out' => 0, 'first' => null, 'already' => false];
        $lines = $template->lines()->get()->when($lineIds !== null, fn (Collection $c) => $c->whereIn('id', $lineIds));

        $open = Schedule::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())->whereIn('status', [Schedule::ACTIVE, Schedule::PAUSED])
            ->whereNotNull('template_line_id')->pluck('template_line_id')->all();

        if ($lines->isNotEmpty() && $lines->every(fn ($l) => in_array($l->getKey(), $open, true))) {
            $result['already'] = true;

            return self::$lastApply = $result;
        }

        DB::transaction(function () use ($cycle, $template, $lines, $open, $today, &$result) {
            foreach ($lines as $line) {
                if (in_array($line->getKey(), $open, true)) {
                    continue;
                }

                $f = self::firstDate($cycle, $template, $line);
                $offset = (int) $line->offset_days;
                $estimate = $line->anchor === 'transplanting' ? $template->transplant_estimate_days : ($line->anchor === 'sowing' ? (int) $template->sowing_estimate_days : 0);

                if ($line->repeats()) {
                    $every = max(1, (int) $line->repeat_every_days);
                    $count = (int) $line->repeat_count;
                    $skipped = 0;

                    if ($f < $today) {
                        $skipped = (int) ceil(CarbonImmutable::parse($f)->diffInDays(CarbonImmutable::parse($today)) / $every);
                        $skipped = min($skipped, $count);
                    }

                    $result['left_out'] += $skipped;
                    $count -= $skipped;

                    if ($count <= 0) {
                        continue;
                    }

                    $startsOn = CarbonImmutable::parse($f)->addDays($skipped * $every)->toDateString();
                    $rule = ['freq' => 'daily', 'interval' => $every, 'count' => $count, 'anchor' => $line->anchor, 'anchor_offset_days' => $offset + $skipped * $every, 'anchor_estimate_days' => $estimate];
                } else {
                    if ($f < $today) {
                        $result['left_out']++;

                        continue;
                    }

                    $startsOn = $f;
                    $rule = ['freq' => 'once', 'anchor' => $line->anchor, 'anchor_offset_days' => $offset, 'anchor_estimate_days' => $estimate];
                }

                $schedule = new Schedule;
                $schedule->forceFill([
                    'business_id' => $cycle->business_id,
                    'schedule_type' => Schedule::CROP_TASK,
                    'title' => $line->title,
                    'operation_id' => $cycle->getKey(),
                    'asset_id' => $cycle->asset_id,
                    'activity_type' => $line->activity_type,
                    'rule' => $rule,
                    'starts_on' => $startsOn,
                    'ends_on' => null,
                    'remind_before_days' => (int) $line->remind_before_days,
                    'template_line_id' => $line->getKey(),
                    'attributes' => ['generate_from' => $today, 'template_id' => $template->getKey()],
                    'notes' => $line->note,
                    'status' => Schedule::ACTIVE,
                    'created_by' => auth()->id(),
                ]);
                $schedule->save();
                ScheduleEngine::generate($schedule, $today);

                $result['created']++;
                $result['first'] = $result['first'] === null ? $startsOn : min($result['first'], $startsOn);
            }
        });

        return self::$lastApply = $result;
    }

    /**
     * Keep list-made tasks in step after an anchor date changed
     * (BR-M06.04-05, FR-M06.04-08). Returns how many schedules moved.
     */
    public static function reanchor(Operation $cycle, ?string $today = null): int
    {
        $today ??= OperationSettings::today();
        $moved = 0;

        $schedules = Schedule::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())
            ->whereIn('status', [Schedule::ACTIVE, Schedule::PAUSED])
            ->whereNotNull('template_line_id')
            ->get();

        foreach ($schedules as $schedule) {
            $rule = (array) $schedule->rule;

            if (! isset($rule['anchor'], $rule['anchor_offset_days'])) {
                continue;
            }

            $estimate = (int) ($rule['anchor_estimate_days'] ?? 0);
            $a = self::anchors($cycle, $estimate, $estimate);
            $newF = CarbonImmutable::parse($a[$rule['anchor']] ?? $a['start'])->addDays((int) $rule['anchor_offset_days']);
            $old = CarbonImmutable::parse($schedule->starts_on);
            $d = (int) $old->diffInDays($newF, false);

            if ($d === 0) {
                continue;
            }

            DB::transaction(function () use ($schedule, $rule, $d, $newF, $today, &$moved) {
                $covered = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())
                    ->whereIn('status', [ScheduleOccurrence::DONE, ScheduleOccurrence::SKIPPED, ScheduleOccurrence::MISSED])
                    ->max('due_on');

                if (($rule['freq'] ?? 'once') !== 'daily') {
                    if ($covered !== null) {
                        return;   // the single task is already done, skipped or missed: nothing to move
                    }

                    ScheduleEngine::shiftPending($schedule, $d);
                    $schedule->starts_on = $newF->toDateString();
                } else {
                    $every = max(1, (int) ($rule['interval'] ?? 1));
                    $count = (int) ($rule['count'] ?? 0);
                    $oldStart = CarbonImmutable::parse($schedule->starts_on);
                    $used = 0;

                    // Slots already covered, or whose moved date falls on or before the covered date.
                    for ($j = 0; $j < $count; $j++) {
                        $oldSlot = $oldStart->addDays($j * $every)->toDateString();
                        $newSlot = $oldStart->addDays($d + $j * $every)->toDateString();

                        if ($covered !== null && ($oldSlot <= $covered || $newSlot <= $covered)) {
                            $used = $j + 1;
                        }
                    }

                    ScheduleEngine::shiftPending($schedule, $d);
                    $left = $count - $used;

                    if ($left <= 0) {
                        $schedule->status = Schedule::COMPLETED;
                    } else {
                        $rule['count'] = $left;
                        $rule['anchor_offset_days'] = (int) $rule['anchor_offset_days'] + $used * $every;
                        $schedule->rule = $rule;
                        $schedule->starts_on = $oldStart->addDays($d + $used * $every)->toDateString();
                    }
                }

                $schedule->version = (int) $schedule->version + 1;
                $schedule->save();
                ScheduleEngine::generate($schedule, $today);
                $moved++;
            });
        }

        return $moved;
    }

    /**
     * Planned vs actual of a cycle, computed when read (BR-M06.04-06/-07,
     * FR-M06.04-12, -13): each due crop task with its class, the summary
     * counts, the unplanned activities, and planned against actual dates.
     *
     * @return array{rows: list<array<string, mixed>>, on_time: int, off_time: int, missed: int, counted: int, unplanned: int, unplanned_rows: Collection<int, Activity>, has_plan: bool}
     */
    public static function planVsActual(Operation $cycle, ?string $asOf = null): array
    {
        $asOf ??= OperationSettings::today();
        $t = (int) OperationSettings::get('calendar.on_time_days');

        $occurrences = ScheduleOccurrence::withoutGlobalScope('business')
            ->with(['schedule' => fn ($q) => $q->withoutGlobalScope('business'), 'activity' => fn ($q) => $q->withoutGlobalScope('business')])
            ->whereHas('schedule', fn ($q) => $q->withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('schedule_type', Schedule::CROP_TASK))
            ->where('due_on', '<=', $asOf)
            ->orderBy('due_on')
            ->get();

        $hasPlan = Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('schedule_type', Schedule::CROP_TASK)->exists();
        $rows = [];
        $sum = ['on_time' => 0, 'off_time' => 0, 'missed' => 0, 'counted' => 0];

        foreach ($occurrences as $occ) {
            $due = CarbonImmutable::parse($occ->due_on);
            $class = 'due';
            $days = null;

            if ($occ->status === ScheduleOccurrence::DONE) {
                $doneOn = $occ->activity?->done_on ?? $occ->done_on;
                $days = $doneOn ? (int) $due->diffInDays(CarbonImmutable::parse($doneOn), false) : 0;
                $class = abs($days) <= $t ? 'on_time' : ($days < 0 ? 'early' : 'late');
                $sum[$class === 'on_time' ? 'on_time' : 'off_time']++;
                $sum['counted']++;
            } elseif ($occ->status === ScheduleOccurrence::MISSED) {
                $class = 'missed';
                $sum['missed']++;
                $sum['counted']++;
            } elseif ($occ->status === ScheduleOccurrence::SKIPPED) {
                $class = 'skipped';
            }

            $rows[] = ['occurrence' => $occ, 'schedule' => $occ->schedule, 'due_on' => $due->toDateString(), 'class' => $class, 'days' => $days !== null ? abs($days) : null];
        }

        $plannable = self::plannableTypes();
        $unplanned = Activity::withoutGlobalScope('business')
            ->where('operation_id', $cycle->getKey())->where('status', Activity::DONE)
            ->whereNull('schedule_occurrence_id')
            ->whereIn('activity_type', $plannable)
            ->where('done_on', '<=', $asOf)
            ->orderBy('done_on')->get();

        return $sum + ['rows' => $rows, 'unplanned' => $unplanned->count(), 'unplanned_rows' => $unplanned, 'has_plan' => $hasPlan];
    }

    /** Activity types with rules.plannable true (entity_types), else the nine crop types. @return list<string> */
    public static function plannableTypes(): array
    {
        $types = DB::table('entity_types')->where('entity', 'activity')->whereNull('retired_at')
            ->get(['type_key', 'rules'])
            ->filter(fn ($r) => (bool) (json_decode((string) $r->rules, true)['plannable'] ?? false))
            ->pluck('type_key')->all();

        return $types !== [] ? array_values($types) : Activity::CROP_TYPES;
    }

    /**
     * Expected dates of a line-made or hand-made task beyond what is stored,
     * for the calendar (FR-M06.04-11). Thin wrapper on ScheduleEngine::dueItems.
     *
     * @return list<array<string, mixed>>
     */
    public static function calendar(Operation $cycle, string $from, string $to): array
    {
        return ScheduleEngine::dueItems($cycle->business_id, $from, $to, ['operation_id' => $cycle->getKey()]);
    }

    /** Whether the rule is a list-made one (has an anchor). */
    public static function isListMade(Schedule $schedule): bool
    {
        return $schedule->template_line_id !== null && isset(((array) $schedule->rule)['anchor']);
    }

    /** Shown under a series: the next dates (MSG-M41.03-02). @return list<string> */
    public static function preview(Schedule $schedule, int $n = 5): array
    {
        return ScheduleRules::preview((array) $schedule->rule, $schedule->starts_on->toDateString(), $schedule->ends_on?->toDateString(), OperationSettings::today(), $n, ScheduleEngine::operationStart($schedule));
    }
}
