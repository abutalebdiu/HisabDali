<?php

namespace App\Modules\Receivables\Support;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\AirTickets\Support\TicketVeil;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M13.04 Who owes the farm and whom the farm owes, with ages (SRS R1 Part 4b
 * FR-M13.04-01 to -07, BR-M13.04-01 to -03, -08). Read only: nothing here
 * posts.
 *
 * Balances are summed from posted ledger_lines with entry_date ≤ as_of
 * (FR-M13.04-02 second case; party_balances of M07.01 is not built, so
 * today is summed too). Ages follow BR-M13.04-02: per party and group (and
 * per account for loans) the signed lines (debit − credit) are matched
 * oldest first (entry_date, posted_at, line_no); a line against the open
 * items settles them, what it cannot use becomes an item on the other side
 * (step 4). A reversed entry and its reversal entry are both left out
 * (step 2) when the reversal is dated on or before as_of.
 */
final class DuesBook
{
    public const RECEIVE = 'receive';

    public const PAY = 'pay';

    public const BUCKETS = ['0_30', '31_90', '91_plus'];

    /**
     * Every row with a non-zero balance as of a date.
     *
     * @return list<array{key: string, party_id: string, party_name: string, party_archived: bool, party_mobile: ?string, group: string, account_code: ?string, account_label: ?string, net: int, side: string, amount: int, advance: bool, oldest: ?string, buckets: array<string, int>, opening: bool, items: list<array>, hidden: bool}> hidden = the items are kept back, only the total is told
     */
    public static function rows(string $businessId, string $asOf): array
    {
        $accounts = self::accounts($businessId);

        if ($accounts === []) {
            return [];
        }

        $lines = self::lines($businessId, array_keys($accounts), $asOf);
        $vouchers = self::vouchers($businessId, $lines->pluck('voucher_id')->filter()->unique()->values()->all());
        $streams = [];

        foreach ($lines as $line) {
            $account = $accounts[(string) $line->account_id];
            $key = implode('|', [(string) $line->party_id, $account['group'], $account['per_account'] ? $account['code'] : '']);
            $streams[$key] ??= ['party_id' => (string) $line->party_id, 'group' => $account['group'], 'account' => $account['per_account'] ? $account : null, 'lines' => []];
            $streams[$key]['lines'][] = $line;
        }

        // Batch 19 (M79.05): what an employee is owed as salary is only for who may see salaries.
        if (($kept = \App\Modules\Payroll\Support\SalaryVeil::rules()) !== []) {
            $streams = array_filter($streams, fn ($s) => collect($s['lines'])->doesntContain(fn ($l) => in_array($l->posting_rule, $kept, true)));
        }

        $parties = Party::withoutGlobalScope('business')->whereIn('id', array_unique(array_column($streams, 'party_id')))
            ->get(['id', 'name', 'mobile', 'status'])->keyBy(fn ($p) => (string) $p->id);
        $rows = [];
        $veil = TicketVeil::isOn();

        foreach ($streams as $key => $stream) {
            $items = self::match($stream['lines'], $vouchers, $asOf);
            $net = array_sum(array_column($items, 'signed'));

            if ($net === 0) {
                continue;
            }

            // Batch 28 (M44.04): what an airline takes for each ticket only for who may see it; the total stays.
            $hidden = $veil && $stream['group'] === 'supplier' && collect($stream['lines'])->contains(fn ($l) => in_array($l->posting_rule, TicketVeil::RULES, true));
            $party = $parties->get($stream['party_id']);
            $side = $net > 0 ? self::RECEIVE : self::PAY;
            $buckets = array_fill_keys(self::BUCKETS, 0);
            foreach ($items as $item) {
                $buckets[$item['bucket']] += $item['amount'];
            }

            $rows[] = [
                'key' => $key,
                'party_id' => $stream['party_id'],
                'party_name' => (string) ($party?->name ?? '—'),
                'party_archived' => $party?->status === Party::ARCHIVED,
                'party_mobile' => $party?->mobile,
                'group' => $stream['group'],
                'account_code' => $stream['account']['code'] ?? null,
                'account_label' => $stream['account']['label'] ?? null,
                'net' => $net,
                'side' => $side,
                'amount' => abs($net),
                // FR-M13.04-03: a customer who paid more, a supplier paid ahead, a worker with more advance than wages.
                'advance' => ($stream['group'] === 'customer' && $net < 0) || (in_array($stream['group'], ['supplier', 'wages'], true) && $net > 0),
                'oldest' => $items[0]['date'] ?? null,
                'buckets' => $buckets,
                'opening' => in_array(true, array_column($items, 'opening'), true),
                'items' => $hidden ? [] : $items,
                'hidden' => $hidden,
            ];
        }

        return $rows;
    }

    /** Rows of one party (every group), for its open items page. */
    public static function forParty(string $businessId, string $partyId, string $asOf): array
    {
        return array_values(array_filter(self::rows($businessId, $asOf), fn ($r) => $r['party_id'] === $partyId));
    }

    /**
     * Filter, sort and total the rows (FR-M13.04-06). Totals are for the
     * whole filter; a party with rows in two groups counts once per side.
     */
    public static function filter(array $rows, array $filters): array
    {
        $group = $filters['group'] ?? 'all';
        $side = $filters['side'] ?? null;
        $bucket = $filters['bucket'] ?? null;
        $q = self::fold((string) ($filters['q'] ?? ''));

        $rows = array_values(array_filter($rows, function ($r) use ($group, $side, $bucket, $q) {
            return ($group === 'all' || $r['group'] === $group)
                && ($side === null || $r['side'] === $side)
                && ($bucket === null || $r['buckets'][$bucket] > 0)
                && ($q === '' || str_contains(self::fold($r['party_name'].' '.$r['party_mobile']), $q));
        }));

        usort($rows, match ($filters['sort'] ?? ReceivablesSettings::get('default_sort')) {
            'oldest_first' => fn ($a, $b) => [$a['oldest'], $b['amount'] * -1] <=> [$b['oldest'], $a['amount'] * -1],
            'name' => fn ($a, $b) => [mb_strtolower($a['party_name']), $a['group']] <=> [mb_strtolower($b['party_name']), $b['group']],
            default => fn ($a, $b) => [$b['amount'], $a['party_name']] <=> [$a['amount'], $b['party_name']],
        });

        $totals = [];
        foreach ([self::RECEIVE, self::PAY] as $s) {
            $of = array_filter($rows, fn ($r) => $r['side'] === $s);
            $buckets = array_fill_keys(self::BUCKETS, 0);
            foreach ($of as $r) {
                foreach ($r['buckets'] as $b => $amount) {
                    $buckets[$b] += $amount;
                }
            }
            $totals[$s] = [
                'amount' => array_sum(array_column($of, 'amount')),
                'rows' => count($of),
                'parties' => count(array_unique(array_column($of, 'party_id'))),
                'buckets' => $buckets,
            ];
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** Bucket of an age in days (BR-M13.04-03). */
    public static function bucket(int $age): string
    {
        [$first, $second] = ReceivablesSettings::ageing();

        return $age <= $first ? '0_30' : ($age <= $second ? '31_90' : '91_plus');
    }

    /** Lower case with Bangla digits as Latin, so "০১৭" finds "017" (FR-M13.04 q). */
    public static function fold(string $text): string
    {
        return mb_strtolower(strtr(trim($text), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    /**
     * Match one stream oldest first. Returns the items still open, oldest
     * first: date, amount (positive), signed, age, bucket, document.
     */
    private static function match(array $lines, array $vouchers, string $asOf): array
    {
        $open = [];
        $asOfDate = Carbon::parse($asOf);

        foreach ($lines as $line) {
            $amount = (int) $line->debit - (int) $line->credit;

            while ($amount !== 0 && $open !== [] && ($open[0]['signed'] > 0) !== ($amount > 0)) {
                $use = min(abs($amount), abs($open[0]['signed']));
                $open[0]['signed'] += $open[0]['signed'] > 0 ? -$use : $use;
                $amount += $amount > 0 ? -$use : $use;

                if ($open[0]['signed'] === 0) {
                    array_shift($open);
                }
            }

            if ($amount !== 0) {
                $voucher = $line->voucher_id ? ($vouchers[(string) $line->voucher_id] ?? null) : null;
                $open[] = [
                    'signed' => $amount,
                    'original' => abs((int) $line->debit - (int) $line->credit),
                    'date' => Carbon::parse($line->entry_date)->toDateString(),
                    'voucher_id' => $voucher['id'] ?? null,
                    'number' => $voucher['number'] ?? null,
                    'voucher_type' => $voucher['voucher_type'] ?? null,
                    'description' => \App\Modules\Operations\Support\OthersWork::clean($line->line_description ?: $line->description),
                    'account_id' => (string) $line->account_id,
                    'opening' => ($voucher['voucher_type'] ?? null) === ReceivablesSettings::get('opening_type'),
                ];
            }
        }

        return array_map(function ($item) use ($asOfDate) {
            $age = (int) abs(Carbon::parse($item['date'])->diffInDays($asOfDate));

            return $item + ['amount' => abs($item['signed']), 'age' => $age, 'bucket' => self::bucket($age)];
        }, $open);
    }

    /** id => [group, code, label, per_account] of the group accounts of the business. */
    private static function accounts(string $businessId): array
    {
        $byCode = [];
        foreach (ReceivablesSettings::groups() as $group => $def) {
            foreach ((array) ($def['accounts'] ?? []) as $code) {
                $byCode[(string) $code] = ['group' => $group, 'per_account' => (bool) ($def['one_row_per_account'] ?? false)];
            }
        }

        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('code', array_keys($byCode))
            ->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $byCode[(string) $a->code] + ['code' => (string) $a->code, 'label' => $a->label()]])
            ->all();
    }

    /** The party lines on those accounts up to as_of, reversed pairs left out, oldest first. */
    private static function lines(string $businessId, array $accountIds, string $asOf)
    {
        return JournalLine::withoutGlobalScope('business')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_lines.business_id', $businessId)
            ->whereIn('ledger_lines.account_id', $accountIds)
            ->whereNotNull('ledger_lines.party_id')
            ->where('ledger_lines.entry_date', '<=', $asOf)
            // Step 2: a reversal entry, and an entry reversed on or before as_of, are both left out.
            ->whereNull('ledger_entries.reverses_entry_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ledger_entries AS r')
                ->whereColumn('r.reverses_entry_id', 'ledger_entries.id')
                ->where('r.entry_date', '<=', $asOf))
            // Batch 30 (M49.03): what an association lent to a member only for who may see such loans.
            ->when(! \App\Support\Access\Access::allows('community.association.loan.view'), fn ($q) => $q->where(fn ($w) => $w->whereNull('ledger_lines.operation_id')
                ->orWhereNotIn('ledger_lines.operation_id', DB::table('loans')->where('business_id', $businessId)->whereNotNull('charge_account')->select('operation_id'))))
            ->orderBy('ledger_lines.entry_date')->orderBy('ledger_entries.posted_at')->orderBy('ledger_lines.line_no')
            ->get([
                'ledger_lines.entry_date', 'ledger_lines.line_no', 'ledger_lines.account_id', 'ledger_lines.party_id',
                'ledger_lines.debit', 'ledger_lines.credit', 'ledger_lines.description AS line_description',
                'ledger_entries.voucher_id', 'ledger_entries.description', 'ledger_entries.posted_at', 'ledger_entries.posting_rule',
            ]);
    }

    /** voucher id => id, number, voucher_type. */
    private static function vouchers(string $businessId, array $ids): array
    {
        if ($ids === [] || ! class_exists(Voucher::class)) {
            return [];
        }

        return Voucher::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)
            ->get(['id', 'number', 'voucher_type'])
            ->mapWithKeys(fn ($v) => [(string) $v->id => ['id' => (string) $v->id, 'number' => $v->number, 'voucher_type' => $v->voucher_type]])
            ->all();
    }
}
