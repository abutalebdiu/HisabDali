<?php

namespace App\Modules\Billing\Support;

use DateTimeImmutable;

/**
 * The sums of a platform invoice (M32.02, M32.03): billing periods, the part
 * of a month, units above the free number, discount and VAT. Added by hand.
 *
 * Plain PHP: dates are "Y-m-d" text and money is whole paisa, no database
 * and no Laravel, so every rule here can be tested on its own.
 *
 * Rules (Plan/02 "Subscription billing flow", prepaid, at the start of the month):
 *  - fees follow the calendar month, so all businesses of one owner come on
 *    one invoice a month;
 *  - a first period that starts in the middle of a month is charged by its
 *    days (price × days ÷ days of that month); when $shortDays days or fewer
 *    are left in the month, the next full month is added to it, so nobody
 *    gets an invoice for three days;
 *  - the multi-business discount counts on the plan fee only, never on
 *    add-ons (Plan/02 "অন্য নিয়ম");
 *  - VAT is worked out once on the invoice, on the sum after discount.
 */
final class InvoiceMath
{
    /**
     * The period that starts on $from.
     *
     * @return array{start: string, end: string, months: float}
     */
    public static function period(string $from, int $shortDays = 0): array
    {
        $start = self::day($from);
        $end = $start->modify('last day of this month');
        $left = self::days($from, $end->format('Y-m-d'));

        if ($start->format('j') !== '1' && $left <= $shortDays) {
            $end = $end->modify('first day of next month')->modify('last day of this month');
        }

        $to = $end->format('Y-m-d');

        return ['start' => $from, 'end' => $to, 'months' => self::months($from, $to)];
    }

    /** Months between two days, both counted: 1 Jan to 31 Jan is 1, 17 Jan to 31 Jan is 15/31. */
    public static function months(string $from, string $to): float
    {
        $months = 0.0;

        foreach (self::monthParts($from, $to) as [$days, $inMonth]) {
            $months += $days / $inMonth;
        }

        return round($months, 4);
    }

    /** Fee of a period: the monthly price for each month, by days in a part month, to the nearest $roundTo paisa. */
    public static function fee(int $monthlyPaisa, string $from, string $to, int $roundTo = 1): int
    {
        $sum = 0.0;

        foreach (self::monthParts($from, $to) as [$days, $inMonth]) {
            $sum += $monthlyPaisa * $days / $inMonth;
        }

        $roundTo = max(1, $roundTo);

        return (int) (round($sum / $roundTo) * $roundTo);
    }

    /** Discount in paisa, rounded down so the customer's price is never below the promise by more than a paisa. */
    public static function discount(int $paisa, float $percent): int
    {
        return (int) floor($paisa * max(0.0, min(100.0, $percent)) / 100 + 1e-9);
    }

    /** VAT on top of $netPaisa, to the nearest paisa. */
    public static function vat(int $netPaisa, float $percent): int
    {
        return (int) round($netPaisa * max(0.0, $percent) / 100);
    }

    /**
     * Units to charge for one add-on in a month (M32.02).
     *
     *  - peak: the highest daily number of the month, minus the free ones;
     *  - prorate: for each day the units above the free number, summed and
     *    divided by the days of the month (two extra users for 10 of 30 days
     *    = 0.67). A day without a count (the job did not run) takes the count
     *    of the day before; days before the first count are zero.
     *
     * @param  array<string, int>  $daily  "Y-m-d" => number on that day
     */
    public static function units(array $daily, int $free, string $basis, string $monthStart): float
    {
        if ($daily === []) {
            return 0.0;
        }

        if ($basis !== 'prorate') {
            return (float) max(0, max($daily) - $free);
        }

        $first = self::day($monthStart)->modify('first day of this month');
        $length = (int) $first->format('t');
        $sum = 0;
        $last = 0;

        for ($i = 0; $i < $length; $i++) {
            $day = $first->modify("+{$i} days")->format('Y-m-d');
            $last = $daily[$day] ?? $last;
            $sum += max(0, $last - $free);
        }

        return round($sum / $length, 2);
    }

    /**
     * Totals of an invoice from its lines.
     *
     * @param  list<array{gross_paisa: int, discount_paisa: int, amount_paisa: int}>  $lines
     * @return array{subtotal_paisa: int, discount_paisa: int, net_paisa: int, vat_paisa: int, total_paisa: int}
     */
    public static function totals(array $lines, float $vatPercent): array
    {
        $gross = array_sum(array_column($lines, 'gross_paisa'));
        $discount = array_sum(array_column($lines, 'discount_paisa'));
        $net = $gross - $discount;
        $vat = self::vat($net, $vatPercent);

        return ['subtotal_paisa' => $gross, 'discount_paisa' => $discount, 'net_paisa' => $net, 'vat_paisa' => $vat, 'total_paisa' => $net + $vat];
    }

    /**
     * One business's part of the VAT and total of a shared invoice, so each
     * business can write its own expense; the parts always add up to the
     * total (the last one takes the rounding).
     *
     * @param  array<string, int>  $netByBusiness  business id => net paisa
     * @return array<string, int> business id => total paisa
     */
    public static function shares(array $netByBusiness, int $totalPaisa): array
    {
        $net = array_sum($netByBusiness);
        $out = [];
        $given = 0;
        $keys = array_keys($netByBusiness);

        foreach ($keys as $i => $id) {
            $part = $i === count($keys) - 1 ? $totalPaisa - $given : ($net > 0 ? intdiv($totalPaisa * $netByBusiness[$id], $net) : 0);
            $out[$id] = $part;
            $given += $part;
        }

        return $out;
    }

    /** Days between two days, both counted. */
    public static function days(string $from, string $to): int
    {
        return $from > $to ? 0 : (int) self::day($from)->diff(self::day($to))->days + 1;
    }

    /** @return list<array{0: int, 1: int}> [days used, days of that month] for each month touched */
    private static function monthParts(string $from, string $to): array
    {
        $parts = [];
        $cursor = $from;

        while ($cursor <= $to) {
            $monthEnd = self::day($cursor)->modify('last day of this month')->format('Y-m-d');
            $stop = min($monthEnd, $to);
            $parts[] = [self::days($cursor, $stop), (int) self::day($cursor)->format('t')];
            $cursor = self::day($monthEnd)->modify('+1 day')->format('Y-m-d');
        }

        return $parts;
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00:00', new \DateTimeZone('UTC'));
    }
}
