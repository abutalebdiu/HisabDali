<?php

namespace App\Modules\Parties\Support;

use App\Modules\Parties\Models\Party;
use App\Modules\Receivables\Support\DuesBook;
use Carbon\Carbon;

/**
 * M10.06 Dues age list (SRS R1 Part 7 §7.2, BR-M10.06-03): what each
 * customer owes on 1100, split by how old each unpaid part is — 0–30,
 * 31–60, 61–90 and over 90 days — with the age of the oldest unpaid part
 * and the "late" mark when that age is above the party's credit_days.
 *
 * The first-in-first-out matching of payments is the one of M13.04
 * (Receivables DuesBook, read only here): each open item keeps the date of
 * the voucher it came from. Only the "customer" group (1100) is used.
 */
final class DuesAge
{
    public const BUCKETS = ['0_30', '31_60', '61_90', 'over_90'];

    /** Bucket of an age in days. */
    public static function bucket(int $age): string
    {
        [$a, $b, $c] = array_pad(array_map('intval', (array) PartiesSettings::get('credit.age_buckets')), 3, 0);

        return match (true) {
            $age <= $a => '0_30',
            $age <= $b => '31_60',
            $age <= $c => '61_90',
            default => 'over_90',
        };
    }

    /**
     * Customers who owe as of a date, oldest due first.
     *
     * @param  list<string>  $buckets  only parties with something in one of these (empty = all)
     * @return array{rows: list<array>, totals: array<string, int>}
     */
    public static function list(string $businessId, string $asOf, array $buckets = [], string $q = ''): array
    {
        $buckets = array_values(array_intersect($buckets, self::BUCKETS));
        $rows = [];

        foreach (self::customerRows($businessId, $asOf) as $row) {
            $split = array_fill_keys(self::BUCKETS, 0);
            $oldestAge = null;

            foreach ($row['items'] as $item) {
                if ((int) $item['signed'] <= 0) {
                    continue;
                }
                $age = (int) $item['age'];
                $split[self::bucket($age)] += (int) $item['amount'];
                $oldestAge = max($oldestAge ?? 0, $age);
            }

            if ($buckets !== [] && array_sum(array_intersect_key($split, array_flip($buckets))) === 0) {
                continue;
            }

            $rows[] = [
                'party_id' => $row['party_id'],
                'party_name' => $row['party_name'],
                'party_mobile' => $row['party_mobile'],
                'due' => (int) $row['amount'],
                'oldest' => $row['oldest'],
                'oldest_age' => $oldestAge,
                'buckets' => $split,
            ];
        }

        $q = DuesBook::fold($q);
        if ($q !== '') {
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(DuesBook::fold($r['party_name'].' '.$r['party_mobile']), $q)));
        }

        // Credit days and limit of each party, for the late mark and the over-limit mark.
        $parties = Party::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', array_column($rows, 'party_id'))->get(['id', 'credit_days', 'credit_limit_paisa'])->keyBy(fn ($p) => (string) $p->id);

        foreach ($rows as &$r) {
            $p = $parties->get($r['party_id']);
            $r['credit_days'] = $p?->credit_days;
            $r['limit'] = $p?->creditLimit();
            $r['late'] = $p?->credit_days !== null && $r['oldest_age'] !== null && $r['oldest_age'] > (int) $p->credit_days;
            $r['over'] = $r['limit'] !== null && $r['due'] > $r['limit'];
        }
        unset($r);

        usort($rows, fn ($a, $b) => [$b['oldest_age'] ?? -1, $b['due']] <=> [$a['oldest_age'] ?? -1, $a['due']]);

        $totals = array_fill_keys(self::BUCKETS, 0);
        foreach ($rows as $r) {
            foreach ($r['buckets'] as $k => $v) {
                $totals[$k] += $v;
            }
        }
        $totals['due'] = array_sum(array_column($rows, 'due'));
        $totals['parties'] = count($rows);
        $totals['late'] = count(array_filter($rows, fn ($r) => $r['late']));

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** Age in days of a customer's oldest unpaid part, or null when nothing is owed. */
    public static function oldestAge(string $businessId, string $partyId, ?string $asOf = null): ?int
    {
        $asOf ??= now('Asia/Dhaka')->toDateString();

        foreach (self::customerRows($businessId, $asOf) as $row) {
            if ($row['party_id'] === $partyId && $row['oldest'] !== null) {
                return (int) abs(Carbon::parse($row['oldest'])->diffInDays(Carbon::parse($asOf)));
            }
        }

        return null;
    }

    /**
     * Oldest unpaid date per customer: party id => Y-m-d (for the reminder's
     * "oldest due first" order and the aged mode).
     *
     * @return array<string, array{oldest: ?string, due: int}>
     */
    public static function oldestByParty(string $businessId, string $asOf): array
    {
        $out = [];
        foreach (self::customerRows($businessId, $asOf) as $row) {
            $out[$row['party_id']] = ['oldest' => $row['oldest'], 'due' => (int) $row['amount']];
        }

        return $out;
    }

    /** The পাবো rows of the customer group (1100) from M13.04. */
    private static function customerRows(string $businessId, string $asOf): array
    {
        if (! class_exists(DuesBook::class)) {
            return [];
        }

        return array_values(array_filter(DuesBook::rows($businessId, $asOf),
            fn ($r) => $r['group'] === 'customer' && $r['side'] === DuesBook::RECEIVE));
    }
}
