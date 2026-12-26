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
    /**
     * Animals whose milk may not be sold on a day; their milk can be kept
     * apart from that of the others (batch 36).
     *
     * @return array<string, array{name: string, until: string}> by unit id
     */
    public static function milk(Business $business, string $day): array
    {
        $holders = Units::holders($business)->filter(fn (object $h) => $h->batch === null && $h->unit->isAnimal());
        $waits = Records::waitingMany($holders->map(fn (object $h) => (string) $h->unit->getKey())->values()->all(), $day);

        return $holders->filter(fn (object $h) => isset($waits[$h->key]['milk']))->mapWithKeys(fn (object $h) => [(string) $h->unit->getKey() => ['name' => $h->label, 'until' => $waits[$h->key]['milk']['until']]])->all();
    }

    /**
     * @param  list<string>  $apart  animals that were kept apart, when nothing is chosen (batch 36)
     * @return list<array{name: string, until: string}> of the animal or batch, or of all of them when nothing is chosen
     */
    public static function on(Business $business, ?LivestockUnit $unit, ?LivestockBatch $batch, string $what, string $day, array $apart = []): array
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
            $holders = Units::holders($business)->reject(fn (object $h) => $h->batch === null && in_array((string) $h->unit->getKey(), $apart, true));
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
