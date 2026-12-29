<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\AttendanceBook;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M70.03, M71.03, M72.03 Day wages: the days are those of the attendance
 * book of HR (Hr\Support\AttendanceBook), there is no second one. In time or
 * late is a day, half is half a day, also on a day off; leave, holiday and
 * absent are nothing, and a day whose wage the farm's sheet (M07) has posted
 * is not paid again. A day becomes an entry when it is reckoned, or when
 * somebody says for which order it was. Added by hand (batch 42).
 */
final class Days
{
    private const PARTS = ['present' => 1000, 'late' => 1000, 'half' => 500];

    /**
     * Days up to $to that earn something for people with a rate by the day (and days an order was chosen for), in no reckoning yet.
     *
     * @param  list<string>  $partyIds
     * @param  array<string, list<WorkWageRate>>  $table  Rates::table()
     * @return array<string, list<array{day: string, part: int, entry: ?WorkEntry, rate: ?WorkWageRate, paisa: ?int}>> by person
     */
    public static function due(Business $business, string $trade, array $partyIds, string $to, array $table): array
    {
        $since = People::settings($business, $trade)['since'];
        $back = self::back($to);
        // Every day of these that is written, of whatever trade: a day earns once.
        $written = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('kind', WorkEntry::DAY)->whereIn('party_id', $partyIds)->where('day', '<=', $to)->get()->groupBy('party_id')->map->keyBy(fn (WorkEntry $e) => $e->day->toDateString());
        $from = [];

        foreach ($partyIds as $id) {
            $rates = $table['day|'.$id.'||'] ?? [];
            $first = $rates === [] ? null : end($rates)->starts_on->toDateString();
            $open = ($written[$id] ?? collect())->filter(fn (WorkEntry $e) => $e->trade === $trade && ! $e->isReckoned())->keys()->min();
            $start = min(array_filter([$first, $open]) ?: ['9999-12-31']);
            $start <= $to && $from[$id] = max($start, $since ?? $start, $back);
        }

        $out = [];

        foreach (self::marks($business, $from, $to) as $id => $marks) {
            foreach ($marks as $day => $part) {
                $entry = $written[$id][$day] ?? null;

                if ($entry !== null && ($entry->isReckoned() || $entry->trade !== $trade)) {
                    continue;
                }

                $rate = Rates::day($table, $id, $day);

                if ($rate !== null || $entry !== null) {
                    $out[$id][] = ['day' => $day, 'part' => $part, 'entry' => $entry, 'rate' => $rate, 'paisa' => self::worth($rate, $part)];
                }
            }
        }

        return $out;
    }

    public static function worth(?WorkWageRate $rate, int $part): ?int
    {
        return $rate === null ? null : Num::mulDiv($rate->rate_paisa, $part, 1000);
    }

    /**
     * Parts of a day (thousandths) by person and day, as HR has them.
     *
     * @param  array<string, string>  $from  party id => first day
     * @return array<string, array<string, int>>
     */
    public static function marks(Business $business, array $from, string $to): array
    {
        if ($from === [] || ! People::hrOn($business)) {
            return [];
        }

        $staff = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', array_keys($from))->pluck('party_id', 'id')->mapWithKeys(fn ($p, $id) => [(string) $id => (string) $p])->all();
        $out = [];

        for ($month = CarbonImmutable::parse(min($from))->startOfMonth(); $staff !== [] && $month->toDateString() <= $to; $month = $month->addMonth()) {
            foreach (AttendanceBook::days($business, array_keys($staff), $month->format('Y-m')) as $employeeId => $days) {
                $party = $staff[$employeeId];

                foreach ($days as $day => $d) {
                    if ($day >= $from[$party] && $day <= $to && $d['from'] !== 'labour' && isset(self::PARTS[$d['mark'] ?? ''])) {
                        $out[$party][$day] = self::PARTS[$d['mark']];
                    }
                }
            }
        }

        return $out;
    }

    /** For which order (or season) somebody worked that day; null = for none, the day is reckoned without one. @throws WageException hr_off, person, no_day, reckoned, order, other_trade */
    public static function order(Business $business, string $trade, string $partyId, string $day, ?string $operationId, string $userId): void
    {
        WageBook::locked($business, $trade, function () use ($business, $trade, $partyId, $day, $operationId, $userId) {
            $party = (string) People::pick($business, $trade, $partyId, 'order')->getKey();
            $there = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('kind', WorkEntry::DAY)->where('party_id', $party)->whereDate('day', $day)->lockForUpdate()->first();
            $there !== null && $there->trade !== $trade && throw new WageException('other_trade', [], 'order');
            $there?->isReckoned() && throw new WageException('reckoned', [], 'order');

            if ($operationId === null) {
                $there === null || Entries::dropOne($there);

                return;
            }

            isset(Works::options($business, $trade)[$operationId]) || ($there !== null && (string) $there->operation_id === $operationId) || throw new WageException('order', [], 'order');
            $part = self::marks($business, [$party => $day], $day)[$party][$day] ?? throw new WageException('no_day', [], 'order');
            self::keep($business, $trade, $party, ['day' => $day, 'part' => $part, 'entry' => $there, 'rate' => $rate = Rates::day(Rates::table($business, $trade), $party, $day), 'paisa' => self::worth($rate, $part)], $userId, $operationId);
        });
    }

    /** The entry of a day, made or brought up to what HR and the rate say now. @param array{day: string, part: int, entry: ?WorkEntry, rate: ?WorkWageRate, paisa: ?int} $due */
    public static function keep(Business $business, string $trade, string $partyId, array $due, string $userId, ?string $operationId = null): WorkEntry
    {
        $e = $due['entry'] ?? (new WorkEntry)->forceFill(['business_id' => $business->getKey(), 'trade' => $trade, 'party_id' => $partyId, 'contract' => false, 'day' => $due['day'], 'kind' => WorkEntry::DAY, 'created_by' => $userId]);
        $e->forceFill(['qty' => Num::format($due['part'], Num::QTY), 'per_qty' => 1, 'rate_id' => $due['rate']?->getKey(), 'rate_paisa' => $due['rate']?->rate_paisa, 'amount_paisa' => $due['paisa']] + ($operationId === null ? [] : ['operation_id' => $operationId]))->save();

        return $e;
    }

    /** Written days of these people that HR no longer has as worked: they go. Called by Reckon under its lock. @param array<string, list<array{day: string}>> $due @param list<string> $partyIds */
    public static function tidy(Business $business, string $trade, array $partyIds, array $due, string $to): void
    {
        $rows = WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('trade', $trade)->where('kind', WorkEntry::DAY)->whereNull('run_id')->whereIn('party_id', $partyIds)
            ->whereBetween('day', [max(People::settings($business, $trade)['since'] ?? '', self::back($to)), $to])->get();
        $gone = $rows->reject(fn (WorkEntry $e) => in_array($e->day->toDateString(), array_column($due[(string) $e->party_id] ?? [], 'day'), true));
        $gone->isEmpty() || DB::table('work_entries')->whereIn('id', $gone->modelKeys())->update(['dropped_at' => now(), 'updated_at' => now()]);
    }

    /** Days before this one are not looked at any more. */
    private static function back(string $to): string
    {
        return CarbonImmutable::parse($to)->subMonthsNoOverflow((int) WageSettings::get('months_back'))->startOfMonth()->toDateString();
    }
}
