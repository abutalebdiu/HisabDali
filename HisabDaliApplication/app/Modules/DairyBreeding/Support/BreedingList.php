<?php

namespace App\Modules\DairyBreeding\Support;

use App\Models\Business;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M58.03 The cows of a farm by what comes next, and the own numbers of one. A handful of queries however many there are. Added by hand (batch 35). */
final class BreedingList
{
    /**
     * @return array{soon: list<array{cow: LivestockUnit, step: string, on: string, in: int}>, calving: list<array{cow: LivestockUnit, on: ?string, in: ?int, dry: bool}>, served: list<array{cow: LivestockUnit, on: string, days: int}>, rest: list<array{cow: LivestockUnit, on: ?string, days: ?int}>, open: list<array{cow: LivestockUnit}>, never: list<array{cow: LivestockUnit}>}
     */
    public static function of(Business $b): array
    {
        $today = BreedingSettings::today();
        $cows = Cows::all($b)->filter(fn (LivestockUnit $c) => Breeding::fits($c) && in_array(Cows::group($c), ['milking', 'dry', 'heifer'], true))->values();
        $rows = Breeding::latestOf($b);
        $births = self::births($cows->modelKeys());
        $out = ['soon' => [], 'calving' => [], 'served' => [], 'rest' => [], 'open' => [], 'never' => []];
        $late = (int) BreedingSettings::get('heat_to') - (int) BreedingSettings::get('heat_days');

        foreach ($cows as $cow) {
            $row = $rows->get((string) $cow->getKey());

            foreach ($row === null ? [] : Breeding::days($row, $cow) as $d) {
                $in = BreedingSettings::between($today, $d['on']);
                // A heat that did not come is no work any more; the others stay until they are written.
                $lead = $d['step'] === 'heat' ? max($d['leads']) : (int) BreedingSettings::get('soon_days');
                $in <= $lead && ($d['step'] !== 'heat' || $in >= -$late) && $out['soon'][] = ['cow' => $cow, 'step' => $d['step'], 'on' => $d['on'], 'in' => $in];
            }

            if ($row?->isPregnant()) {
                $on = $row->expected_on?->toDateString();
                $out['calving'][] = ['cow' => $cow, 'on' => $on, 'in' => $on === null ? null : BreedingSettings::between($today, $on), 'dry' => $row->dried_on !== null || Cows::group($cow) === 'dry'];

                continue;
            }
            if ($row?->waits()) {
                $out['served'][] = ['cow' => $cow, 'on' => $row->served_on->toDateString(), 'days' => BreedingSettings::between($row->served_on->toDateString(), $today)];

                continue;
            }

            // Since her last calf; the day her milk began says it for one that calved before HisabDali.
            $calved = $births[(string) $cow->getKey()] ?? $cow->dairy?->in_milk_since?->toDateString();

            if ($calved !== null && ($days = BreedingSettings::between($calved, $today)) >= (int) BreedingSettings::get('rest_days')) {
                $out['rest'][] = ['cow' => $cow, 'on' => $calved, 'days' => $days];
            } elseif ($row === null && $calved === null) {
                $out['never'][] = ['cow' => $cow];
            } else {
                $out['open'][] = ['cow' => $cow];
            }
        }

        usort($out['soon'], fn (array $x, array $y) => $x['on'] <=> $y['on']);
        usort($out['calving'], fn (array $x, array $y) => ($x['on'] ?? '9999') <=> ($y['on'] ?? '9999'));
        usort($out['served'], fn (array $x, array $y) => $x['on'] <=> $y['on']);
        usort($out['rest'], fn (array $x, array $y) => $x['on'] <=> $y['on']);

        return $out;
    }

    /**
     * The own numbers of one: her calvings, the days between them, how many
     * services each pregnancy took. Nothing is compared with others.
     *
     * @param  Collection<int, DairyBreeding>  $rounds
     * @return array{calvings: list<array{on: string, gap: ?int}>, gap: ?int, services: list<int>}
     */
    public static function numbers(LivestockUnit $cow, Collection $rounds): array
    {
        $days = DB::table('livestock_records')->where('livestock_unit_id', $cow->getKey())->whereNull('cancelled_at')->where('kind', 'birth')->selectRaw('done_on as day')
            ->union(DB::table('livestock_units')->where('mother_unit_id', $cow->getKey())->where('got', 'born')->whereNotNull('born_on')->selectRaw('born_on as day'))->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->sort()->values();
        $calvings = $days->map(fn (string $d, int $i) => ['on' => $d, 'gap' => $i === 0 ? null : BreedingSettings::between($days[$i - 1], $d)])->all();
        $gaps = array_filter(array_column($calvings, 'gap'));
        $services = [];
        $n = 0;

        foreach ($rounds->sortBy('turn') as $row) {
            $n += $row->served_on !== null && $row->livestock_record_id !== null ? 1 : 0;

            if ($row->result === DairyBreeding::PREGNANT || $row->result === DairyBreeding::CALVED || $row->result === DairyBreeding::LOST) {
                // A pregnancy that was there before says nothing about services.
                $n > 0 && $services[] = $n;
                $n = 0;
            }
        }

        return ['calvings' => array_reverse($calvings), 'gap' => $gaps === [] ? null : (int) round(array_sum($gaps) / count($gaps)), 'services' => $services];
    }

    /** Last calving of each. @param list<string> $ids @return array<string, string> */
    private static function births(array $ids): array
    {
        return $ids === [] ? [] : DB::table('livestock_records')->whereIn('livestock_unit_id', $ids)->whereNull('cancelled_at')->where('kind', 'birth')->groupBy('livestock_unit_id')->selectRaw('livestock_unit_id as id, max(done_on) as day')->pluck('day', 'id')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }
}
