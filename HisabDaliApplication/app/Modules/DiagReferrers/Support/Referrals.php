<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillLine;
use App\Modules\DiagReferrers\Models\DiagReferral;
use App\Modules\DiagReferrers\Models\DiagReferralLine;
use App\Modules\DiagReferrers\Models\DiagReferralPay;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M77.03 The only writer of diag_referrals, diag_referral_lines and
 * diag_referral_pays: what a referring doctor is owed and was given.
 *
 *  - Counted is a test that stands, whose papers are ready (ready_at), on a
 *    bill that is paid whole, of a day for which there is a rate; each once.
 *    Its base is what was paid for it: the price less its share of the
 *    discount.
 *  - preview() and write() take all of it up to a day that was not counted
 *    yet, so a test that was unpaid last month comes with this one. When a
 *    counted test was dropped, its bill taken back, the doctor on the bill
 *    changed, the discount grew or money of the bill was taken out of the
 *    books, the difference comes off (kind back); when that was put right
 *    again it is added (kind more).
 *  - A bill of a day on which the gate was shut is never counted, also not
 *    after it was opened again.
 *  - give(): never more than the books owe him (2010).
 *  - undo(), undoPay(): through the voucher, so the page of the voucher does
 *    the same (ReferralKeeper). A reckoning goes only while its sum is still
 *    owed: money first.
 *  - ReferralGate is asked by preview() and write() only.
 *  - Locks: the gate (shared), then lock() for the business.
 *
 * No patient and no test stands in what this writes to the books, the change
 * log or the statement; sums stay out of the change log. Added by hand
 * (batch 45).
 */
final class Referrals
{
    /** One writer at a time; inside the caller's transaction. */
    public static function lock(Business|string $b): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['diag_referrals:'.($b instanceof Business ? $b->getKey() : $b)]);
    }

    /**
     * What a reckoning up to this day would hold.
     *
     * @return array{rows: list<array{bill: string, number: int, day: string, base: int, fee: int, tests: int, back: ?string}>, lines: list<array<string, mixed>>, total: int, from: ?string, no_rate: int, shut: int, waiting: int} rows: by bill, for the eye (back: null, or the word for a difference to an earlier one); no_rate: tests without a rate; shut: of days when the gate was shut; waiting: unpaid or not ready
     *
     * @throws ReferralException shut
     */
    public static function preview(Business $b, DiagReferrer $referrer, string $until): array
    {
        ReferralGate::assertOpen($b);
        $id = (string) $referrer->getKey();
        $rates = ReferralRates::all($b);
        $paid = "(select coalesce(sum(case when m.kind = 'in' then m.amount_paisa else -m.amount_paisa end), 0) from diag_bill_money m where m.bill_id = b.id and m.undone_at is null) >= b.net_paisa";
        // Shut on that day: nothing is owed for it, whenever it is counted.
        $then = "exists (select 1 from diag_referral_gates g where g.opinion_on <= b.day and (g.shut_at is null or ((g.shut_at at time zone 'UTC') at time zone 'Asia/Dhaka')::date >= b.day))";
        $open = DB::table('diag_bill_lines as l')->join('diag_bills as b', 'b.id', '=', 'l.bill_id')->leftJoin('diag_tests as t', 't.id', '=', 'l.test_id')->where('b.business_id', $b->getKey())->where('b.referrer_id', $id)->where('b.day', '<=', $until)
            ->where('b.state', DiagBill::OPEN)->where('l.state', DiagBillLine::ON)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('diag_referral_lines as r')->whereColumn('r.bill_line_id', 'l.id')->where('r.stands', true)->where('r.kind', DiagReferralLine::FEE))
            ->orderBy('b.day')->orderBy('b.number')->orderBy('l.sort')->orderBy('l.id')
            ->selectRaw("l.id::text as line, b.id::text as bill, b.number, b.day::text as day, l.test_id::text as test, t.kind, l.price_paisa - l.less_paisa as base, (l.ready_at is not null and {$paid}) as fit, {$then} as then")->get();
        $lines = [];
        [$noRate, $shut, $waiting] = [0, 0, 0];

        foreach ($open as $l) {
            $rate = ReferralRates::pick($rates, $id, $l->test, $l->kind, substr($l->day, 0, 10));

            if ($rate === null) {
                $noRate++;
            } elseif (! $l->then) {
                $shut++;
            } elseif (! $l->fit) {
                $waiting++;
            } elseif (($fee = ReferralRates::fee((int) $l->base, $rate->permyriad, $rate->each_paisa)) > 0) {
                $lines[] = ['bill' => $l->bill, 'number' => (int) $l->number, 'day' => substr($l->day, 0, 10), 'line' => $l->line, 'kind' => DiagReferralLine::FEE, 'base' => (int) $l->base, 'permyriad' => $rate->permyriad, 'each' => $rate->each_paisa, 'fee' => $fee];
            }
        }

        $lines = [...$lines, ...self::back($b, $id)];
        $rows = collect($lines)->groupBy(fn (array $l) => $l['bill'].$l['kind'])->map(fn ($g) => ['bill' => $g[0]['bill'], 'number' => $g[0]['number'], 'day' => $g[0]['day'], 'base' => (int) $g->sum('base'), 'fee' => (int) $g->sum('fee'), 'tests' => $g->count(), 'back' => $g[0]['kind'] === DiagReferralLine::FEE ? null : $g[0]['kind']])->values()->all();
        $days = array_column(array_filter($lines, fn (array $l) => $l['kind'] === DiagReferralLine::FEE), 'day');

        return ['rows' => $rows, 'lines' => $lines, 'total' => (int) array_sum(array_column($lines, 'fee')), 'from' => $days === [] ? null : min($days), 'no_rate' => $noRate, 'shut' => $shut, 'waiting' => $waiting];
    }

    /**
     * @param  int  $seen  the sum that was on the page; another one is shown first
     *
     * @throws ReferralException shut, ahead, nothing, below, changed, and those of Vouchers
     */
    public static function write(Business $b, DiagReferrer $referrer, string $until, int $seen, string $formKey, string $userId): DiagReferral
    {
        return DB::transaction(function () use ($b, $referrer, $until, $seen, $formKey, $userId) {
            ReferralGate::assertOpen($b);
            self::lock($b);
            $have = self::referrals($b)->where('form_key', $formKey)->first();

            if ($have !== null) {
                return $have;
            }

            $until > self::today() && throw new ReferralException('ahead', [], 'until');
            $all = self::preview($b, $referrer, $until);
            $all['lines'] === [] && throw new ReferralException('nothing', [], 'until');
            $all['total'] <= 0 && throw new ReferralException('below', ['sum' => Money::show(-$all['total'])], 'until');
            $all['total'] !== $seen && throw new ReferralException('changed', ['sum' => Money::show($all['total'])], 'until');

            $row = new DiagReferral;
            $row->forceFill(['business_id' => $b->getKey(), 'referrer_id' => $referrer->getKey(), 'from_day' => min($all['from'] ?? $until, $until), 'until_day' => $until, 'total_paisa' => $all['total'], 'form_key' => $formKey, 'created_by' => $userId])->save();

            foreach ($all['lines'] as $l) {
                (new DiagReferralLine)->forceFill(['business_id' => $b->getKey(), 'referral_id' => $row->getKey(), 'bill_id' => $l['bill'], 'bill_line_id' => $l['line'], 'kind' => $l['kind'], 'base_paisa' => $l['base'], 'permyriad' => $l['permyriad'], 'each_paisa' => $l['each'], 'fee_paisa' => $l['fee']])->save();
            }

            $voucher = Vouchers::create($b, 'referral_fee', ['voucher_date' => $until, 'party_id' => (string) $referrer->party_id, 'meta' => ['diag_referral_id' => (string) $row->getKey()]], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($b, ReferralFeeType::COST), 'side' => 'debit', 'amount_paisa' => $all['total']],
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($b, ReferralFeeType::OWED), 'side' => 'credit', 'amount_paisa' => $all['total']],
            ], $userId);
            $row->forceFill(['voucher_id' => $voucher->getKey()])->save();
            self::log('reckoned', $b, $row, $referrer);

            return $row;
        });
    }

    /**
     * Money for him, all of it or a part.
     *
     * @param  array{account_id: string, day: string, form_key: string}  $data
     *
     * @throws ReferralException sum, too_much, and those of Vouchers
     */
    public static function give(Business $b, DiagReferrer $referrer, int $paisa, array $data, string $userId): DiagReferralPay
    {
        return DB::transaction(function () use ($b, $referrer, $paisa, $data, $userId) {
            self::lock($b);
            $have = self::pays($b)->where('form_key', $data['form_key'])->first();

            if ($have !== null) {
                return $have;
            }

            $owed = self::owed($b, $referrer);
            $paisa <= 0 && throw new ReferralException('sum', [], 'amount');
            $paisa > $owed && throw new ReferralException('too_much', ['sum' => Money::show(max(0, $owed))], 'amount');
            $row = new DiagReferralPay;
            $row->forceFill(['business_id' => $b->getKey(), 'referrer_id' => $referrer->getKey(), 'day' => $data['day'], 'paisa' => $paisa, 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            $voucher = Vouchers::create($b, 'referral_fee_pay', ['voucher_date' => $data['day'], 'party_id' => (string) $referrer->party_id, 'meta' => ['diag_referral_pay_id' => (string) $row->getKey()]], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($b, ReferralFeeType::OWED), 'side' => 'debit', 'amount_paisa' => $paisa],
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $data['account_id'], 'side' => 'credit', 'amount_paisa' => $paisa],
            ], $userId);
            $row->forceFill(['voucher_id' => $voucher->getKey()])->save();
            self::log('given', $b, $row, $referrer);

            return $row;
        });
    }

    /** Taken back; its tests can be reckoned again. @throws ReferralException undone, money_first (as VoucherException from ReferralKeeper) */
    public static function undo(DiagReferral $referral, string $reason, string $userId): void
    {
        self::reverse($referral->voucher_id, $referral->stands(), (string) $referral->business_id, $reason, $userId);
    }

    /** The money is back; it is owed again. @throws ReferralException undone */
    public static function undoPay(DiagReferralPay $pay, string $reason, string $userId): void
    {
        self::reverse($pay->voucher_id, $pay->stands(), (string) $pay->business_id, $reason, $userId);
    }

    /** What the books owe him for tests, in paisa: read from the ledger, but never more than was reckoned and not given (the same person may be owed for other things). */
    public static function owed(Business $b, DiagReferrer $referrer): int
    {
        return self::owedAll($b, [$referrer])[(string) $referrer->getKey()];
    }

    /** @param iterable<DiagReferrer> $referrers @return array<string, int> by referrer id */
    public static function owedAll(Business $b, iterable $referrers): array
    {
        $party = collect($referrers)->mapWithKeys(fn (DiagReferrer $r) => [(string) $r->getKey() => (string) $r->party_id])->all();
        $sums = $party === [] ? collect() : DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('a.code', ReferralFeeType::OWED)->whereIn('l.party_id', array_values($party))->groupBy('l.party_id')->selectRaw('l.party_id::text as party, sum(l.credit) - sum(l.debit) as n')->pluck('n', 'party');

        $ids = array_keys($party);
        $fees = self::referrals($b)->whereIn('referrer_id', $ids)->where('state', DiagReferral::OWED)->groupBy('referrer_id')->selectRaw('referrer_id::text as id, sum(total_paisa) as n')->toBase()->pluck('n', 'id');
        $given = self::pays($b)->whereIn('referrer_id', $ids)->where('state', DiagReferralPay::GIVEN)->groupBy('referrer_id')->selectRaw('referrer_id::text as id, sum(paisa) as n')->toBase()->pluck('n', 'id');

        return collect($party)->map(fn (string $p, string $id) => min((int) ($sums[$p] ?? 0), (int) ($fees[$id] ?? 0) - (int) ($given[$id] ?? 0)))->all();
    }

    /** Was there ever money here? Then it is shown, also while the gate is shut. */
    public static function any(Business $b): bool
    {
        return self::referrals($b)->exists();
    }

    /**
     * The account of one doctor in some days: day, number of the bill (or what it was) and sum, nothing else.
     *
     * @return array{before: int, rows: list<array{day: string, what: string, sum: int, left: int}>, after: int}
     */
    public static function statement(Business $b, DiagReferrer $referrer, string $from, string $to): array
    {
        $rows = [];

        foreach (self::referrals($b)->where('referrer_id', $referrer->getKey())->where('state', DiagReferral::OWED)->where('until_day', '<=', $to)->with(['lines' => fn ($q) => $q->with('bill:id,number,day')])->get() as $r) {
            foreach ($r->lines->groupBy(fn (DiagReferralLine $l) => $l->bill_id.$l->kind) as $group) {
                $bill = $group[0]->bill;
                $rows[] = ['at' => $r->until_day->toDateString(), 'sort' => 0, 'day' => $bill->day->toDateString(), 'n' => (int) $bill->number, 'what' => $bill->label().($group[0]->kind === DiagReferralLine::FEE ? '' : ' · '.__('diag_referrers.'.$group[0]->kind)), 'sum' => (int) $group->sum('fee_paisa')];
            }
        }

        foreach (self::pays($b)->where('referrer_id', $referrer->getKey())->where('state', DiagReferralPay::GIVEN)->where('day', '<=', $to)->get() as $p) {
            $rows[] = ['at' => $p->day->toDateString(), 'sort' => 1, 'day' => $p->day->toDateString(), 'n' => 0, 'what' => (string) __('diag_referrers.given'), 'sum' => -$p->paisa];
        }

        usort($rows, fn (array $x, array $y) => [$x['at'], $x['sort'], $x['day'], $x['n']] <=> [$y['at'], $y['sort'], $y['day'], $y['n']]);
        $before = array_sum(array_column(array_filter($rows, fn (array $r) => $r['at'] < $from), 'sum'));
        $left = $before;
        $out = [];

        foreach (array_filter($rows, fn (array $r) => $r['at'] >= $from) as $r) {
            $left += $r['sum'];
            $out[] = ['day' => $r['day'], 'what' => $r['what'], 'sum' => $r['sum'], 'left' => $left];
        }

        return ['before' => $before, 'rows' => $out, 'after' => $left];
    }

    /** @return Builder<DiagReferral> */
    public static function referrals(Business $b): Builder
    {
        return DiagReferral::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    /** @return Builder<DiagReferralPay> */
    public static function pays(Business $b): Builder
    {
        return DiagReferralPay::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // -------------------------------------------------- for ReferralKeeper

    /** Its voucher is about to go, from whatever page. @throws ReferralException money_first, later_first */
    public static function mayGo(Voucher $voucher): void
    {
        self::lock((string) $voucher->business_id);
        $row = DiagReferral::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('referrer')->first();

        if ($row !== null && $row->stands()) {
            $owed = self::owed(Business::query()->findOrFail($voucher->business_id), $row->referrer);
            $owed < $row->total_paisa && throw new ReferralException('money_first', ['name' => $row->referrer->name], 'reason');
            // What came off a test of this one, or was added to it, stands in a later one: that goes first.
            DiagReferralLine::query()->withoutGlobalScope('business')->where('stands', true)->where('kind', '<>', DiagReferralLine::FEE)->where('referral_id', '<>', $row->getKey())
                ->whereIn('bill_line_id', DiagReferralLine::query()->withoutGlobalScope('business')->where('referral_id', $row->getKey())->where('kind', DiagReferralLine::FEE)->select('bill_line_id'))->exists() && throw new ReferralException('later_first', [], 'reason');
        }
    }

    public static function gone(Voucher $voucher): void
    {
        $of = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->with('referrer')->lockForUpdate()->first();
        $business = (string) $voucher->business_id;

        if ($voucher->voucher_type === 'referral_fee_pay' && ($pay = $of(DiagReferralPay::class)) !== null && $pay->stands()) {
            $pay->forceFill(['state' => DiagReferralPay::UNDONE])->save();
            self::log('pay_undone', $business, $pay, $pay->referrer);
        }
        if ($voucher->voucher_type === 'referral_fee' && ($row = $of(DiagReferral::class)) !== null && $row->stands()) {
            $row->forceFill(['state' => DiagReferral::UNDONE])->save();
            DiagReferralLine::query()->withoutGlobalScope('business')->where('referral_id', $row->getKey())->update(['stands' => false, 'updated_at' => now()]);
            self::log('undone', $business, $row, $row->referrer);
        }
    }

    // --------------------------------------------------------------- steps

    /** What was counted before and is not worth that any more, or is again. Of a bill that is not paid whole any more only the part that is paid counts. @return list<array<string, mixed>> */
    private static function back(Business $b, string $referrerId): array
    {
        $paid = "(select coalesce(sum(case when m.kind = 'in' then m.amount_paisa else -m.amount_paisa end), 0) from diag_bill_money m where m.bill_id = b.id and m.undone_at is null)";
        $rows = DB::table('diag_referral_lines as r')->join('diag_referrals as h', 'h.id', '=', 'r.referral_id')->join('diag_bill_lines as l', 'l.id', '=', 'r.bill_line_id')->join('diag_bills as b', 'b.id', '=', 'r.bill_id')
            ->where('r.business_id', $b->getKey())->where('h.referrer_id', $referrerId)->where('r.stands', true)->where('r.kind', DiagReferralLine::FEE)
            ->where(fn ($q) => $q->where('l.state', '<>', DiagBillLine::ON)->orWhere('b.state', '<>', DiagBill::OPEN)->orWhereNull('b.referrer_id')->orWhereColumn('b.referrer_id', '<>', 'h.referrer_id')->orWhereRaw('l.price_paisa - l.less_paisa <> r.base_paisa')->orWhereRaw("{$paid} < b.net_paisa")
                ->orWhereExists(fn ($x) => $x->selectRaw('1')->from('diag_referral_lines as y')->whereColumn('y.bill_line_id', 'r.bill_line_id')->where('y.stands', true)->where('y.kind', '<>', DiagReferralLine::FEE)))
            ->orderBy('b.day')->orderBy('b.number')->orderBy('r.id')
            ->selectRaw("r.bill_line_id::text as line, b.id::text as bill, b.number, b.day::text as day, r.permyriad, r.each_paisa, r.fee_paisa, r.base_paisa, case when l.state = 'on' and b.state = 'open' and b.referrer_id = h.referrer_id then l.price_paisa - l.less_paisa else 0 end as now, b.net_paisa as net, {$paid} as paid,
                (select coalesce(sum(x.fee_paisa), 0) from diag_referral_lines x where x.bill_line_id = r.bill_line_id and x.stands and x.kind <> 'fee') as off")->get();
        $out = [];

        foreach ($rows as $r) {
            $now = (int) $r->paid >= (int) $r->net ? (int) $r->now : intdiv((int) $r->now * max(0, (int) $r->paid), (int) $r->net);
            $should = ReferralRates::fee($now, $r->permyriad === null ? null : (int) $r->permyriad, $r->each_paisa === null ? null : (int) $r->each_paisa);
            $change = $should - ((int) $r->fee_paisa + (int) $r->off);
            $change !== 0 && $out[] = ['bill' => $r->bill, 'number' => (int) $r->number, 'day' => substr($r->day, 0, 10), 'line' => $r->line, 'kind' => $change < 0 ? DiagReferralLine::BACK : DiagReferralLine::MORE, 'base' => $now, 'permyriad' => $r->permyriad, 'each' => $r->each_paisa, 'fee' => $change];
        }

        return $out;
    }

    private static function reverse(?string $voucherId, bool $stands, string $businessId, string $reason, string $userId): void
    {
        DB::transaction(function () use ($voucherId, $businessId, $stands, $reason, $userId) {
            self::lock($businessId);
            $stands || throw new ReferralException('undone', [], 'reason');
            Vouchers::reverse(Voucher::query()->withoutGlobalScope('business')->findOrFail($voucherId), $reason, $userId);
        });
    }

    private static function account(Business $b, string $code): string
    {
        return (string) SystemAccounts::ensure($b, $code)->getKey();
    }

    /** Who and what, never how much. */
    private static function log(string $what, Business|string $b, DiagReferral|DiagReferralPay $row, ?DiagReferrer $referrer): void
    {
        Audit::record('health.diagnostic.referrer.'.$what, $row, summary: (string) __('diag_referrers.audit.'.$what, ['name' => $referrer?->name, 'day' => Display::date($row instanceof DiagReferral ? $row->until_day : $row->day)], 'bn'), business: $b);
    }
}
