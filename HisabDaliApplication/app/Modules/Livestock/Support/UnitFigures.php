<?php

namespace App\Modules\Livestock\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M30.02 The numbers on the pages: last weight, milk, eggs and feed of the last days, the line of the weight, the cost out of the ledger. Reads only, for many at once. Added by hand (batch 25). */
final class UnitFigures
{
    /**
     * By Units::key(): last weight, milk and eggs of 7 days, feed of 30 days
     * (by its unit, because bags and kg are not added up).
     *
     * @param  list<string>  $unitIds
     * @return array<string, array{weight: ?float, weight_on: ?string, milk: float, eggs: int, broken: int, feed: array<string, float>}>
     */
    public static function many(array $unitIds): array
    {
        if ($unitIds === []) {
            return [];
        }

        $today = CarbonImmutable::parse(LivestockSettings::today());
        $week = $today->subDays(6)->toDateString();
        $month = $today->subDays(29)->toDateString();
        $key = "case when livestock_batch_id is null then 'u-' || livestock_unit_id else 'b-' || livestock_batch_id end";
        $out = [];
        $blank = ['weight' => null, 'weight_on' => null, 'milk' => 0.0, 'eggs' => 0, 'broken' => 0, 'feed' => []];
        $base = fn () => DB::table('livestock_records')->whereIn('livestock_unit_id', $unitIds)->whereNull('cancelled_at');

        // A pond with several kinds of fish has no one weight: its page shows them kind by kind.
        foreach ($base()->where('kind', 'weight')->where(fn ($w) => $w->whereNull('livestock_batch_id')->orWhereNotIn('livestock_batch_id', fn ($q) => $q->from('livestock_batch_kinds')->groupBy('livestock_batch_id')->havingRaw('count(*) > 1')->select('livestock_batch_id')))
            ->selectRaw("distinct on (1) {$key} as key, qty, done_on")->orderByRaw('1')->orderByDesc('done_on')->orderByDesc('created_at')->get() as $r) {
            $out[$r->key] = ['weight' => (float) $r->qty, 'weight_on' => substr((string) $r->done_on, 0, 10)] + $blank;
        }

        foreach ($base()->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('kind', ['milk', 'eggs'])->where('done_on', '>=', $week))->orWhere(fn ($w) => $w->where('kind', 'feed')->where('done_on', '>=', $month)))->whereNotNull('qty')
            ->groupByRaw('1, kind, unit')->selectRaw("{$key} as key, kind, unit, sum(qty) as qty, sum(coalesce((details->>'broken')::int, 0)) as broken")->get() as $r) {
            $out[$r->key] ??= $blank;

            match ($r->kind) {
                'milk' => $out[$r->key]['milk'] += (float) $r->qty,
                'eggs' => [$out[$r->key]['eggs'], $out[$r->key]['broken']] = [(int) $r->qty, (int) $r->broken],
                default => $out[$r->key]['feed'][(string) $r->unit] = (float) $r->qty,
            };
        }

        return $out;
    }

    /**
     * Cost in the ledger by Units::key(): of a batch by its operation, of an
     * animal or the pond itself by the asset where no operation stands.
     *
     * @param  iterable<LivestockUnit>  $units
     * @param  iterable<LivestockBatch>  $batches
     * @return array<string, int> paisa
     */
    public static function costs(Business $business, iterable $units, iterable $batches): array
    {
        $assets = $operations = [];

        foreach ($units as $u) {
            $assets[(string) $u->asset_id] = Units::key($u);
        }
        foreach ($batches as $b) {
            $operations[(string) $b->operation_id] = 'b-'.$b->getKey();
        }

        $sum = fn (string $by, array $ids) => $ids === [] ? collect() : DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->whereIn('l.'.$by, $ids)
            ->when($by === 'asset_id', fn ($q) => $q->whereNull('l.operation_id'))->groupBy('l.'.$by)->selectRaw('l.'.$by.' as id, sum(l.debit - l.credit)::bigint as paisa')->pluck('paisa', 'id');
        $out = [];

        foreach ($sum('asset_id', array_keys($assets)) as $id => $paisa) {
            $out[$assets[$id]] = (int) $paisa;
        }
        foreach ($sum('operation_id', array_keys($operations)) as $id => $paisa) {
            $out[$operations[$id]] = (int) $paisa;
        }

        return $out;
    }

    /**
     * Weights in the order of their days, for the line; of several kinds of
     * fish each has its own.
     *
     * @return array<string, list<array{day: string, kg: float}>> by name of the kind ("" where none is said)
     */
    public static function weights(LivestockUnit $unit, ?LivestockBatch $batch = null): array
    {
        $most = (int) LivestockSettings::get('line_points');

        return DB::table('livestock_records as r')->leftJoin('livestock_batch_kinds as k', 'k.id', '=', 'r.livestock_batch_kind_id')->where('r.livestock_unit_id', $unit->getKey())->where('r.livestock_batch_id', $batch?->getKey())->whereNull('r.cancelled_at')->where('r.kind', 'weight')
            ->groupBy('k.name', 'k.sort', 'r.done_on')->orderBy('k.sort')->orderBy('k.name')->orderBy('r.done_on')->selectRaw("coalesce(k.name, '') as name, r.done_on, avg(r.qty) as kg")->get()->groupBy('name')
            ->map(fn ($rows) => $rows->take(-$most)->map(fn (object $r) => ['day' => substr((string) $r->done_on, 0, 10), 'kg' => round((float) $r->kg, 3)])->values()->all())->all();
    }

    /** "১৫ দিন", "৮ মাস", "২ বছর ৩ মাস" on a day. */
    public static function age(string $born, ?string $day = null): string
    {
        $from = CarbonImmutable::parse($born);
        $to = CarbonImmutable::parse($day ?? LivestockSettings::today());
        $months = max(0, (int) $from->diffInMonths($to));

        return self::span($months, max(0, (int) $from->diffInDays($to)));
    }

    /** The age of an animal, "আনুমানিক" when it was guessed; null when nothing is known. */
    public static function ageOf(LivestockUnit $unit): ?string
    {
        if ($unit->born_on === null) {
            return null;
        }

        $age = self::age($unit->born_on->toDateString(), $unit->asset->isActive() ? null : $unit->asset->status_on?->toDateString());

        return $unit->born_about ? (string) __('livestock.now.about_age', ['age' => $age]) : $age;
    }

    public static function span(int $months, int $days): string
    {
        $n = fn (int $v) => \App\Support\Display::number($v);

        return (string) match (true) {
            $months < 2 => __('livestock.now.days', ['n' => $n($days)]),
            $months < 24 => __('livestock.now.months', ['n' => $n($months)]),
            $months % 12 === 0 => __('livestock.now.years_only', ['y' => $n(intdiv($months, 12))]),
            default => __('livestock.now.years', ['y' => $n(intdiv($months, 12)), 'm' => $n($months % 12)]),
        };
    }
}
