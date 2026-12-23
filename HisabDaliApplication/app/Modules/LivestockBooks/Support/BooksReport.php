<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M30.02 The cost and profit of animals and fish on paper, in Excel and as CSV (ReportExport). Added by hand (batch 25). */
final class BooksReport
{
    public const KEY = 'agri.livestock.profit';

    /** @param Collection<string, object> $rows of Books::rows() @param array<string, int> $sum */
    public static function all(Business $business, User $user, ?string $from, string $to, Collection $rows, array $sum, string $format): Response
    {
        $c = fn (string $key, bool $money = true) => ['key' => $key, 'label' => __('livestock_books.columns.'.$key), 'money' => $money, 'align' => $key === 'name' ? 'left' : 'right'];
        $money = fn (array $m) => array_map(Fmt::money(...), $m);

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period($business, $from, $to), [$c('name', false), $c('alive', false), ...array_map($c, ['bought', 'feed', 'care', 'other', 'cost', 'sold', 'produce', 'income', 'left'])],
            $rows->map(fn (object $r) => ['name' => $r->label.($r->unit === null ? '' : ' ('.$r->sub.')'), 'alive' => $r->heads === null ? '' : ($r->heads->estimated && $r->heads->alive > 0 ? '~ ' : '').Display::number($r->heads->alive)] + $money($r->money))->values()->all(),
            $rows->isEmpty() ? null : ['name' => __('livestock_books.all'), 'alive' => ''] + $money($sum), $format, true, self::note(Books::still($rows)));
    }

    /** One animal or batch, line by line. @param Collection<int, object> $lines @param array<string, int> $sum */
    public static function one(Business $business, User $user, string $label, string $still, ?string $from, string $to, Collection $lines, array $sum, string $format): Response
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => __('livestock_books.columns.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), self::period($business, $from, $to), [$c('day'), $c('heading'), $c('said'), $c('number'), $c('out', true), $c('in', true)],
            $lines->map(fn (object $l) => ['day' => Fmt::date($l->day), 'heading' => $l->heading, 'said' => $l->said, 'number' => $l->number, 'out' => $l->income ? '' : Fmt::money($l->paisa), 'in' => $l->income ? Fmt::money($l->paisa) : ''])->all(),
            ['day' => __('livestock_books.columns.left').' '.Fmt::money($sum['left']), 'out' => Fmt::money($sum['cost']), 'in' => Fmt::money($sum['income'])], $format, true, [__('livestock_books.columns.name') => $label] + self::note($still));
    }

    /** From the start: the first day with money, as far back as a report may go. */
    private static function period(Business $business, ?string $from, string $to): ReportPeriod
    {
        $least = CarbonImmutable::parse($to)->subYears((int) ReportSettings::get('report.max_years'))->toDateString();
        $first = $from ?? (UnitMoney::firstOfAll($business) ?? $to);

        return ReportPeriod::make('custom', max($first, $least), $to);
    }

    /** @return array<string, string> */
    private static function note(string $still): array
    {
        return $still === '' ? [] : [__('livestock_books.columns.alive') => __('livestock_books.still_there', ['list' => $still])];
    }
}
