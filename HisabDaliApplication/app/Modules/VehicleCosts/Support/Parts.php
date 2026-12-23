<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Business;
use App\Modules\VehicleCosts\Models\VehicleJobLine;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M37.05 Parts put into vehicles: what, how often, for how much, and the same part again within a short time. Reads only. Added by hand (batch 24). */
final class Parts
{
    /** One spelling of a name: no spaces, signs or capitals, digits in English. */
    public static function key(string $name): string
    {
        $key = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower((string) BanglaInput::digits(BanglaInput::text($name)))) ?? '';

        return mb_substr($key === '' ? mb_strtolower(trim($name)) : $key, 0, 160);
    }

    /**
     * Each part of the days, the dearest first.
     *
     * @return Collection<int, object{name_key: string, name: string, times: int, vehicles: int, paisa: int, last_on: string}>
     */
    public static function used(Business $business, string $from, string $to, ?string $vehicleId = null, ?string $words = null): Collection
    {
        return self::base($business)->whereBetween('j.done_on', [$from, $to])->when($vehicleId, fn (Builder $q) => $q->where('j.asset_id', $vehicleId))
            ->when(filled($words), fn (Builder $q) => $q->where('l.name_key', 'like', '%'.addcslashes(self::key((string) $words), '%_\\').'%'))
            ->groupBy('l.name_key')->selectRaw('l.name_key, (array_agg(l.name order by j.done_on desc, l.line_no))[1] as name, count(distinct j.id)::int as times, count(distinct j.asset_id)::int as vehicles, sum(l.amount_paisa)::bigint as paisa, max(j.done_on) as last_on')
            ->orderByDesc('paisa')->orderBy('l.name_key')->get()->map(function (object $r) {
                $r->paisa = (int) $r->paisa;

                return $r;
            });
    }

    /** Each time one part was put in, newest first. */
    public static function times(Business $business, string $nameKey, string $from, string $to, ?string $vehicleId = null): Builder
    {
        return self::base($business)->join('assets as s', 's.id', '=', 'j.asset_id')->where('l.name_key', $nameKey)->whereBetween('j.done_on', [$from, $to])->when($vehicleId, fn (Builder $q) => $q->where('j.asset_id', $vehicleId))
            ->orderByDesc('j.done_on')->orderByDesc('j.created_at')->select(['j.id as job_id', 'j.asset_id', 'j.done_on', 'j.value', 'j.title', 'l.kind', 'l.name', 'l.qty', 'l.amount_paisa']);
    }

    /**
     * The same part in the same vehicle more than once within the last days
     * of the setting: on how many days, and how long from the first to the last.
     *
     * @param  list<string>  $vehicleIds
     * @return array<string, list<array{key: string, name: string, times: int, days: int}>> by vehicle
     */
    public static function repeats(Business $business, array $vehicleIds): array
    {
        if ($vehicleIds === []) {
            return [];
        }

        $since = CarbonImmutable::parse(VehicleCostSettings::today())->subDays((int) VehicleCostSettings::get('repeat_days'))->toDateString();
        $out = [];

        foreach (self::base($business)->whereIn('j.asset_id', $vehicleIds)->where('j.done_on', '>=', $since)->groupBy('j.asset_id', 'l.name_key')->havingRaw('count(distinct j.done_on) > 1')
            ->selectRaw('j.asset_id, l.name_key, (array_agg(l.name order by j.done_on desc))[1] as name, count(distinct j.done_on)::int as times, (max(j.done_on) - min(j.done_on))::int as days')
            ->orderByDesc('times')->orderBy('days')->get() as $r) {
            $out[(string) $r->asset_id][] = ['key' => (string) $r->name_key, 'name' => (string) $r->name, 'times' => (int) $r->times, 'days' => (int) $r->days];
        }

        return $out;
    }

    /** Names to offer while typing: those used before, then usual ones. @return list<string> */
    public static function names(Business $business): array
    {
        $used = self::base($business)->where('l.kind', VehicleJobLine::BOUGHT)->groupBy('l.name_key')->selectRaw('(array_agg(l.name order by j.done_on desc))[1] as name, count(*) as n')->orderByDesc('n')->limit(60)->pluck('name')->all();
        $usual = array_values((array) __('vehicle_costs.usual_parts'));

        return array_values(collect([...$used, ...$usual])->unique(fn (string $n) => self::key($n))->all());
    }

    /** Lines of parts of repairs that stand. */
    private static function base(Business $business): Builder
    {
        return DB::table('vehicle_job_lines as l')->join('vehicle_jobs as j', 'j.id', '=', 'l.vehicle_job_id')->where('j.business_id', $business->getKey())->whereNull('j.undone_at')->whereIn('l.kind', VehicleJobLine::PARTS);
    }
}
