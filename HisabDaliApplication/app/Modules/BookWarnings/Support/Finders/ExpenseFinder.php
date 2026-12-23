<?php

namespace App\Modules\BookWarnings\Support\Finders;

use App\Models\Business;
use App\Modules\BookWarnings\Support\Found;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\Budgets\Support\Headings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M36.06 Expenses: a line far above what its heading usually costs, the same
 * one twice on a day, one written for a day long ago. Only lines of
 * vouchers that stand, and only headings somebody decides on (as in the
 * budget). "Usual" is the median of the earlier lines of the heading in the
 * last months, of the same asset (a car, a plot) when that has enough of
 * its own: one big repair does not move it. A sum that was there twice
 * before in the heading (the rent among small things) is usual too.
 * Added by hand (batch 24).
 */
final class ExpenseFinder implements Finder
{
    public function find(Business $business, array $n, CarbonImmutable $since): array
    {
        $accounts = Headings::of((string) $business->getKey())->ids();

        return $accounts === [] ? [] : [...$this->high($business, $accounts, $n, $since), ...$this->twice($business, $accounts, $n, $since), ...$this->late($business, $accounts, $n, $since)];
    }

    /** @param list<string> $accounts @return list<Found> */
    private function high(Business $business, array $accounts, array $n, CarbonImmutable $since): array
    {
        $months = (int) WarningSettings::get('months');
        [$lines, $values] = $this->lines($business, $accounts);

        $rows = DB::select(<<<SQL
            WITH fresh AS MATERIALIZED (
                SELECT * FROM ({$lines} AND v.created_at >= ? AND v.voucher_date >= ?) l WHERE amount >= ? ORDER BY amount DESC LIMIT ?
            ), old AS MATERIALIZED (
                {$lines} AND v.voucher_date >= (SELECT MIN(day) FROM fresh) - make_interval(months => ?) AND l.account_id IN (SELECT account_id FROM fresh)
            )
            SELECT f.*, u.* FROM fresh f CROSS JOIN LATERAL (
                SELECT COUNT(*) AS all_count, PERCENTILE_DISC(0.5) WITHIN GROUP (ORDER BY o.amount) AS all_usual, COUNT(*) FILTER (WHERE o.amount >= f.amount * 0.8) AS all_big,
                    COUNT(*) FILTER (WHERE o.asset_id = f.asset_id) AS own_count, COUNT(*) FILTER (WHERE o.asset_id = f.asset_id AND o.amount >= f.amount * 0.8) AS own_big, PERCENTILE_DISC(0.5) WITHIN GROUP (ORDER BY o.amount) FILTER (WHERE o.asset_id = f.asset_id) AS own_usual
                FROM old o WHERE o.account_id = f.account_id AND o.voucher_id <> f.voucher_id AND o.day BETWEEN f.day - make_interval(months => ?) AND f.day AND o.written < f.written
            ) u WHERE u.all_count >= ? ORDER BY f.amount DESC
            SQL, [...$values, $since, WarningSettings::today()->subMonthsNoOverflow($months)->toDateString(), $n['expense_least'], (int) WarningSettings::get('candidates'), ...$values, $months, $months, $n['expense_entries']]);

        $out = [];

        foreach ($rows as $r) {
            $own = (int) $r->own_count >= $n['expense_entries'];
            $usual = (int) ($own ? $r->own_usual : $r->all_usual);

            $big = (int) ($own ? $r->own_big : $r->all_big);

            if ($usual > 0 && (int) $r->amount >= $usual * $n['expense_times'] && $big < (int) WarningSettings::get('usual_big')) {
                $out[] = $this->found('expense_high', 'high:'.$r->line_id, $r, ['usual' => $usual, 'entries' => (int) ($own ? $r->own_count : $r->all_count), 'months' => $months, 'own' => $own]);
            }
        }

        return $this->most($out);
    }

    /** The later of two that are alike: heading, sum, day, for whom and for what. @param list<string> $accounts @return list<Found> */
    private function twice(Business $business, array $accounts, array $n, CarbonImmutable $since): array
    {
        [$lines, $values] = $this->lines($business, $accounts);

        $rows = DB::select(<<<SQL
            WITH fresh AS MATERIALIZED (
                SELECT * FROM ({$lines} AND v.created_at >= ?) l WHERE amount >= ? ORDER BY amount DESC LIMIT ?
            ), old AS MATERIALIZED (
                {$lines} AND v.voucher_date IN (SELECT day FROM fresh)
            )
            SELECT f.*, o.voucher_id AS other_id FROM fresh f CROSS JOIN LATERAL (
                SELECT voucher_id FROM old WHERE old.account_id = f.account_id AND old.amount = f.amount AND old.day = f.day AND old.voucher_id <> f.voucher_id
                    AND old.party_id IS NOT DISTINCT FROM f.party_id AND old.asset_id IS NOT DISTINCT FROM f.asset_id AND old.operation_id IS NOT DISTINCT FROM f.operation_id
                    AND (old.written, old.voucher_id) < (f.written, f.voucher_id)
                ORDER BY old.written DESC, old.voucher_id DESC LIMIT 1
            ) o ORDER BY f.amount DESC
            SQL, [...$values, $since, $n['twice_least'], (int) WarningSettings::get('candidates'), ...$values]);

        return $this->most(array_map(fn ($r) => $this->found('expense_twice', 'twice:'.$r->line_id, $r, [], ['other_voucher_id' => (string) $r->other_id]), $rows));
    }

    /** Written long after its day. Not in the first weeks of a business (it brings its old costs in), nor a correction or what the software wrote. @param list<string> $accounts @return list<Found> */
    private function late(Business $business, array $accounts, array $n, CarbonImmutable $since): array
    {
        [$lines, $values] = $this->lines($business, $accounts);
        $begun = CarbonImmutable::parse($business->created_at)->addDays((int) WarningSettings::get('start_days'));

        $rows = DB::select(<<<SQL
            SELECT * FROM ({$lines} AND v.created_at >= ? AND v.ref_voucher_id IS NULL AND v.origin <> 'system'
                AND (v.created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Dhaka')::date - v.voucher_date > ?) l
            WHERE amount >= ? ORDER BY amount DESC LIMIT ?
            SQL, [...$values, $since->max($begun), $n['late_days'], $n['late_least'], (int) WarningSettings::get('per_look')]);

        return array_map(function ($r) {
            $written = CarbonImmutable::parse($r->written, 'UTC')->timezone('Asia/Dhaka')->toDateString();

            return $this->found('expense_late', 'late:'.$r->line_id, $r, ['written' => $written, 'days' => (int) CarbonImmutable::parse($r->day)->diffInDays(CarbonImmutable::parse($written))]);
        }, $rows);
    }

    /** Lines of expenses that stand; more conditions may follow. @param list<string> $accounts @return array{0: string, 1: list<mixed>} */
    private function lines(Business $business, array $accounts): array
    {
        $types = array_values((array) WarningSettings::get('expense_types'));
        $marks = fn (array $list) => implode(', ', array_fill(0, count($list), '?'));

        return [<<<SQL
            SELECT l.id AS line_id, l.voucher_id, l.account_id, COALESCE(l.asset_id, v.asset_id) AS asset_id, COALESCE(l.party_id, v.party_id) AS party_id, COALESCE(l.operation_id, v.operation_id) AS operation_id,
                v.voucher_date AS day, l.amount_paisa AS amount, v.created_at AS written
            FROM vouchers v JOIN voucher_lines l ON l.voucher_id = v.id AND l.line_kind = 'account'
            WHERE v.business_id = ? AND v.status = 'posted' AND v.voucher_type IN ({$marks($types)}) AND l.account_id IN ({$marks($accounts)})
            SQL, [(string) $business->getKey(), ...$types, ...$accounts]];
    }

    private function found(string $kind, string $key, object $r, array $facts, array $refs = []): Found
    {
        return new Found($kind, $key, substr((string) $r->day, 0, 10), (int) $r->amount, $refs + [
            'account_id' => (string) $r->account_id, 'asset_id' => $r->asset_id === null ? null : (string) $r->asset_id, 'party_id' => $r->party_id === null ? null : (string) $r->party_id, 'voucher_id' => (string) $r->voucher_id,
        ], $facts);
    }

    /** The biggest ones: a long list is read by nobody. @param list<Found> $found @return list<Found> */
    private function most(array $found): array
    {
        return array_slice($found, 0, (int) WarningSettings::get('per_look'));
    }
}
