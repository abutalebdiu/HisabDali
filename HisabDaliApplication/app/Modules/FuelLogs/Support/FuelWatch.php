<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Business;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M40.02 What is worth comparing once more, by the rules only: a round that
 * went much less far than set or usual (or somewhat less twice in a row),
 * more than the tank holds, two fills within the hour, a meter that did not
 * move. A figure alone says nothing about why: a jam, a load, a leak or a
 * wrong number all look alike, and the words say no more than that. Worked
 * out each time, never stored. Reads only. Added by hand (batch 25).
 */
final class FuelWatch
{
    /**
     * @param  Collection<int, object>  $fills  Rounds::fills()
     * @param  list<array<string, mixed>>  $rounds  Rounds::of() of them
     * @return array<string, list<array{key: string, words: string}>> fill id => what about it
     */
    public static function of(Business $business, Collection $fills, array $rounds): array
    {
        $out = [];
        $tanks = Tanks::of($fills->pluck('asset_id')->unique()->values()->all());
        $say = function (string $id, string $key, array $values) use (&$out) {
            $out[$id][] = ['key' => $key, 'words' => (string) __('fuel_logs.watch.'.$key, $values)];
        };
        $percent = max(1, FuelSettings::of($business)['warn_percent']);
        $before = [];

        foreach ($rounds as $r) {
            $chain = $r['asset_id'].'|'.$r['tank'];

            if ($r['off'] === null) {
                continue;
            }

            $values = ['per' => FuelSettings::per($r['per'], $r['tank']), 'base' => FuelSettings::per($r['base'], $r['tank']), 'percent' => Display::number((int) round($r['off']))];

            if ($r['off'] >= $percent) {
                $say($r['fill_id'], $r['base_set'] ? 'low_set' : 'low', $values);
            } elseif ($r['off'] >= $percent / 2 && ($before[$chain] ?? 0) >= $percent / 2) {
                $say($r['fill_id'], 'low_twice', $values);
            }

            $before[$chain] = $r['off'];
        }

        $over = 1 + (int) FuelSettings::get('tank_over_percent') / 100;
        $minutes = (int) FuelSettings::get('close_minutes');

        foreach ($fills->groupBy('asset_id') as $assetId => $own) {
            [$last, $met] = [[], null];

            foreach ($own as $f) {
                $size = $tanks[$assetId][$f->tank]?->size ?? null;
                $prior = $last[$f->tank] ?? null;
                $close = $prior !== null && abs($prior->at->diffInMinutes($f->at)) <= $minutes;

                if ($size !== null && $f->qty > $size * $over) {
                    $say($f->id, 'over_tank', ['qty' => FuelSettings::qty($f->qty, $f->tank), 'size' => FuelSettings::qty($size, $f->tank)]);
                }
                if ($close) {
                    $say($f->id, 'close', ['minutes' => Display::number((int) round(abs($prior->at->diffInMinutes($f->at))))]);
                } elseif ($met !== null && $f->total !== null && abs($f->total - $met->total) < 0.05 && abs($met->at->diffInMinutes($f->at)) > $minutes) {
                    // Gas and octane at one stop are not meant.
                    $say($f->id, 'stands', ['km' => Display::quantity($f->value)]);
                }

                $last[$f->tank] = $f;
                $met = $f->total === null ? $met : $f;
            }
        }

        return $out;
    }

    /**
     * Those of the last days nobody looked at yet, the newest first.
     *
     * @return list<array{fill: object, about: list<array{key: string, words: string}>}>
     */
    public static function open(Business $business, ?string $vehicleId = null): array
    {
        $to = FuelSettings::today();
        $from = CarbonImmutable::parse($to)->subDays((int) FuelSettings::get('watch_days'))->toDateString();
        $fills = Rounds::fills($vehicleId === null ? Rounds::vehicles($business, $from, $to) : [$vehicleId], $from);
        $about = self::of($business, $fills, Rounds::of($fills));

        return $fills->filter(fn (object $f) => $f->day >= $from && ! $f->checked && isset($about[$f->id]))->sortByDesc(fn (object $f) => $f->at->getTimestamp())
            ->map(fn (object $f) => ['fill' => $f, 'about' => $about[$f->id]])->values()->all();
    }
}
