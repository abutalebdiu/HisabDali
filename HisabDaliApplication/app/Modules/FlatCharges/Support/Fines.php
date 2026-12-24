<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Modules\Flats\Support\FlatSettings;
use Carbon\CarbonImmutable;

/**
 * M50.02 The fine for a month of the service charge that was not paid by the
 * last day, as the association set it (no rule at the start): so much for
 * each such month, with a most for one payment on wish.
 *
 * Only a proposal for who takes the money: it is written when it is paid, and
 * never a debt. A month is asked for once: what was settled with a payment
 * (flat_receipts.fined_until, also when the fine was left out) is not asked
 * again. Nothing is asked for what was owed before HisabDali, for the reserve
 * fund or for single dues. Added by hand (batch 31).
 */
final class Fines
{
    /** @return array{paisa: int, last_day: ?int, most: ?int}|null null = no fine */
    public static function rule(Business $business): ?array
    {
        $set = FlatSettings::of($business);

        return (int) $set['fine_paisa'] > 0 ? ['paisa' => (int) $set['fine_paisa'], 'last_day' => $set['last_day'] === null ? null : (int) $set['last_day'], 'most' => (int) $set['fine_most_paisa'] > 0 ? (int) $set['fine_most_paisa'] : null] : null;
    }

    /** The last day to pay the charge of a month. @param string $month YYYY-MM or a day of it */
    public static function deadline(string $month, ?int $lastDay): string
    {
        $first = CarbonImmutable::parse(substr($month, 0, 7).'-01');

        return $first->setDay(min($lastDay ?? 31, $first->daysInMonth))->toDateString();
    }

    /**
     * @param  array{paisa: int, last_day: ?int, most: ?int}|null  $rule
     * @param  array<string, mixed>  $state  of Charges::state()
     * @return array{paisa: int, until: ?string, months: list<string>} until: the last due day it is for
     */
    public static function ask(?array $rule, array $state, string $day): array
    {
        if ($rule === null) {
            return ['paisa' => 0, 'until' => null, 'months' => []];
        }

        $done = substr((string) ($state['fined_until'] ?? ''), 0, 7);
        $late = array_filter($state['charge']['unpaid'], fn (array $u) => ! $u['opening'] && substr($u['day'], 0, 7) > $done && $day > self::deadline($u['day'], $rule['last_day']));
        $months = array_values(array_unique(array_map(fn (array $u) => substr($u['day'], 0, 7), $late)));
        $sum = count($months) * $rule['paisa'];

        return ['paisa' => $rule['most'] === null ? $sum : min($sum, $rule['most']), 'until' => $late === [] ? null : max(array_column($late, 'day')), 'months' => $months];
    }
}
