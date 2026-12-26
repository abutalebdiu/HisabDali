<?php

namespace App\Modules\FatProfit\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/** M59.05 Cost and profit by animal on paper, in Excel and as CSV (ReportExport). Added by hand (batch 36). */
final class FatProfitReport
{
    public const KEY = 'agri.livestock.fat_profit';

    /** @param list<array<string, mixed>> $lots of FatResults::lots() */
    public static function respond(Business $b, User $user, array $lots, string $format): Response
    {
        $rows = collect($lots)->flatMap(fn (array $l) => $l['rows']->map(fn (object $r) => [$l['name'], $r]));
        $money = [...AnimalResult::COSTS, 'cost', 'sold', ...($rows->contains(fn (array $p) => $p[1]->money['produce'] !== 0) ? ['produce'] : []), 'left'];
        $text = ['name', 'lot', 'state', 'days', 'grown_kg'];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => __('fat_profit.columns.'.$k), 'money' => ! in_array($k, $text, true), 'align' => in_array($k, ['name', 'lot', 'state'], true) ? 'left' : 'right'], ['name', 'lot', 'state', 'days', ...$money, 'per_day', 'grown_kg', 'kilo']);
        $cells = fn (array $m) => array_map(Fmt::money(...), array_intersect_key($m, array_flip($money)));
        $sum = AnimalResult::sum($rows->map(fn (array $p) => $p[1]->money));
        $today = FatProfitSettings::today();
        $least = CarbonImmutable::parse($today)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), ReportPeriod::make('custom', max($least, (string) ($rows->min(fn (array $p) => $p[1]->since) ?? $today)), $today), $columns,
            $rows->map(fn (array $p) => ['name' => $p[1]->unit->label(), 'lot' => $p[0], 'state' => __('fat_profit.states.'.$p[1]->state), 'days' => Display::number($p[1]->days), 'per_day' => $p[1]->per_day === null ? '' : Fmt::money($p[1]->per_day), 'grown_kg' => ($p[1]->weight['gain'] ?? null) === null ? '' : Display::quantity(round($p[1]->weight['gain'], 1)), 'kilo' => $p[1]->grown === null ? '' : Fmt::money($p[1]->grown->paisa)] + $cells($p[1]->money))->values()->all(),
            $rows->isEmpty() ? null : ['name' => __('fat_costs.total')] + $cells($sum), $format, true);
    }
}
