<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** M68.05 Things lent, by month or by thing, by the day they went out: how often, how many, rent as agreed (before discount), broken and missing. No names. Reads only. Added by hand (batch 41). */
final class HireReport
{
    public const REPORT = 'service.events.hires';

    public const BY = ['month', 'gear'];

    private const COLS = ['times', 'pieces', 'rent', 'broken', 'missing', 'damage'];

    private const SUMS = ['rent', 'damage'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        $key = $by === 'month' ? "to_char(h.gone_on, 'YYYY-MM')" : 'l.gear_id::text';
        $base = fn () => DB::table('gear_hire_lines as l')->join('gear_hires as h', 'h.id', '=', 'l.hire_id')->join('event_gears as g', 'g.id', '=', 'l.gear_id')->where('h.business_id', $business->getKey())
            ->whereIn('h.state', [GearHire::OUT, GearHire::BACK])->where('l.out_qty', '>', 0)->whereBetween('h.gone_on', [$period->from->toDateString(), $period->to->toDateString()]);
        $what = 'count(distinct h.id) as times, sum(l.out_qty) as pieces, sum(l.paisa) as rent, sum(l.broken) as broken, sum(l.missing) as missing, coalesce(sum(l.damage_paisa), 0) as damage';
        $rows = $base()->groupByRaw($key)->selectRaw("$key as k, min(g.name) as name, $what")->orderByRaw($by === 'month' ? '1' : 'times desc, 1')->get()
            ->map(fn ($r) => ['name' => $by === 'month' ? Display::digits(substr($r->k, 5).'-'.substr($r->k, 0, 4)) : $r->name] + self::whole($r))->all();
        $all = $rows === [] ? null : self::whole($base()->selectRaw($what)->first());

        return ['rows' => $rows, 'sums' => $all];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('gear_hires.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('gear_hires.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS as $c) {
            $out[$c] = in_array($c, self::SUMS, true) ? Money::show((int) $row[$c]) : Display::number((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : ['name' => (string) __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('gear_hires.report.by_word') => (string) __('gear_hires.report.by.'.$by)]);
    }

    /** @return array<string, int> */
    private static function whole(object $row): array
    {
        return array_combine(self::COLS, array_map(fn (string $c) => (int) $row->{$c}, self::COLS));
    }
}
