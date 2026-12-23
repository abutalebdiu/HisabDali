<?php

namespace App\Modules\PressOutside\Support;

use App\Models\Business;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M46.05 Work given outside by supplier, work, job or month: how many went, came back good, were spoilt, and what was billed. Reads only. Added by hand (batch 29). */
final class OutsideReport
{
    public const KEY = 'service.press.outside';

    public const BY = ['supplier', 'what', 'job', 'month'];

    /** @return list<array<string, mixed>> */
    public static function columns(string $by, bool $money): array
    {
        $c = fn (string $key) => ['key' => $key, 'label' => (string) __('press_outside.columns.'.$key), 'align' => 'right'];

        return [['key' => 'name', 'label' => (string) __('press_outside.report.by.'.$by)], $c('works'), $c('sent'), $c('good'), $c('spoilt'), $c('percent'), ...($money ? [$c('billed') + ['money' => true]] : [])];
    }

    /** By the day the work was given. @return array{rows: list<array<string, string>>, totals: ?array<string, string>} */
    public static function of(Business $business, string $by, string $from, string $until, bool $money): array
    {
        $name = match ($by) {
            'supplier' => 'p.name', 'what' => 'r.what', 'job' => "coalesce(j.serial || ', ' || j.name, '')", default => "to_char(w.day, 'YYYY-MM')"
        };
        $backs = DB::table('press_outside_backs')->where('business_id', $business->getKey())->whereNull('undone_at')->groupBy('row_id')->selectRaw('row_id, sum(good) as good, sum(spoilt) as spoilt');
        $lines = DB::table('press_outside_rows as r')->join('press_outside_works as w', 'w.id', '=', 'r.work_id')->join('parties as p', 'p.id', '=', 'w.party_id')->leftJoin('press_jobs as j', 'j.id', '=', 'r.job_id')->leftJoinSub($backs, 'b', 'b.row_id', '=', 'r.id')
            ->leftJoin('press_outside_bill_rows as l', fn ($q) => $q->on('l.row_id', '=', 'r.id')->where('l.live', true))->where('w.business_id', $business->getKey())->where('w.state', '<>', PressOutsideWork::CANCELLED)->whereBetween('w.day', [$from, $until])
            ->groupByRaw($name.($by === 'supplier' ? ', p.id' : ''))->selectRaw($name.' as name, count(distinct w.id) as works, sum(r.sent) as sent, coalesce(sum(b.good), 0) as good, coalesce(sum(b.spoilt), 0) as spoilt, coalesce(sum(l.amount_paisa), 0) as billed')
            ->orderByRaw($by === 'month' ? '1 desc' : '3 desc, 1')->get();
        $cells = fn (string $name, int $works, int $sent, int $good, int $spoilt, int $billed) => ['name' => $name, 'works' => Fmt::count($works), 'sent' => self::n($sent), 'good' => self::n($good), 'spoilt' => self::n($spoilt), 'percent' => $good + $spoilt === 0 || $spoilt === 0 ? '—' : Display::digits(rtrim(rtrim(number_format($spoilt * 100 / ($good + $spoilt), 1, '.', ''), '0'), '.')).'%'] + ($money ? ['billed' => Fmt::money($billed)] : []);
        $rows = $lines->map(fn (object $r) => $cells($by === 'month' ? Fmt::month($r->name) : ($r->name === '' ? (string) __('press_outside.no_job') : Display::digits($r->name)), (int) $r->works, (int) $r->sent, (int) $r->good, (int) $r->spoilt, (int) $r->billed))->all();

        return ['rows' => $rows, 'totals' => $rows === [] ? null : ['works' => ''] + $cells((string) __('reports.total'), 0, (int) $lines->sum('sent'), (int) $lines->sum('good'), (int) $lines->sum('spoilt'), (int) $lines->sum('billed'))];
    }

    private static function n(int $n): string
    {
        return Display::quantity($n);
    }
}
