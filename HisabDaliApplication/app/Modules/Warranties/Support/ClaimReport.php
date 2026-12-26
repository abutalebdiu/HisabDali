<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Warranties\Models\Warranty;
use App\Modules\Warranties\Models\WarrantyClaim;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M63.02 Work under warranty by brand, by centre or by result: how many, how they ended, days away; and the list of warranties on paper. No names. Reads only. Added by hand (batch 38). */
final class ClaimReport
{
    public const CLAIMS = 'commerce.phone_shop.warranty_claims';

    public const LIST = 'commerce.phone_shop.warranties';

    public const BY = ['brand', 'center', 'result'];

    private const COLS = ['came', 'repaired', 'replaced', 'refused', 'shop_new', 'open', 'days'];

    /** What came in during the period. @return array{rows: list<array<string, mixed>>, sums: ?array<string, mixed>} */
    public static function of(Business $b, ReportPeriod $p, string $by): array
    {
        $claims = Claims::query($b)->whereBetween('came_on', [$p->from->toDateString(), $p->to->toDateString()])->with('center')->get();
        $rows = $claims->groupBy(fn (WarrantyClaim $c) => match ($by) {
            'brand' => (string) $c->brand, 'center' => (string) $c->center?->label(), default => (string) $c->result,
        })->map(fn (Collection $of, string $name) => ['name' => $name === '' ? (string) __('warranty_claims.report.'.($by === 'result' ? 'not_yet' : 'not_told')) : ($by === 'result' ? (string) __('warranty_claims.results.'.$name) : $name)] + self::sums($of))->sortByDesc('came')->values()->all();

        return ['rows' => $rows, 'sums' => $rows === [] ? null : ['name' => (string) __('warranty_claims.report.all')] + self::sums($claims)];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('warranty_claims.report.by.'.$by), 'align' => 'left', 'money' => false], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('warranty_claims.report.cols.'.$c), 'align' => 'right', 'money' => false], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        return array_map(fn ($v) => is_string($v) ? $v : ($v === null ? '—' : Display::number($v)), $row);
    }

    public static function respond(Business $b, User $user, ReportPeriod $p, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($b, $user, ReportRegistry::find(self::CLAIMS), $p, self::columns($by), array_map(self::cells(...), $report['rows']), $report['sums'] === null ? null : self::cells($report['sums']), $format, true);
    }

    /** @param Collection<int, Warranty> $rows @param array<string, string> $filters */
    public static function warranties(Business $b, User $user, Collection $rows, array $filters, string $format): Response
    {
        $today = Warranties::today();

        return ReportExport::respond($b, $user, ReportRegistry::find(self::LIST), ReportPeriod::make('custom', $today, $today), array_map(fn (string $k) => ['key' => $k, 'label' => __('warranties.columns.'.$k), 'money' => false, 'align' => 'left'], ['name', 'number', 'memo', 'starts', 'ends', 'by', 'state']),
            $rows->map(fn (Warranty $w) => ['name' => (string) $w->item?->name, 'number' => (string) $w->unit?->label(), 'memo' => (string) $w->sale?->number, 'starts' => Display::date($w->starts_on), 'ends' => Display::date($w->ends_on), 'by' => __('warranties.by.'.$w->given_by), 'state' => __('warranties.standing.'.$w->standing())])->values()->all(), null, $format, true, $filters);
    }

    /** @param Collection<int, WarrantyClaim> $of @return array<string, int|float|null> */
    private static function sums(Collection $of): array
    {
        $days = $of->filter(fn (WarrantyClaim $c) => $c->sent_on !== null && $c->back_on !== null)->map(fn (WarrantyClaim $c) => Claims::daysAway($c));

        return ['came' => $of->count()] + array_combine(WarrantyClaim::RESULTS, array_map(fn (string $r) => $of->where('result', $r)->count(), WarrantyClaim::RESULTS)) + ['open' => $of->whereNull('result')->count(), 'days' => $days->isEmpty() ? null : round((float) $days->avg(), 1)];
    }
}
