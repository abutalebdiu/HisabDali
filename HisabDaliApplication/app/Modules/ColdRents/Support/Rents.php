<?php

namespace App\Modules\ColdRents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdRents\Models\ColdBill;
use App\Modules\ColdRents\Models\ColdRentLine;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\ColdException;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M61.03 The rent of sacks, and the only writer of cold_bills and
 * cold_rent_lines.
 *
 *  - Rent becomes income once, with the bill: an ordinary sale of the service
 *    "rent of the cold storage", a line for each lot, quantity = sacks. It is
 *    made when sacks go out (for these sacks) or with the bill of the season
 *    (for all that has no bill yet).
 *  - A sack pays once: what stands in bills of a lot plus the new part is
 *    never more than its sacks less those written off. The lot is locked, and
 *    a unique index on lot and part stands behind it.
 *  - Money before the bill is an ordinary collection with cold_rent in its
 *    meta, set against nothing: 1100 of the farmer stands below zero, no
 *    income. The next bill takes it (meta.allocations). What is left can be
 *    given back (voucher advance_back).
 *  - A bill stands or falls with its sale, from whatever page that is
 *    reversed (RentKeeper): its sacks wait for a bill again and money that
 *    was set against it is free for the next one.
 *
 * Lock order: the farmer (advisory), the season, the lots by id, then the
 * vouchers. Added by hand (batch 37).
 */
final class Rents
{
    /** Two people at the counter with the same farmer wait for each other. Inside a transaction, before anything else is locked. */
    public static function farmer(Business $b, string $partyId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['cold.rent:'.$b->getKey().':'.$partyId]);
    }

    /**
     * What a bill for these sacks holds: sacks that are in no bill yet, at the rent of their lot. The lots are locked by the caller when it writes.
     *
     * @param  iterable<ColdLot>  $lots
     * @param  array<string, int>|null  $want  sacks by lot id; null = all that is in no bill
     * @return list<array{lot: ColdLot, sacks: int, rent_paisa: ?int, sum: int}> rent null: nobody set one
     */
    public static function lines(iterable $lots, ?array $want = null): array
    {
        $lots = collect($lots);
        $open = RentBook::unbilled($lots);
        $rates = RentBook::rents($lots);
        $out = [];

        foreach ($lots as $lot) {
            $id = (string) $lot->getKey();
            $n = $want === null ? $open[$id] : min($want[$id] ?? 0, $open[$id]);
            $n > 0 && $out[] = ['lot' => $lot, 'sacks' => $n, 'rent_paisa' => $rates[$id], 'sum' => $n * (int) $rates[$id]];
        }

        return $out;
    }

    /**
     * The bill of these lines (of lines(), rents above zero). The farmer and the lots are locked.
     *
     * $data: form_key, day, kind (out|season), out_id, discount_paisa, pay_all or paid_paisa (of which the bill takes what it needs), payment_account_id, override_reason,
     * system (true: a debt over the credit limit is only marked).
     *
     * @param  list<array{lot: ColdLot, sacks: int, rent_paisa: ?int, sum: int}>  $lines
     * @param  array<string, mixed>  $data
     *
     * @throws ColdException nothing_to_bill, account|\Throwable
     */
    public static function bill(Business $b, ColdSeason $season, string $partyId, array $lines, array $data, ?string $userId): ColdBill
    {
        return DB::transaction(function () use ($b, $season, $partyId, $lines, $data, $userId) {
            $lines === [] && throw new ColdException('nothing_to_bill');
            $item = RentItem::of($b);
            $less = (int) ($data['discount_paisa'] ?? 0);
            $input = [
                'voucher_date' => $data['day'], 'party_id' => $partyId, 'notes' => (string) __('cold_rents.papers.bill', ['season' => $season->name], 'bn'), 'override_reason' => ($data['override_reason'] ?? null) ?: null,
                'bill_discount_type' => 'amount', 'bill_discount_value' => $less > 0 ? Money::toTaka($less) : null, 'extra_meta' => ['cold_rent' => true],
                'items' => array_map(fn (array $l) => ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $l['sacks'], 'rate' => Money::toTaka((int) $l['rent_paisa']), 'line_name' => (string) __('cold_rents.papers.line', ['no' => $l['lot']->slip_no, 'goods' => $l['lot']->goodsLabel()], 'bn')], $lines),
            ];
            // What the bill can take: its total (VAT with it) less the money paid ahead. Never more than was given.
            $fits = empty($data['pay_all']) && (int) ($data['paid_paisa'] ?? 0) <= 0 ? 0 : max(0, SaleBuilder::build($b, $input)['totals']['total'] - self::free($b, $partyId));
            $paid = empty($data['pay_all']) ? min($fits, (int) ($data['paid_paisa'] ?? 0)) : $fits;

            if ($paid > 0) {
                filled($data['payment_account_id'] ?? null) || throw new ColdException('account', [], 'payment_account_id');
                $input['payments'] = [['account_id' => $data['payment_account_id'], 'amount' => Money::toTaka($paid)]];
            }

            [$sale] = SalesService::createSale($b, $input, $userId, empty($data['system']) ? 'web' : 'system', Posting::ONLINE); // a day in a closed month is refused, also for the bill of the season
            $bill = new ColdBill;
            $bill->forceFill(['business_id' => $b->getKey(), 'season_id' => $season->getKey(), 'party_id' => $partyId, 'out_id' => $data['out_id'] ?? null, 'voucher_id' => $sale->getKey(), 'kind' => $data['kind'], 'day' => $data['day'], 'sacks' => array_sum(array_column($lines, 'sacks')), 'form_key' => $data['form_key'], 'created_by' => $userId])->save();
            $of = SalesBook::lines($sale, 'item')->values();

            foreach ($lines as $i => $l) {
                $part = 1 + (int) ColdRentLine::query()->withoutGlobalScope('business')->where('lot_id', $l['lot']->getKey())->where('stands', true)->max('part');
                (new ColdRentLine)->forceFill(['business_id' => $b->getKey(), 'bill_id' => $bill->getKey(), 'lot_id' => $l['lot']->getKey(), 'voucher_line_id' => $of[$i]->getKey(), 'part' => $part, 'sacks' => $l['sacks'], 'rent_paisa' => (int) $l['rent_paisa']])->save();
            }

            self::useAdvances($b, $partyId, $sale);
            Audit::record('agri.rice_mill.rent.billed', $bill, summary: (string) __('cold_rents.audit.billed', ['no' => $sale->number, 'n' => $bill->sacks], 'bn'), meta: ['kind' => $bill->kind, 'sacks' => $bill->sacks, 'less' => $less > 0], business: $b);

            return $bill->setRelation('voucher', $sale->refresh());
        });
    }

    /**
     * "Bill of the season": everything of a season that is in no bill yet, one sale for each farmer. A farmer whose bill is refused does not stop the others.
     *
     * @return array{bills: int, more: bool, refused: list<string>} refused: name and why
     *
     * @throws \Throwable
     */
    public static function season(Business $b, ColdSeason $season, string $formKey, string $day, ?string $userId, ?string $partyId = null): array
    {
        $waits = collect(RentBook::farmers($b, $season))->filter(fn (array $r) => $r['open_paisa'] > 0 && ($partyId === null || $r['party_id'] === $partyId));
        $most = (int) ColdSettings::get('bills_at_once');
        $out = ['bills' => 0, 'more' => $waits->count() > $most, 'refused' => []];

        foreach ($waits->take($most) as $row) {
            try {
                $out['bills'] += (int) DB::transaction(function () use ($b, $season, $row, $formKey, $day, $userId) {
                    self::farmer($b, $row['party_id']);
                    $lots = ColdLot::query()->withoutGlobalScope('business')->where('season_id', $season->getKey())->where('party_id', $row['party_id'])->whereNull('undone_at')->orderBy('id')->lockForUpdate()->get()->toBase();
                    // As many lines as one sale holds; the rest at the next press.
                    $lines = array_slice(array_values(array_filter(self::lines($lots), fn (array $l) => (int) $l['rent_paisa'] > 0)), 0, (int) SalesSettings::get('max_item_lines'));

                    if ($lines === [] || ColdBill::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $formKey)->where('party_id', $row['party_id'])->exists()) {
                        return 0;
                    }

                    self::bill($b, $season, $row['party_id'], $lines, ['form_key' => $formKey, 'day' => $day, 'kind' => 'season', 'system' => true], $userId);

                    return 1;
                });
            } catch (\Throwable $e) {
                $out['refused'][] = $row['name'].': '.((method_exists($e, 'userMessage') ? $e->userMessage() : Vouchers::message($e)) ?? throw $e);
            }
        }

        return $out;
    }

    /** Money of a farmer before the bill. @param array<string, mixed> $data form_key, day, amount_paisa, payment_account_id, note @throws ColdException amount, account|\Throwable */
    public static function advance(Business $b, string $partyId, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $partyId, $data, $userId) {
            self::farmer($b, $partyId);
            $again = self::money($b, $partyId)->whereRaw("meta->>'cold_form_key' = ?", [$data['form_key']])->first();

            if ($again !== null) {
                return $again;
            }

            (int) $data['amount_paisa'] > 0 || throw new ColdException('amount', [], 'amount');
            filled($data['payment_account_id'] ?? null) || throw new ColdException('account', [], 'payment_account_id');

            return SalesService::createCollection($b, [
                'party_id' => $partyId, 'voucher_date' => $data['day'], 'payments' => [['account_id' => $data['payment_account_id'], 'amount' => Money::toTaka((int) $data['amount_paisa'])]], 'allocate' => false,
                'meta' => ['advance' => true, 'cold_rent' => true, 'cold_form_key' => $data['form_key']], 'notes' => (string) __('cold_rents.papers.advance', [], 'bn').(filled($data['note'] ?? null) ? ': '.$data['note'] : ''),
            ], $userId);
        });
    }

    /** What no bill needed of the money paid ahead, handed back. Returns the paisa. @param array<string, mixed> $data day, payment_account_id, reason @throws ColdException no_advance, account|\Throwable */
    public static function giveBack(Business $b, string $partyId, array $data, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $partyId, $data, $userId) {
            self::farmer($b, $partyId);
            $rows = self::money($b, $partyId)->lockForUpdate()->get()->filter(fn (Voucher $v) => self::rest($v) > 0);
            $sum = (int) $rows->sum(self::rest(...));
            $sum > 0 || throw new ColdException('no_advance');
            filled($data['payment_account_id'] ?? null) || throw new ColdException('account', [], 'payment_account_id');
            $back = Vouchers::create($b, 'advance_back', ['voucher_date' => $data['day'], 'party_id' => $partyId, 'notes' => (string) __('cold_rents.papers.back', [], 'bn').(filled($data['reason'] ?? null) ? ': '.$data['reason'] : ''), 'meta' => ['cold_rent' => true]], [
                ['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $b->getKey(), '1100'), 'amount_paisa' => $sum],
                ['line_kind' => 'payment', 'account_id' => $data['payment_account_id'], 'amount_paisa' => $sum],
            ], $userId);

            foreach ($rows as $v) {
                self::allocate($v, $back, self::rest($v), ['given_back' => true]);
            }

            return $sum;
        });
    }

    /** Money that pays older rent, oldest bill first: an ordinary collection set against these sales. @param list<array{sale: Voucher, open: int}> $open */
    public static function older(Business $b, string $partyId, array $open, int $paisa, array $data, ?string $userId): Voucher
    {
        $typed = [];
        $left = $paisa;

        foreach ($open as $row) {
            $take = min($left, $row['open']);
            $take > 0 && $typed[(string) $row['sale']->getKey()] = Money::toTaka($take);
            $left -= $take;
        }

        return SalesService::createCollection($b, ['party_id' => $partyId, 'voucher_date' => $data['day'], 'payments' => [['account_id' => $data['payment_account_id'], 'amount' => Money::toTaka($paisa)]], 'allocations' => $typed, 'notes' => (string) __('cold_rents.papers.older', [], 'bn')], $userId);
    }

    /** The sale is reversed (RentKeeper, inside its transaction): the sacks wait for a bill again. */
    public static function undone(ColdBill $bill): void
    {
        $bill->forceFill(['undone_at' => now()])->save();
        ColdRentLine::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey())->update(['stands' => false]);
        self::setFree((string) $bill->business_id, (string) $bill->party_id, (string) $bill->voucher_id);
    }

    /** Money that was set against a voucher which no longer stands is free for the next bill of the farmer. */
    public static function setFree(string $businessId, string $partyId, string $voucherId): void
    {
        $rows = Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => $voucherId]])])->orderBy('id')->lockForUpdate()->get();

        foreach ($rows as $paid) {
            $meta = (array) $paid->meta;
            $meta['allocations'] = array_values(array_filter((array) $meta['allocations'], fn ($a) => (string) ($a['voucher_id'] ?? '') !== $voucherId));
            $paid->forceFill(['meta' => ['cold_rent' => true] + $meta])->save();
        }
    }

    /** Money paid ahead that no bill has used, in paisa. */
    public static function free(Business $b, string $partyId): int
    {
        return (int) self::money($b, $partyId)->get(['id', 'meta', 'total_paisa'])->sum(self::rest(...));
    }

    /** What of a collection is set against nothing yet. */
    public static function rest(Voucher $v): int
    {
        return max(0, (int) $v->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $v->metaValue('allocations', []))));
    }

    /** Collections of rent before the bill that stand. */
    public static function money(Business $b, ?string $partyId = null): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'collection')->where('status', Voucher::POSTED)->when($partyId !== null, fn ($q) => $q->where('party_id', $partyId))
            ->whereRaw("meta->>'cold_rent' = 'true'")->orderBy('created_at')->orderBy('id');
    }

    // ------------------------------------------------------------------ inside

    private static function useAdvances(Business $b, string $partyId, Voucher $sale): void
    {
        $open = (int) $sale->due_paisa;

        foreach ($open > 0 ? self::money($b, $partyId)->lockForUpdate()->get() : [] as $paid) {
            $take = min($open, self::rest($paid));
            $take > 0 && self::allocate($paid, $sale, $take, ['from_advance' => true]);
            $open -= $take;
        }
    }

    /** @param array<string, bool> $as */
    private static function allocate(Voucher $paid, Voucher $to, int $paisa, array $as): void
    {
        $meta = (array) $paid->meta;
        $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $to->getKey(), 'number' => (string) $to->number, 'amount_paisa' => $paisa] + $as];
        $paid->forceFill(['meta' => $meta])->save();
    }
}
