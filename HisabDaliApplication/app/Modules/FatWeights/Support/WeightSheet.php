<?php

namespace App\Modules\FatWeights\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatList;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatCattle\Support\Tape;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** M59.03 The weighing of one day, the table by month and the sum by tape, put together for a page, a paper or Excel. Reads only. Added by hand (batch 36). */
final class WeightSheet
{
    /**
     * Every animal that was here on that day: what stands for the day, the
     * weight before it and what it grew since; and who to look at first.
     *
     * @return array<string, mixed>
     */
    public static function of(Business $b, string $day, ?string $lot): array
    {
        $units = FatCattle::all($b)->concat(FatCattle::all($b, true)->filter(fn (LivestockUnit $u) => $u->asset->status_on !== null && $u->asset->status_on->toDateString() >= $day))
            ->filter(fn (LivestockUnit $u) => $u->got_on->toDateString() <= $day && ($lot === null || $u->fat?->fat_lot_id === $lot))->values();
        $series = Weights::series($b, $units->map(fn (LivestockUnit $u) => (string) $u->getKey())->all());
        $rows = [];

        foreach ($units as $u) {
            $id = (string) $u->getKey();
            $now = collect($series[$id])->last(fn (array $w) => $w['on'] === $day && $w['from'] === 'weight');
            $before = collect($series[$id])->last(fn (array $w) => $w['on'] < $day || ($w['on'] === $day && $w['from'] === 'bought'));

            // One that has left only when it was weighed that day: there is nothing more to write for it.
            if ($now === null && $u->asset->status !== Asset::ACTIVE) {
                continue;
            }

            $rows[$id] = ['unit' => $u, 'now' => $now, 'before' => $before, 'all' => Weights::figures($series[$id]), 'step' => Weights::step($series[$id]), 'tape' => Tape::fits($u->kind), 'here' => $u->asset->status === Asset::ACTIVE];
        }

        return ['day' => $day, 'lot' => $lot, 'rows' => $rows, 'last' => Weights::lastDay($b), 'look' => array_intersect_key(Weights::look($units->filter(fn (LivestockUnit $u) => $u->asset->status === Asset::ACTIVE), $series), $rows)];
    }

    /** @return array<string, mixed> of the small sum by tape; read from the address, kept nowhere */
    public static function tape(Request $request): array
    {
        $read = fn (string $k) => is_string($request->query($k)) ? trim((string) BanglaInput::digits($request->query($k))) : '';
        $unit = $request->query('unit') === 'cm' ? 'cm' : 'inch';
        $ok = fn (string $v) => preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) === 1 && (float) $v > 0;
        [$girth, $length] = [$read('girth'), $read('length')];

        return ['unit' => $unit, 'girth' => $ok($girth) ? $girth : '', 'length' => $ok($length) ? $length : '', 'kilos' => $ok($girth) && $ok($length) ? Tape::kilos(Tape::inches($girth, $unit), Tape::inches($length, $unit)) : null, 'asked' => $girth !== '' || $length !== ''];
    }

    /** The table by month on paper or as Excel. */
    public static function file(Business $b, User $user, ?string $lot, bool $excel): Response
    {
        $grid = Weights::months($b, 12, $lot);
        $n = fn (?float $v) => $v === null ? '' : FatList::plain($v);
        $right = fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'align' => 'right'];
        $columns = [['key' => 'name', 'label' => (string) __('fat_weights.animal')], ['key' => 'tag', 'label' => (string) __('fat_cattle.fields.tag')], $right('first', (string) __('fat_weights.first')), ...array_map(fn (string $m) => $right($m, self::monthName($m)), $grid['months']), $right('gain', (string) __('fat_weights.gain')), $right('per_day', (string) __('fat_weights.per_day'))];
        $rows = array_map(fn (array $r) => ['name' => $r['unit']->asset->name, 'tag' => (string) $r['unit']->tag, 'first' => $n($r['all']['first']), 'gain' => $n($r['all']['gain']), 'per_day' => $n($r['all']['per_day'])] + collect($grid['months'])->mapWithKeys(fn (string $m) => [$m => $n($r['cells'][$m] ?? null)])->all(), $grid['rows']);
        $lots = FatCattle::lots($b);

        return FatList::table($b, $user, (string) __('fat_weights.months.title').(isset($lots[$lot]) ? ': '.$lots[$lot] : ''), 'panel.fat_weights.months', $columns, $rows, null, null, $excel, 'weights', (string) __('fat_weights.months.help'));
    }

    public static function monthName(string $month): string
    {
        return (string) __('mess.months.'.(int) substr($month, 5)).' '.Display::number((int) substr($month, 0, 4));
    }

    /** Points of the little line of one animal: "x,y x,y" in a box of 100 by 40. @param list<array{on: string, kg: float}> $series */
    public static function line(array $series): string
    {
        $list = array_slice($series, -(int) FatSettings::get('points'));

        if (count($list) < 2) {
            return '';
        }

        $kilos = array_column($list, 'kg');
        [$low, $high] = [min($kilos), max($kilos)];
        $days = max(1, Weights::days($list[0]['on'], end($list)['on']));

        return implode(' ', array_map(fn (array $w) => round(2 + 96 * Weights::days($list[0]['on'], $w['on']) / $days, 1).','.round($high > $low ? 36 - 32 * ($w['kg'] - $low) / ($high - $low) : 20, 1), $list));
    }
}
