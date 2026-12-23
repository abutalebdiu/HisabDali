<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M30.02 Days after a medicine that are not over on the day something is
 * sold, eaten or given away. The days themselves are what the farmer typed
 * from the packet (Records::waiting). Reads only. Added by hand (batch 25).
 */
final class Waiting
{
    /** @return list<array{name: string, until: string}> of the animal or batch, or of all of them when nothing is chosen */
    public static function on(Business $business, ?LivestockUnit $unit, ?LivestockBatch $batch, string $what, string $day): array
    {
        $things = match ($what) {
            LivestockTradeLine::HEADS => ['meat', 'fish'],
            'milk', 'eggs' => [$what],
            default => [],
        };

        if ($things === []) {
            return [];
        }

        if ($unit !== null) {
            $rows = [['name' => ($batch ?? $unit)->label(), 'waits' => Records::waiting($unit, $batch, $day)]];
        } else {
            $holders = Units::holders($business);
            $waits = Records::waitingMany($holders->map(fn (object $h) => (string) $h->unit->getKey())->unique()->values()->all(), $day);
            $rows = $holders->map(fn (object $h) => ['name' => $h->label, 'waits' => $waits[$h->key] ?? []])->values()->all();
        }

        $out = [];

        foreach ($rows as $row) {
            $until = array_column(array_intersect_key($row['waits'], array_flip($things)), 'until');
            $until === [] || $out[] = ['name' => $row['name'], 'until' => max($until)];
        }

        return $out;
    }

    /** "লালী, ২৮-১২-২০২৬ পর্যন্ত". @param list<array{name: string, until: string}> $waits */
    public static function text(array $waits): string
    {
        return implode('; ', array_map(fn (array $w) => __('livestock_books.wait_one', ['name' => $w['name'], 'day' => Display::date(CarbonImmutable::parse($w['until']))]), $waits));
    }
}
