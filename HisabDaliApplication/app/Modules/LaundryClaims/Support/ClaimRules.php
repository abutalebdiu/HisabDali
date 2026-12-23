<?php

namespace App\Modules\LaundryClaims\Support;

use App\Models\Business;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Stock\Support\Num;

/**
 * M43.05 The laundry's own rule for what clothes are paid: at most so many
 * times the price of the work, or a percent of what they were worth by their
 * age. None at the start: then nothing is proposed. It is only a proposal;
 * a person decides. No rule of the law with a figure is known to us. Added
 * by hand (batch 27).
 */
final class ClaimRules
{
    /** @return array{times: ?int, ages: list<array{months: int, percent: int}>} */
    public static function of(Business $business): array
    {
        $set = LaundrySettings::of($business);
        $ages = array_values(array_filter((array) ($set['claim_ages'] ?? []), fn ($r) => (int) ($r['months'] ?? 0) > 0));
        usort($ages, fn ($a, $b) => $a['months'] <=> $b['months']);

        return ['times' => ($t = (int) ($set['claim_times'] ?? 0)) > 0 ? $t : null, 'ages' => array_map(fn ($r) => ['months' => (int) $r['months'], 'percent' => (int) $r['percent']], $ages)];
    }

    /** @param list<array{months: int, percent: int}> $ages */
    public static function save(Business $business, ?int $times, array $ages): void
    {
        LaundrySettings::save($business, ['claim_times' => $times, 'claim_ages' => array_values($ages)]);
    }

    /**
     * What the rule comes to; the lower one where both fit. Null: no rule, or it needs something nobody has written.
     *
     * @return array{paisa: int, how: string}|null how: times, age
     */
    public static function propose(Business $business, int $workPaisa, ?int $worthPaisa, ?int $ageMonths): ?array
    {
        $rule = self::of($business);
        $sums = [];

        if ($rule['times'] !== null && $workPaisa > 0) {
            $sums['times'] = $rule['times'] * $workPaisa;
        }
        if ($worthPaisa !== null && $ageMonths !== null) {
            foreach ($rule['ages'] as $row) {
                if ($ageMonths <= $row['months']) {
                    $sums['age'] = Num::mulDiv($worthPaisa, $row['percent'], 100);
                    break;
                }
            }
        }
        // More than it was worth is never proposed.
        if ($worthPaisa !== null && isset($sums['times'])) {
            $sums['times'] = min($worthPaisa, $sums['times']);
        }

        asort($sums);

        return $sums === [] ? null : ['paisa' => reset($sums), 'how' => array_key_first($sums)];
    }
}
