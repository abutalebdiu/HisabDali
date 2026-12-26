<?php

namespace App\Modules\DairyCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M58.04 The costs of cows on paper, in Excel and as CSV (ReportExport). Added by hand (batch 35). */
final class CostsReport
{
    public const KEY = 'agri.livestock.dairy_costs';

    /** @param array<string, mixed> $book of CowCosts::of() */
    public static function respond(Business $b, User $user, ReportPeriod $period, array $book, string $format): Response
    {
        $c = fn (string $key) => ['key' => $key, 'label' => __('dairy_costs.columns.'.$key), 'money' => $key !== 'name', 'align' => $key === 'name' ? 'left' : 'right'];
        $parts = [...CowCosts::PARTS, 'running'];
        $row = fn (string $name, array $money) => ['name' => $name] + array_map(Fmt::money(...), array_intersect_key($money, array_flip($parts)));
        $rows = $book['rows']->map(fn (object $r) => $row($r->unit->label(), $r->money))->all();

        foreach ($book['loose'] as $l) {
            $rows[] = $row($l->name.' ('.__('dairy_costs.no_cow').')', ['feed' => 0, 'treatment' => 0, 'breeding' => 0, 'other' => $l->paisa, 'running' => $l->paisa]);
        }

        // The words with the cost of a litre are a line of the file, not a filter: filters go into the audit log, sums do not.
        ($note = self::note($book)) === '' || $rows === [] || $rows[] = ['name' => $note];
        $sum = $book['cows'];
        $sum['other'] += $book['loose_sum'];
        $sum['running'] = $book['running'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, array_map($c, ['name', ...$parts]), $rows, $rows === [] ? null : $row((string) __('dairy_costs.whole_farm'), $sum), $format, true);
    }

    /** What the cost of a litre was worked out from, and cows that were bought. @param array<string, mixed> $book */
    public static function note(array $book): string
    {
        return implode(' ', array_filter([
            $book['per_litre'] === null ? null : __('dairy_costs.litre_from', ['cost' => Money::show($book['running']), 'n' => Display::quantity(round($book['litres'], 1)), 'each' => Money::show($book['per_litre'])]),
            $book['bought'] === 0 ? null : __('dairy_costs.bought_apart', ['sum' => Money::show($book['bought'])]),
        ]));
    }
}
