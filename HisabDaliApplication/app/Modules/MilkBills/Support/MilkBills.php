<?php

namespace App\Modules\MilkBills\Support;

use App\Models\Business;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\MilkException;
use App\Modules\MilkCustomers\Support\MilkSettings;
use App\Modules\MilkCustomers\Support\Prices;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M58.05 Bills of milk customers: the only writer of milk_bills and of the
 * two columns of a bill on milk_deliveries.
 *
 *  - A bill is one sale of milk on credit (Trades), dated on its last day and
 *    shared over the cows by what they gave from its first to its last day.
 *  - A delivery is on one bill: they are taken while the business is held,
 *    and only those that are on none (milk_bill_id).
 *  - The sum is the sum of the deliveries, each at the price of its day; the
 *    price is written on them, so a price changed later moves nothing.
 *  - Taking the bill, its sale or its voucher back frees the milk again
 *    (BillFollower), from whatever page.
 *
 * Added by hand (batch 36).
 */
final class MilkBills
{
    /** Given to customers in these days and on no bill yet, at their prices (milk without a price counts 0). @return array{litres: float, paisa: int} */
    public static function open(Business $b, string $from, string $to): array
    {
        $r = DB::query()->fromSub(Deliveries::priced($b)->whereNull('d.milk_bill_id')->whereBetween('d.day', [$from, $to]), 'm')->selectRaw('coalesce(sum(qty), 0) as litre, coalesce(sum(paisa), 0)::bigint as paisa')->first();

        return ['litres' => (float) $r->litre, 'paisa' => (int) $r->paisa];
    }

    /** The first day with milk that is on no bill, before a day; null: none. */
    public static function firstOpen(Business $b, ?string $before = null): ?string
    {
        $day = DB::table('milk_deliveries')->where('business_id', $b->getKey())->whereNull('milk_bill_id')->where('qty', '>', 0)->when($before !== null, fn ($q) => $q->where('day', '<', $before))->min('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * What a bill of these days would hold, for each customer with milk on no bill, in the order of the round.
     *
     * @return array<string, array{customer: MilkCustomer, litres: float, paisa: int, first: string, last: string, bare: float, due: int}> by customer id; bare = litres without a price, due = owed before this bill
     */
    public static function preview(Business $b, string $from, string $to, ?string $customerId = null): array
    {
        $rows = DB::query()->fromSub(Deliveries::priced($b)->whereNull('d.milk_bill_id')->whereBetween('d.day', [$from, $to])->when($customerId, fn ($q) => $q->where('d.milk_customer_id', $customerId)), 'm')->groupBy('milk_customer_id')
            ->selectRaw('milk_customer_id as id, sum(qty) as litre, coalesce(sum(paisa), 0)::bigint as paisa, min(day) as first, max(day) as last, coalesce(sum(qty) filter (where price is null), 0) as bare')->get()->keyBy('id');
        $customers = MilkCustomer::query()->withoutGlobalScope('business')->whereIn('id', $rows->keys())->with('party')->orderBy('round_no')->orderBy('created_at')->get();
        $due = PartyBalances::receivables((string) $b->getKey(), $customers->map(fn (MilkCustomer $c) => (string) $c->party_id)->all());

        return $customers->mapWithKeys(function (MilkCustomer $c) use ($rows, $due) {
            $r = $rows[(string) $c->getKey()];

            return [(string) $c->getKey() => ['customer' => $c, 'litres' => (float) $r->litre, 'paisa' => (int) $r->paisa, 'first' => substr((string) $r->first, 0, 10), 'last' => substr((string) $r->last, 0, 10), 'bare' => (float) $r->bare, 'due' => $due[(string) $c->party_id] ?? 0]];
        })->all();
    }

    /**
     * Bills of many customers in one press, each a step of its own: one that
     * is refused does not stop the others, and the same form sent again makes
     * nothing twice.
     *
     * @param  array<string, array{seen: int, less: int, note: ?string}>  $rows  by customer id; seen = the sum the page showed
     * @return array{made: list<MilkBill>, refused: array<string, array{name: string, why: string}>}
     */
    public static function make(Business $b, string $from, string $to, array $rows, string $formKey, ?string $userId): array
    {
        $out = ['made' => [], 'refused' => []];
        $names = MilkCustomer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', array_keys($rows))->with('party')->orderBy('round_no')->orderBy('created_at')->get();

        foreach ($names as $c) {
            $id = (string) $c->getKey();

            try {
                $out['made'][] = self::one($b, $c, $from, $to, $rows[$id], $formKey, $userId);
            } catch (\Throwable $e) {
                $why = $e instanceof MilkException || $e instanceof LivestockBooksException || $e instanceof LivestockException ? $e->userMessage() : (Vouchers::message($e) ?? throw $e);
                $out['refused'][$id] = ['name' => $c->party->name, 'why' => $why];
            }
        }

        return $out;
    }

    /**
     * @param  array{seen: int, less: int, note: ?string}  $row
     *
     * @throws MilkException bill_days, bill_nothing, bill_price, bill_changed, bill_less; and those of Trades
     */
    public static function one(Business $b, MilkCustomer $c, string $from, string $to, array $row, string $formKey, ?string $userId): MilkBill
    {
        self::checkDays($from, $to);

        return DB::transaction(function () use ($b, $c, $from, $to, $row, $formKey, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $key = Uuid::uuid5(strtolower($formKey), (string) $c->getKey())->toString();
            $again = MilkBill::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            $milk = Deliveries::priced($b)->where('d.milk_customer_id', $c->getKey())->whereNull('d.milk_bill_id')->whereBetween('d.day', [$from, $to])->orderBy('d.day')->lockForUpdate()->get();

            if ($milk->isEmpty()) {
                throw new MilkException('bill_nothing');
            }
            if ($milk->contains(fn (object $d) => $d->price === null)) {
                throw new MilkException('bill_price');
            }

            $gross = (int) $milk->sum(fn (object $d) => (int) $d->paisa);
            $less = max(0, (int) $row['less']);

            if ($gross !== (int) $row['seen']) {
                throw new MilkException('bill_changed');
            }
            if ($less >= $gross) {
                throw new MilkException('bill_less');
            }

            // In hundredths of a litre, so that nothing is lost in adding.
            $litres = number_format($milk->sum(fn (object $d) => (int) round((float) $d->qty * 100)) / 100, 2, '.', '');
            [$first, $last] = [substr((string) $milk->first()->day, 0, 10), substr((string) $milk->last()->day, 0, 10)];
            $note = (string) __('milk_bills.trade_note', ['from' => Display::date(CarbonImmutable::parse($first)), 'to' => Display::date(CarbonImmutable::parse($last))], 'bn');

            $trade = Trades::write($b, null, [
                'form_key' => $key, 'kind' => LivestockTrade::SALE, 'what' => 'milk', 'done_on' => $last, 'shared_from' => $first, 'lines' => [['qty' => $litres, 'amount_paisa' => $gross - $less]],
                'party_id' => (string) $c->party_id, 'pay' => 'due', 'wait_asked' => true, 'note' => $note,
            ], $userId);

            $bill = new MilkBill;
            $bill->forceFill([
                'business_id' => $b->getKey(), 'milk_customer_id' => $c->getKey(), 'livestock_trade_id' => $trade->getKey(), 'form_key' => $key, 'from_on' => $first, 'to_on' => $last, 'litres' => $litres,
                'gross_paisa' => $gross, 'less_paisa' => $less, 'less_note' => $less > 0 ? (($row['note'] ?? null) ?: null) : null, 'total_paisa' => $gross - $less, 'created_by' => $userId,
            ])->save();

            $n = DB::update('update milk_deliveries as d set billed_price_paisa = '.Prices::LITRE.', milk_bill_id = ?, updated_at = ? where d.milk_bill_id is null and d.id in ('.implode(',', array_fill(0, $milk->count(), '?')).')', [(string) $bill->getKey(), now(), ...$milk->pluck('id')->all()]);

            if ($n !== $milk->count() || (int) DB::query()->fromSub(Deliveries::priced($b)->where('d.milk_bill_id', $bill->getKey()), 'm')->sum('paisa') !== $gross) {
                throw new MilkException('bill_changed');
            }

            $bill->setRelation('trade', $trade)->setRelation('customer', $c);
            Audit::record('agri.livestock.milk.bill.created', $bill, summary: (string) __('milk_bills.audit.created', ['name' => $c->party->name, 'from' => Display::date($bill->from_on), 'to' => Display::date($bill->to_on)], 'bn'), meta: array_filter(['litres' => $bill->litres, 'total_paisa' => $bill->total_paisa, 'less_paisa' => $less, 'less_note' => $bill->less_note, 'voucher' => $trade->voucher?->number]), business: $b);

            return $bill;
        });
    }

    /** The bill was wrong: the sale goes back and the milk is on no bill again. @throws LivestockBooksException undone, and those of Vouchers */
    public static function undo(MilkBill $bill, string $reason, ?string $userId): void
    {
        Trades::undo($bill->trade, $reason, $userId);
        $bill->unsetRelation('trade');
    }

    /** For BillFollower, inside the transaction of Trades::release(). */
    public static function free(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        $bill = MilkBill::query()->withoutGlobalScope('business')->where('livestock_trade_id', $trade->getKey())->with('customer.party')->first();

        if ($bill === null) {
            return;
        }

        DB::table('milk_deliveries')->where('milk_bill_id', $bill->getKey())->update(['milk_bill_id' => null, 'billed_price_paisa' => null, 'updated_at' => now()]);
        Audit::record('agri.livestock.milk.bill.undone', $bill, summary: (string) __('milk_bills.audit.undone', ['name' => $bill->customer->party->name, 'from' => Display::date($bill->from_on), 'to' => Display::date($bill->to_on)], 'bn'), meta: ['total_paisa' => $bill->total_paisa, 'reason' => mb_substr($reason, 0, 200)], business: (string) $bill->business_id);
    }

    /**
     * Rounds of these days with milk on no bill where a cow was in her days
     * after a medicine, but nobody was asked whether her milk was kept apart:
     * the medicine was written after the round.
     *
     * @return list<array{day: string, time: string}>
     */
    public static function unasked(Business $b, string $from, string $to): array
    {
        return DB::table('milk_deliveries as d')->where('d.business_id', $b->getKey())->whereNull('d.milk_bill_id')->where('d.qty', '>', 0)->whereBetween('d.day', [$from, $to])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('milk_round_days as w')->whereColumn('w.business_id', 'd.business_id')->whereColumn('w.day', 'd.day')->whereColumn('w.time', 'd.time')->whereNotNull('w.wait'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('livestock_records as r')->whereColumn('r.business_id', 'd.business_id')->whereNull('r.cancelled_at')->whereColumn('r.done_on', '<=', 'd.day')->whereRaw("(r.details->'wait'->>'milk')::date >= d.day")
                ->whereExists(fn ($m) => $m->selectRaw('1')->from('livestock_records as m')->whereColumn('m.livestock_unit_id', 'r.livestock_unit_id')->where('m.kind', 'milk')->whereNull('m.cancelled_at')->whereColumn('m.done_on', 'd.day')->where('m.qty', '>', 0)->whereRaw("(m.details->>'at' = d.time or m.details->>'at' is null)")))
            ->distinct()->orderBy('d.day')->orderByDesc('d.time')->limit(20)->get(['d.day', 'd.time'])->map(fn (object $r) => ['day' => substr((string) $r->day, 0, 10), 'time' => $r->time])->all();
    }

    /** @throws MilkException bill_days */
    public static function checkDays(string $from, string $to): void
    {
        if ($from > $to || $to > MilkSettings::today() || CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= MilkSettings::get('bill_days')) {
            throw new MilkException('bill_days', ['n' => Display::number(MilkSettings::get('bill_days'))], 'from');
        }
    }
}
