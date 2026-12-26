<?php

namespace App\Modules\CowProfit\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\DairyCosts\Support\CowCosts;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyMilk\Support\MilkFigures;
use App\Modules\FatProfit\Support\LooseIncome;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\MilkBills\Support\MilkBills;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M58.06 All cows of a dairy farm side by side for some days, and one cow by
 * month. What carries no animal's name, animals bought and sold, and milk
 * that is on no bill yet stand apart; all of it together is what the books
 * say. Nothing is stored. Reads only. Added by hand (batch 36).
 */
final class CowResults
{
    /**
     * @return array{rows: Collection<int, object>, sum: array<string, int|float>, loose: Collection<int, object>, loose_sum: int, more: Collection<int, object>, more_sum: int, bought: int, sold: int, open: array{litres: float, paisa: int}, went: array<string, float>, sharers: int}
     *                                                                                                                                                                                                                                                                     rows: {unit, there, group, milks, dry, money (CowMoney), days_in_milk, share (her part of the common costs, or null)}: those with milk first, who left most on top; then the dry; then the rest
     */
    public static function of(Business $b, string $from, string $to): array
    {
        $months = CowMoney::months($b, $from, $to);
        $units = LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $b->getKey())->where('livestock_units.form', LivestockUnit::ANIMAL)->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->select('livestock_units.*')->orderBy('assets.name')->orderBy('livestock_units.id')
            ->where(fn ($q) => $q->where('assets.status', Asset::ACTIVE)->orWhereIn('livestock_units.id', array_keys($months)))->with(['asset', 'dairy'])->get();
        [$loose, $looseBought] = CowCosts::loose($b, $from, $to);
        $more = LooseIncome::of($b, $from, $to);

        $rows = $units->map(function (LivestockUnit $u) use ($months, $to) {
            $money = CowMoney::sum($months[(string) $u->getKey()] ?? []);
            $there = $u->asset->status === Asset::ACTIVE;
            $group = Cows::group($u);

            return (object) ['unit' => $u, 'there' => $there, 'group' => $group, 'milks' => $money['litres'] > 0, 'dry' => $there && $group === 'dry', 'money' => $money, 'days_in_milk' => $there ? Cows::daysInMilk($u, min($to, CowProfitSettings::today())) : null, 'share' => null];
        })->sortBy([fn (object $x, object $y) => self::order($x) <=> self::order($y), fn (object $x, object $y) => $y->money['left'] <=> $x->money['left']])->values();

        $sharers = self::share($rows, (int) $loose->sum('paisa'));
        $sum = CowMoney::sum($rows->map(fn (object $r) => $r->money));

        return ['rows' => $rows, 'sum' => $sum, 'loose' => $loose, 'loose_sum' => (int) $loose->sum('paisa'), 'more' => $more, 'more_sum' => (int) $more->sum('paisa'), 'bought' => $sum['bought'] + $looseBought, 'sold' => $sum['sold'], 'open' => MilkBills::open($b, $from, $to), 'went' => self::went($b, $from, $to), 'sharers' => $sharers];
    }

    /**
     * One cow month by month, the latest first, this month too.
     *
     * @return array<string, array<string, int|float>> 'YYYY-MM' => CowMoney row, also of months without anything
     */
    public static function year(Business $b, LivestockUnit $cow): array
    {
        $first = CarbonImmutable::parse(CowProfitSettings::today())->startOfMonth();
        $n = (int) CowProfitSettings::get('months');
        $months = CowMoney::months($b, $first->subMonths($n - 1)->toDateString(), CowProfitSettings::today(), (string) $cow->getKey())[(string) $cow->getKey()] ?? [];
        $out = [];

        for ($i = 0; $i < $n; $i++) {
            $month = $first->subMonths($i)->format('Y-m');
            $out[$month] = $months[$month] ?? CowMoney::NONE;
        }

        return $out;
    }

    /**
     * Cows that cost more than they brought in, in each of the last whole
     * months. Only months in which she gave milk and milk money stands in her
     * name count, and only while no milk of those months waits for a bill:
     * otherwise the numbers are not whole and nothing is said.
     *
     * @return array<string, int> unit id => paisa that were missing in these months together
     */
    public static function behind(Business $b): array
    {
        $n = max(1, (int) CowProfitSettings::get('hint_months'));
        $month = CarbonImmutable::parse(CowProfitSettings::today())->startOfMonth();
        [$from, $to] = [$month->subMonths($n)->toDateString(), $month->subDay()->toDateString()];

        if (MilkBills::open($b, $from, $to)['litres'] > 0) {
            return [];
        }

        $here = Cows::all($b)->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());

        return collect(CowMoney::months($b, $from, $to))->filter(fn (array $months, string $id) => isset($here[$id]) && count($months) === $n && collect($months)->every(fn (array $m) => $m['litres'] > 0 && $m['milk'] > 0 && $m['left'] < 0))
            ->map(fn (array $months) => -(int) array_sum(array_column($months, 'left')))->all();
    }

    /** Paisa for one litre, or null. */
    public static function perLitre(int $paisa, float $litres): ?int
    {
        return $litres > 0 && $paisa > 0 ? (int) round($paisa / $litres) : null;
    }

    // ------------------------------------------------------------------ steps

    private static function order(object $r): int
    {
        return $r->milks ? 0 : ($r->dry ? 1 : 2);
    }

    /** The common costs alike over the cows: those that gave milk in these days or are dry now. Whole paisa, the rest to the first. @param Collection<int, object> $rows */
    private static function share(Collection $rows, int $total): int
    {
        $cows = $rows->filter(fn (object $r) => $r->milks || $r->dry || ($r->there && $r->group === 'milking'))->values();
        $n = $cows->count();

        if ($n === 0 || $total <= 0) {
            return 0;
        }

        $each = intdiv($total, $n);

        foreach ($cows as $i => $r) {
            $r->share = $each + ($i === 0 ? $total - $each * $n : 0);
        }

        return $n;
    }

    /** Litres that brought no money: the calf, the house, given away, spoiled, kept apart after a medicine. @return array<string, float> only those with something */
    private static function went(Business $b, string $from, string $to): array
    {
        $sum = ['calf' => 0.0, 'home' => 0.0, 'given' => 0.0, 'spoiled' => 0.0, 'kept' => 0.0];

        foreach (MilkFigures::went($b, $from, $to) as $day) {
            $sum['calf'] += $day['calf'];
            $sum['home'] += $day['home'] + $day['at_home'];
            $sum['given'] += $day['given'];
            $sum['spoiled'] += $day['spoiled'];
            $sum['kept'] += $day['kept'] ?? 0;
        }

        return array_filter(array_map(fn (float $l) => round($l, 3), $sum), fn (float $l) => $l > 0);
    }
}
