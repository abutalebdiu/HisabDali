<?php

namespace App\Modules\PoultryEggs\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M57.04 Eggs by day: picked up, broken, and how many of 100 hens laid. Reads only. Added by hand (batch 35). */
final class EggDays
{
    public const KEY = 'agri.livestock.poultry_eggs';

    /**
     * Days with eggs, the latest first, one row for a flock and a day.
     *
     * @return Collection<int, object{day: string, name: string, batch_id: string, good: int, broken: int, small: int, birds: int, share: ?string}>
     */
    public static function rows(Business $business, string $from, string $to, ?string $batchId = null): Collection
    {
        $records = EggSheet::records($business, $from, $to, $batchId);
        $names = Flocks::all($business)->mapWithKeys(fn ($b) => [(string) $b->getKey() => Flocks::name($b)]);
        $ids = $records->pluck('livestock_batch_id')->map(fn ($id) => (string) $id)->unique()->intersect($names->keys())->values()->all();
        $birds = HeadDays::of($ids, $from, $to);

        return $records->filter(fn (LivestockRecord $r) => isset($names[(string) $r->livestock_batch_id]))->groupBy(fn (LivestockRecord $r) => $r->done_on->toDateString().'|'.$r->livestock_batch_id)
            ->map(function (Collection $rows, string $key) use ($names, $birds) {
                [$day, $id] = explode('|', $key);
                $sum = fn (string $what) => (int) $rows->sum(fn (LivestockRecord $r) => (int) $r->detail($what, 0));
                $good = (int) $rows->sum('qty');

                return (object) ['day' => $day, 'name' => $names[$id], 'batch_id' => $id, 'good' => $good, 'broken' => $sum('broken'), 'small' => $sum('small'), 'birds' => $birds[$id][$day] ?? 0, 'share' => EggWords::share($good + $sum('broken'), $birds[$id][$day] ?? 0)];
            })->sortBy(fn (object $r) => $r->name)->sortByDesc(fn (object $r) => $r->day)->values();
    }

    /** @param Collection<int, object> $rows @return array{good: int, broken: int, small: int} */
    public static function sum(Collection $rows): array
    {
        return ['good' => (int) $rows->sum('good'), 'broken' => (int) $rows->sum('broken'), 'small' => (int) $rows->sum('small')];
    }

    /** On paper, in Excel and as CSV. @param Collection<int, object> $rows */
    public static function export(Business $business, User $user, ReportPeriod $period, Collection $rows, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('poultry_eggs.columns.'.$key), 'money' => false, 'align' => in_array($key, ['day', 'name'], true) ? 'left' : 'right'];
        $n = fn (int $v) => Display::number($v);
        $sum = self::sum($rows);

        return ReportExport::respond($business, $user, ReportRegistry::find(self::KEY), $period, array_map($c, ['day', 'name', 'good', 'trays', 'broken', 'small', 'birds', 'share']),
            $rows->map(fn (object $r) => ['day' => Fmt::date($r->day), 'name' => $r->name, 'good' => $n($r->good), 'trays' => EggWords::trays($r->good), 'broken' => $n($r->broken), 'small' => $n($r->small), 'birds' => $n($r->birds), 'share' => $r->share ?? ''])->all(),
            $rows->isEmpty() ? null : ['day' => __('poultry_eggs.all'), 'name' => '', 'good' => $n($sum['good']), 'trays' => EggWords::trays($sum['good']), 'broken' => $n($sum['broken']), 'small' => $n($sum['small']), 'birds' => '', 'share' => ''], $format, false);
    }
}
