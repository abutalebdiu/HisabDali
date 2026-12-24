<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopSettings;
use Carbon\CarbonImmutable;

/**
 * M49.02 The fine for savings that come late, as the society set it (no rule
 * at the start): so much for every due day that is more than N days late, or
 * so much for every month that has such a day, with a most on wish.
 *
 * Only a proposal for who collects: it is written when it is paid, and never
 * a debt. A due day is asked for once: what was settled with a payment
 * (coop_saving_rows.fined_until, also when the fine was left out) is not
 * asked again. Nothing is asked for days from before HisabDali. Added by hand
 * (batch 30).
 */
final class Fines
{
    public const DAY = 'day';

    public const MONTH = 'month';

    public const KINDS = [self::DAY, self::MONTH];

    /** @return array{kind: string, paisa: int, after: int, most: ?int}|null null = no fine */
    public static function rule(Business $business): ?array
    {
        $set = CoopSettings::of($business);

        return in_array($set['fine_kind'] ?? null, self::KINDS, true) && (int) $set['fine_paisa'] > 0
            ? ['kind' => (string) $set['fine_kind'], 'paisa' => (int) $set['fine_paisa'], 'after' => max(0, (int) $set['fine_after']), 'most' => (int) $set['fine_most_paisa'] > 0 ? (int) $set['fine_most_paisa'] : null]
            : null;
    }

    /**
     * @param  array{kind: string, paisa: int, after: int, most: ?int}|null  $rule
     * @param  array<string, mixed>|null  $state  of Savings::states()
     * @return array{paisa: int, until: ?string, times: int} until: the last due day it is for
     */
    public static function ask(?array $rule, ?array $state, string $day): array
    {
        if ($rule === null || $state === null) {
            return ['paisa' => 0, 'until' => null, 'times' => 0];
        }

        $late = CarbonImmutable::parse($day)->subDays($rule['after'])->toDateString();
        $done = (string) ($state['fined_until'] ?? '');
        $days = array_values(array_filter(array_map(fn (array $u) => $u['opening'] ? null : $u['day'], $state['unpaid']), fn (?string $d) => $d !== null && $d < $late && $d > $done));
        // A month is asked for once, also when another week of it is late now.
        $of = $rule['kind'] === self::DAY ? $days : array_unique(array_filter(array_map(fn (string $d) => substr($d, 0, 7), $days), fn (string $m) => $m > substr($done, 0, 7)));
        $sum = count($of) * $rule['paisa'];

        return ['paisa' => $rule['most'] === null ? $sum : min($sum, $rule['most']), 'until' => $days === [] ? null : max($days), 'times' => count($of)];
    }
}
