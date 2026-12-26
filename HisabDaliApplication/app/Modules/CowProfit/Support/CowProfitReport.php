<?php

namespace App\Modules\CowProfit\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M58.06 Profit by cow on paper, in Excel and as CSV (ReportExport). Added by hand (batch 36). */
final class CowProfitReport
{
    public const KEY = 'agri.livestock.cow_profit';

    /** @param array<string, mixed> $book of CowResults::of() */
    public static function respond(Business $b, User $user, ReportPeriod $period, array $book, bool $common, string $format): Response
    {
        $money = ['milk', 'more', ...CowMoney::COSTS, 'cost', 'left'];
        $keys = ['name', 'litres', ...$money, 'litre_cost', 'litre_in', ...($common ? ['share', 'after'] : [])];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => __('cow_profit.columns.'.$k), 'money' => ! in_array($k, ['name', 'litres'], true), 'align' => $k === 'name' ? 'left' : 'right'], $keys);
        $cells = fn (array $m) => ['litres' => $m['litres'] > 0 ? Display::quantity(round($m['litres'], 1)) : ''] + array_map(Fmt::money(...), array_intersect_key($m, array_flip($money)));
        $litre = fn (?int $p) => $p === null ? '' : Fmt::money($p);
        $rows = $book['rows']->map(fn (object $r) => ['name' => $r->unit->label().($r->dry ? ' ('.__('cow_profit.dry').')' : ''), 'litre_cost' => $litre(CowResults::perLitre($r->money['cost'], $r->money['litres'])), 'litre_in' => $litre(CowResults::perLitre($r->money['milk'], $r->money['litres'])), 'share' => $r->share === null ? '' : Fmt::money($r->share), 'after' => Fmt::money($r->money['left'] - (int) $r->share)] + $cells($r->money))->all();
        $blank = array_fill_keys($keys, '');

        foreach ($book['more'] as $l) {
            $rows[] = ['name' => $l->name.' ('.__('cow_profit.no_cow').')', 'more' => Fmt::money($l->paisa), 'left' => Fmt::money($l->paisa)] + $blank;
        }
        foreach ($book['loose'] as $l) {
            $rows[] = ['name' => $l->name.' ('.__('cow_profit.no_cow').')', 'other' => Fmt::money($l->paisa), 'cost' => Fmt::money($l->paisa), 'left' => Fmt::money(-$l->paisa)] + $blank;
        }

        $sum = $book['sum'];
        $sum['more'] += $book['more_sum'];
        $sum['other'] += $book['loose_sum'];
        $sum['cost'] += $book['loose_sum'];
        $sum['left'] += $book['more_sum'] - $book['loose_sum'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, $columns, $rows, $rows === [] ? null : ['name' => __('cow_profit.whole')] + $cells($sum) + $blank, $format, true);
    }
}
