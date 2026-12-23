<?php

namespace App\Modules\Appointments\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * M42.02 How many visits by hour, weekday, staff member or service, and how
 * many of those that were booked did not come. Counts only, no names of
 * customers and no money. Reads only. Added by hand (batch 26).
 */
final class VisitReport
{
    public const REPORT = 'service.salon.visits';

    public const BY = ['hour', 'weekday', 'staff', 'service'];

    private const COLS = ['visits', 'booked', 'walk_in', 'done', 'no_show', 'share', 'cancelled'];

    /** @return array{rows: list<array<string, mixed>>, sums: array<string, mixed>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $visits = Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereBetween('day', [$period->from->toDateString(), $period->to->toDateString()])
            // A visit written by mistake never was one.
            ->where(fn ($q) => $q->whereNull('cancelled_by')->orWhere('cancelled_by', '!=', 'mistake'))
            ->when(in_array($by, ['staff', 'service'], true), fn ($q) => $q->with($by === 'service' ? ['lines.service'] : ['lines']))
            ->get(['id', 'day', 'kind', 'state', 'starts_at', 'booked_at', 'came_at']);
        // By when the person wanted to come: the promised time, or the time of walking in.
        $at = fn (Appointment $v) => ($v->booked_at ?? $v->came_at ?? $v->starts_at)->setTimezone('Asia/Dhaka');
        $names = $by === 'staff' ? Staff::all($business)->mapWithKeys(fn ($s) => [(string) $s->getKey() => $s->name])->all() : [];
        $groups = [];

        foreach ($visits as $visit) {
            $keys = match ($by) {
                'hour' => [$at($visit)->format('H')], 'weekday' => [(string) $at($visit)->dayOfWeek],
                'staff' => $visit->lines->map(fn ($l) => (string) $l->staff_id)->unique()->all(), default => $visit->lines->map(fn ($l) => (string) $l->service_id)->unique()->all(),
            };

            foreach ($keys as $key) {
                $groups['k'.$key][] = $visit;
            }

            foreach ($by === 'service' ? $visit->lines : [] as $line) {
                $names[(string) $line->service_id] ??= (string) $line->service?->label();
            }
        }

        $rows = [];

        foreach ($groups as $key => $of) {
            $key = substr((string) $key, 1);
            $rows[] = ['key' => $key, 'name' => match ($by) {
                'hour' => Display::digits($key.':00 – '.$key.':59'), 'weekday' => (string) __('appointments.weekdays.'.$key), default => $names[$key] ?? (string) __('appointments.nobody')
            }] + self::sum(collect($of));
        }

        // Hours and days in their order (the week begins on Saturday), people and services by how many.
        usort($rows, fn (array $a, array $b) => match ($by) {
            'hour' => $a['key'] <=> $b['key'], 'weekday' => ((int) $a['key'] + 1) % 7 <=> ((int) $b['key'] + 1) % 7, default => [$b['visits'], $a['name']] <=> [$a['visits'], $b['name']]
        });

        return ['rows' => $rows, 'sums' => self::sum($visits)];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('appointments.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('appointments.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return (isset($row['name']) ? ['name' => $row['name']] : []) + array_combine(self::COLS, array_map(fn (string $c) => $c === 'share' ? ($row[$c] === null ? '—' : Display::number($row[$c]).'%') : Display::number($row[$c]), self::COLS));
    }

    /** @param array{rows: list<array<string, mixed>>, sums: array<string, mixed>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['rows'] === [] ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('appointments.by_word') => (string) __('appointments.by.'.$by)]);
    }

    /** @param Collection<int, Appointment> $of @return array{visits: int, booked: int, walk_in: int, done: int, no_show: int, share: ?int, cancelled: int} */
    private static function sum(Collection $of): array
    {
        $booked = $of->where('kind', Appointment::BOOKING);
        $gone = $booked->where('state', Appointment::NO_SHOW)->count();
        // Of those who should have been there by now.
        $should = $booked->whereIn('state', [Appointment::COMPLETED, Appointment::NO_SHOW, Appointment::WAITING, Appointment::ACTIVE])->count();

        return ['visits' => $of->count(), 'booked' => $booked->count(), 'walk_in' => $of->count() - $booked->count(), 'done' => $of->where('state', Appointment::COMPLETED)->count(), 'no_show' => $gone, 'share' => $should === 0 ? null : (int) round($gone * 100 / $should), 'cancelled' => $of->where('state', Appointment::CANCELLED)->count()];
    }
}
