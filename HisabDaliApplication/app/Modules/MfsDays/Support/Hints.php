<?php

namespace App\Modules\MfsDays\Support;

use App\Models\Business;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Modules\MfsFloats\Support\MfsSettings;
use Illuminate\Support\Collection;

/**
 * M65.02 Where to look first when a day does not match: an entry of just that
 * sum, one of half of it (cash in written as cash out makes twice the sum),
 * two alike one after the other, and the last ones. A short list, no
 * judgement. Reads only. Added by hand (batch 39).
 */
final class Hints
{
    /** @param list<array<string, mixed>> $rows from Days::compare @return list<array{entry: MfsEntry, why: string}> why: same, half, twice, last */
    public static function of(Business $business, string $day, array $rows): array
    {
        $off = array_values(array_filter($rows, fn (array $r) => $r['difference'] !== 0));

        if ($off === []) {
            return [];
        }

        $entries = MfsEntry::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('day', $day)->standing()->with('float')->orderByDesc('entered_at')->orderByDesc('id')->limit(1000)->get();
        $found = [];

        foreach ($off as $row) {
            $sum = abs($row['difference']);
            $mine = $row['kind'] === 'drawer' ? $entries : $entries->where('float_id', $row['id']);
            self::take($found, $mine->filter(fn (MfsEntry $e) => $e->amount_paisa === $sum), 'same');
            self::take($found, $mine->filter(fn (MfsEntry $e) => $e->amount_paisa * 2 === $sum), 'half');
        }

        self::take($found, self::twice($entries, $off), 'twice');
        self::take($found, $entries->take(3), 'last');

        return array_slice(array_values($found), 0, (int) MfsSettings::get('hints'));
    }

    /** @param array<string, array{entry: MfsEntry, why: string}> $found */
    private static function take(array &$found, Collection $entries, string $why): void
    {
        foreach ($entries->take(3) as $entry) {
            $found[(string) $entry->getKey()] ??= ['entry' => $entry, 'why' => $why];
        }
    }

    /** The second of two alike, one right after the other. @param Collection<int, MfsEntry> $entries newest first */
    private static function twice(Collection $entries, array $off): Collection
    {
        $entries = $entries->values();
        $ids = array_column($off, 'id');

        return $entries->filter(function (MfsEntry $e, int $i) use ($entries, $ids) {
            $before = $entries[$i + 1] ?? null;

            return $before !== null && $e->n === 1 && $before->n === 1 && $before->float_id === $e->float_id && $before->kind === $e->kind && $before->amount_paisa === $e->amount_paisa && (in_array('drawer', $ids, true) || in_array((string) $e->float_id, $ids, true));
        });
    }
}
