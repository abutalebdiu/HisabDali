<?php

namespace App\Modules\FatCattle\Support;

use App\Models\Business;
use App\Modules\FatCattle\Models\FatBuy;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\LivestockBooks\Support\Trades;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * M59.01 Animals bought together: one going to the haat. Every animal gets a
 * purchase of its own (Trades, voucher livestock_purchase) with its price and
 * its part of the toll, the broker and the carriage, so that the books of
 * each animal hold what it really cost.
 *
 *  - Costs of the day are shared by price or alike, in whole paisa; what is
 *    left over goes to the first (Records::split).
 *  - Paid in part: the first animals of the form are paid first.
 *  - undo() takes back the money and the animals together, while nothing else
 *    was written for them. The money of one animal alone goes back on its own
 *    purchase page; the sums here are read from the purchases that stand.
 *  - Lock order: the business, then the animals.
 *
 * The only writer of fat_buys. Added by hand (batch 36).
 */
final class FatBuys
{
    public const SHARED = ['price', 'alike'];

    public const COSTS = ['toll', 'broker', 'transport'];

    /**
     * $data: form_key, done_on, place, place_name, lot_id or lot_name (a new
     * lot), party_id or party_name, pay (now|part|due), paid_paisa,
     * payment_account_id, toll_paisa, broker_paisa, transport_paisa, shared,
     * note, rows: list of name, tag, kind, sort, breed, colour, teeth,
     * born_on, price_paisa, kg, how, girth, length (inches).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FatException rows, price, paid, party, lot; and those of Livestock, LivestockBooks and Vouchers
     */
    public static function write(Business $b, array $data, ?string $userId): FatBuy
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $again = FatBuy::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $keys = array_keys((array) $data['rows']);
            $rows = array_values((array) $data['rows']);
            $prices = array_map(fn (array $r) => (int) ($r['price_paisa'] ?? 0), $rows);

            if ($rows === []) {
                throw new FatException('rows', [], 'rows');
            }
            foreach ($prices as $i => $p) {
                $p > 0 || throw new FatException('price', [], 'rows.'.$keys[$i].'.price');
            }

            $total = array_sum($prices);
            $paid = match ($data['pay'] ?? 'now') {
                'due' => 0, 'part' => (int) ($data['paid_paisa'] ?? 0), default => $total,
            };

            if ($paid > $total) {
                throw new FatException('paid', ['total' => Money::show($total)], 'paid');
            }
            if ($paid < $total && blank($data['party_id'] ?? null) && blank($data['party_name'] ?? null)) {
                throw new FatException('party', [], 'party_id');
            }

            $costs = self::share($prices, array_map(fn (string $c) => (int) ($data[$c.'_paisa'] ?? 0), array_combine(self::COSTS, self::COSTS)), (string) ($data['shared'] ?? 'price'));
            $buy = new FatBuy;
            $buy->forceFill(['business_id' => $b->getKey(), 'form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'place' => $data['place'], 'place_name' => ($data['place_name'] ?? null) ?: null, 'shared' => $data['shared'] ?? 'price', 'note' => ($data['note'] ?? null) ?: null, 'created_by' => $userId])->save();
            $lot = self::lot($b, $data);
            $party = ['party_id' => ($data['party_id'] ?? null) ?: null, 'party_name' => $data['party_name'] ?? null];

            foreach ($rows as $i => $row) {
                $key = Uuid::uuid5((string) $data['form_key'], 'animal-'.$i)->toString();
                $now = min($paid, $prices[$i]);
                $paid -= $now;

                try {
                    $unit = FatCattle::add($b, ['form_key' => $key, 'got' => 'bought', 'got_on' => $data['done_on'], 'lot_id' => $lot, 'buy_id' => (string) $buy->getKey(), 'place' => $data['place'], 'place_name' => $data['place_name'] ?? null] + array_diff_key($row, ['price_paisa' => 1]), $userId);
                    $trade = Trades::write($b, $unit, $party + [
                        'form_key' => $key, 'kind' => LivestockTrade::BUY, 'what' => 'heads', 'done_on' => $data['done_on'], 'lines' => [['amount_paisa' => $prices[$i]]], 'pay' => $now === $prices[$i] ? 'now' : ($now === 0 ? 'due' : 'part'), 'paid_paisa' => $now,
                        'payment_account_id' => $data['payment_account_id'] ?? null, 'toll_paisa' => $costs['toll'][$i], 'broker_paisa' => $costs['broker'][$i], 'transport_paisa' => $costs['transport'][$i], 'note' => ($data['place_name'] ?? null) ?: null,
                    ], $userId);
                } catch (LivestockException|LivestockBooksException $e) {
                    // A name that is on the farm already belongs to its own row.
                    throw in_array($e->field, ['name', 'kind', 'tag'], true) ? new FatException('row', ['n' => Display::number($i + 1), 'why' => $e->userMessage()], 'rows.'.$keys[$i].'.'.$e->field) : $e;
                }

                // A new seller is made once.
                $party = ['party_id' => $trade->party_id, 'party_name' => null];
            }

            $buy->forceFill(['party_id' => $party['party_id']])->save();
            Audit::record('agri.livestock.fat_buy.created', $buy, summary: (string) __('fat_buys.audit.created', ['n' => count($rows), 'total' => Money::show($total)], 'bn'), meta: ['animals' => count($rows), 'total_paisa' => $total] + array_map(array_sum(...), $costs), business: $b);

            return $buy;
        });
    }

    /**
     * What each animal bears of the costs of the day.
     *
     * @param  list<int>  $prices
     * @param  array<string, int>  $costs
     * @return array<string, list<int>>
     */
    public static function share(array $prices, array $costs, string $by): array
    {
        $weights = $by === 'alike' ? array_fill(0, count($prices), 1) : $prices;

        return array_map(fn (int $paisa) => Records::split($paisa, $weights), $costs);
    }

    /** Animals with something else written: a record, dung sold, a wage or bill shared over them. @return Collection<int, LivestockUnit> */
    public static function busy(FatBuy $buy): Collection
    {
        $ids = $buy->animals()->pluck('livestock_unit_id');
        $trades = LivestockTrade::query()->withoutGlobalScope('business')->standing()->where('kind', '!=', LivestockTrade::BUY)->whereIn('livestock_unit_id', $ids)->pluck('livestock_unit_id');
        // Money of other papers in its name; what was taken back is even again.
        $money = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('livestock_units as u', 'u.asset_id', '=', 'l.asset_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $buy->business_id)->whereIn('u.id', $ids)->whereIn('a.account_type', ['income', 'expense'])->where('l.is_closing', false)->whereRaw("coalesce(v.voucher_type, '') <> 'livestock_purchase'")
            ->groupBy('u.id', 'l.account_id')->havingRaw('sum(l.debit) <> sum(l.credit)')->pluck('u.id');

        return LivestockUnit::query()->withoutGlobalScope('business')->whereIn('id', $ids)
            ->where(fn ($w) => $w->whereIn('id', $trades->concat($money)->unique())->orWhereHas('records', fn ($q) => $q->withoutGlobalScope('business')->standing()->where('kind', '!=', LivestockRecord::IN)))->with('asset')->get();
    }

    /** Written wrongly: the money and the animals go back together. @throws FatException undone, busy; and those of Livestock and Vouchers */
    public static function undo(FatBuy $buy, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($buy, $reason, $userId) {
            DB::table('businesses')->where('id', $buy->business_id)->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $row = FatBuy::query()->withoutGlobalScope('business')->whereKey($buy->getKey())->lockForUpdate()->firstOrFail();

            if ($row->undone_at !== null) {
                throw new FatException('undone', [], 'reason');
            }

            $busy = self::busy($row);

            if ($busy->isNotEmpty()) {
                throw new FatException('busy', ['names' => $busy->map(fn (LivestockUnit $u) => $u->asset->name)->implode(', ')], 'reason');
            }

            $units = LivestockUnit::query()->withoutGlobalScope('business')->whereIn('id', $row->animals()->select('livestock_unit_id'))->with('asset')->orderBy('id')->get();
            $trades = LivestockTrade::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_unit_id', $units->modelKeys())->orderBy('livestock_unit_id')->get();
            $trades->each(fn (LivestockTrade $t) => Trades::undo($t, $reason, $userId));
            // One that was taken out by itself is gone already.
            $units->filter(fn (LivestockUnit $u) => $u->asset->isActive())->each(fn (LivestockUnit $u) => Units::remove($u, $reason, $userId));
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();
            Audit::record('agri.livestock.fat_buy.undone', $row, summary: (string) __('fat_buys.audit.undone', ['n' => $units->count()], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
            $buy->setRawAttributes($row->getAttributes(), true);
        });
    }

    /**
     * Sums of purchases from the trades that stand.
     *
     * @param  list<string>  $ids
     * @return array<string, array{n: int, price: int, toll: int, broker: int, transport: int, total: int, due: int}> by purchase
     */
    public static function sums(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $none = ['n' => 0, 'price' => 0, 'toll' => 0, 'broker' => 0, 'transport' => 0, 'total' => 0, 'due' => 0];
        $out = array_fill_keys($ids, $none);

        foreach (DB::table('fat_animals as f')->whereIn('f.fat_buy_id', $ids)->join('livestock_trades as t', fn ($j) => $j->on('t.livestock_unit_id', '=', 'f.livestock_unit_id')->where('t.kind', LivestockTrade::BUY)->whereNull('t.undone_at'))->leftJoin('vouchers as v', 'v.id', '=', 't.voucher_id')
            ->groupBy('f.fat_buy_id')->selectRaw('f.fat_buy_id as id, count(*) as n, sum(t.total_paisa) as price, sum(t.toll_paisa) as toll, sum(t.broker_paisa) as broker, sum(t.transport_paisa) as transport, sum(coalesce(v.total_paisa, 0) - coalesce(v.paid_paisa, 0)) as due')->get() as $r) {
            $row = array_map(intval(...), array_intersect_key((array) $r, $none)) + $none;
            $out[$r->id] = ['total' => $row['price'] + $row['toll'] + $row['broker'] + $row['transport']] + $row;
        }

        return $out;
    }

    /** What each animal was bought for. @param list<string> $unitIds @return array<string, LivestockTrade> by unit id */
    public static function trades(array $unitIds): array
    {
        return $unitIds === [] ? [] : LivestockTrade::query()->withoutGlobalScope('business')->standing()->where('kind', LivestockTrade::BUY)->whereIn('livestock_unit_id', $unitIds)->with('voucher')->get()->keyBy('livestock_unit_id')->all();
    }

    /** @param array<string, mixed> $data @throws FatException lot */
    private static function lot(Business $b, array $data): ?string
    {
        $name = trim((string) ($data['lot_name'] ?? ''));

        // A new name typed beside the chosen lot is what he means.
        if ($name === '') {
            return ($data['lot_id'] ?? null) ?: null;
        }

        $lot = FatLot::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($lot === null) {
            $lot = new FatLot(['name' => $name, 'starts_on' => $data['done_on']]);
            $lot->forceFill(['business_id' => $b->getKey()])->save();
        }

        return (string) $lot->getKey();
    }

    /** One of this farm, or 404. */
    public static function find(Business $b, string $id): FatBuy
    {
        abort_unless(Str::isUuid($id), 404);

        return FatBuy::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->findOrFail($id);
    }
}
