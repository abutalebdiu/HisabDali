<?php

namespace App\Modules\FatCosts\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Symfony\Component\HttpFoundation\Response;

/** M59.02 The costs of fattening on paper, in Excel and as CSV (ReportExport). Added by hand (batch 36). */
final class FatCostsReport
{
    public const KEY = 'agri.livestock.fat_costs';

    /** @param array<string, mixed> $book of FatBook::of() */
    public static function respond(Business $b, User $user, ReportPeriod $period, array $book, ?string $lot, string $format): Response
    {
        $names = collect($book['lots'])->mapWithKeys(fn (array $l) => [(string) $l['id'] => $l['name']])->all();
        $text = ['name', 'lot'];
        $columns = array_map(fn (string $k) => ['key' => $k, 'label' => __('fat_costs.columns.'.$k), 'money' => ! in_array($k, $text, true), 'align' => in_array($k, $text, true) ? 'left' : 'right'], [...$text, ...FatBook::PARTS]);
        $shown = $lot === null ? $book['rows'] : $book['rows']->filter(fn (object $r) => (string) $r->lot === $lot)->values();
        $rows = $shown->map(fn (object $r) => ['name' => $r->unit->label(), 'lot' => $names[(string) $r->lot] ?? ''] + array_map(Fmt::money(...), $r->money))->all();
        $sum = FatBook::sum($shown);

        // Of one lot the costs of the whole farm have no place.
        foreach ($lot === null ? $book['loose'] : [] as $l) {
            $rows[] = ['name' => $l->name.' ('.__('fat_costs.no_animal').')', 'lot' => ''] + array_map(Fmt::money(...), ['feed' => 0, 'care' => 0, 'labour' => 0, 'other' => $l->paisa, 'keep' => $l->paisa]);
            $sum['other'] += $l->paisa;
            $sum['keep'] += $l->paisa;
        }

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $period, $columns, $rows, $rows === [] ? null : ['name' => (string) __('fat_costs.total'), 'lot' => ''] + array_map(Fmt::money(...), $sum), $format, true);
    }
}
