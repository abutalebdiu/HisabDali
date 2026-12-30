<?php

namespace App\Modules\FatSales\Support;

use App\Models\Business;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatSales\Models\FatSale;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * M59.04 Selling fattened animals: one form, one buyer, one or several
 * animals. Every animal gets a sale of its own (Trades, voucher
 * livestock_sale) with its price and its part of toll, broker and carriage,
 * so an animal can never be sold twice and its books hold what it brought.
 * The only writer of fat_sales.
 *
 *  - Booking money of this buyer is taken off by itself: that part of the
 *    price is written on credit, and the advance on the buyer's account
 *    closes it. No money moves for it a second time.
 *  - What is paid now goes to the animals in the order of the form.
 *  - An animal somebody else booked needs a tick (booked_ok); that booking
 *    stays and asks to be settled.
 *  - Lock order: the business, then the animals, then the bookings.
 *
 * Added by hand (batch 36).
 */
final class FatSales
{
    /** Costs of selling that he paid himself. */
    public const COSTS = ['toll', 'broker', 'transport'];

    /**
     * $data: form_key, done_on, rows (list of unit_id, price_paisa, kg), place, place_words, party_id or party_name, pay
     * (now|part|due: of what is left after the booking money), paid_paisa, payment_account_id, toll_paisa, broker_paisa,
     * transport_paisa, keep_until, keep_words, booked_ok, wait_ok, wait_reason, note.
     *
     * @param  array<string, mixed>  $data
     * @return string the sale_key of the page
     *
     * @throws FatSaleException rows, price, twice, too_many, paid, party, booked; and those of Livestock, LivestockBooks and Vouchers
     */
    public static function write(Business $b, array $data, ?string $userId): string
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $key = strtolower((string) $data['form_key']);

            if (FatSale::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('sale_key', $key)->exists()) {
                return $key;
            }

            $rows = self::rows($data);
            $units = array_map(fn (array $r) => FatCattle::find($b, (string) $r['unit_id']), $rows);
            $prices = array_column($rows, 'price_paisa');
            $party = self::buyer($b, $data);
            self::booked($b, $units, $party, $data);

            // What of the booking money each animal uses, by booking; one for no animal may serve several.
            $uses = [];
            $left = [];

            foreach ($units as $i => $unit) {
                $uses[$i] = [];
                $need = $prices[$i];

                foreach ($party === null ? [] : Advances::usable($b, $party, (string) $unit->getKey()) as $a) {
                    $id = (string) $a->getKey();
                    $left[$id] ??= max(0, Advances::left($a));
                    $take = min($need, $left[$id]);

                    // The booking of this very animal is done with the sale, even when no money is left on it.
                    if ($take > 0 || $a->livestock_unit_id !== null) {
                        $uses[$i][] = ['advance' => $a, 'paisa' => $take];
                        $left[$id] -= $take;
                        $need -= $take;
                    }
                }
            }

            $used = array_map(fn (array $of) => array_sum(array_column($of, 'paisa')), $uses);
            $rest = array_sum($prices) - array_sum($used);
            $paid = match ($data['pay'] ?? 'now') {
                'due' => 0, 'part' => (int) ($data['paid_paisa'] ?? 0), default => $rest,
            };

            if ($paid > $rest) {
                throw new FatSaleException('paid', ['total' => Money::show($rest)], 'paid');
            }
            if ($paid < $rest && $party === null && blank($data['party_name'] ?? null)) {
                throw new FatSaleException('party', [], 'party_id');
            }

            $costs = array_map(fn (string $c) => Records::split((int) ($data[$c.'_paisa'] ?? 0), $prices), array_combine(self::COSTS, self::COSTS));
            $who = ['party_id' => $party, 'party_name' => $party === null ? ($data['party_name'] ?? null) : null];

            foreach ($units as $i => $unit) {
                $now = min($paid, $prices[$i] - $used[$i]);
                $paid -= $now;
                $trade = Trades::write($b, $unit, $who + [
                    'form_key' => Uuid::uuid5($key, 'sale-'.$i)->toString(), 'kind' => LivestockTrade::SALE, 'what' => 'heads', 'done_on' => $data['done_on'], 'lines' => [['amount_paisa' => $prices[$i], 'qty' => $rows[$i]['kg'] ?? null]],
                    'pay' => $now === $prices[$i] ? 'now' : ($now === 0 ? 'due' : 'part'), 'paid_paisa' => $now, 'payment_account_id' => $data['payment_account_id'] ?? null,
                    'toll_paisa' => $costs['toll'][$i], 'broker_paisa' => $costs['broker'][$i], 'transport_paisa' => $costs['transport'][$i], 'booked_ok' => true,
                    'wait_ok' => $data['wait_ok'] ?? false, 'wait_reason' => $data['wait_reason'] ?? null, 'note' => ($data['note'] ?? null) ?: null,
                ], $userId);

                foreach ($uses[$i] as $use) {
                    Advances::used($use['advance'], $trade, $use['paisa'], $userId);
                }

                $stays = filled($data['keep_until'] ?? null);
                (new FatSale)->forceFill([
                    'business_id' => $b->getKey(), 'livestock_trade_id' => $trade->getKey(), 'sale_key' => $key, 'line_no' => $i + 1, 'place' => $data['place'], 'place_words' => ($data['place_words'] ?? null) ?: null,
                    'keep_until' => $stays ? $data['keep_until'] : null, 'keep_words' => $stays ? (($data['keep_words'] ?? null) ?: null) : null, 'handed_on' => $stays ? null : $data['done_on'], 'created_by' => $userId,
                ])->save();
                // A new buyer is made once.
                $who = ['party_id' => $trade->party_id, 'party_name' => null];
            }

            return $key;
        });
    }

    /** The sales of one form, or 404. @return Collection<int, FatSale> in the order of the form */
    public static function of(Business $b, string $key): Collection
    {
        abort_unless(Str::isUuid($key), 404);
        $rows = FatSale::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('sale_key', strtolower($key))->with(['trade.lines', 'trade.party', 'trade.voucher', 'trade.unitRow.asset', 'trade.creator:id,name', 'trade.undoer:id,name'])->orderBy('line_no')->get();

        return $rows->isEmpty() ? abort(404) : $rows;
    }

    /** Booking money used by these sales. @param Collection<int, FatSale> $sales @return array<string, int> trade id => paisa */
    public static function used(Collection $sales): array
    {
        return DB::table('buyer_advance_moves')->whereIn('livestock_trade_id', $sales->pluck('livestock_trade_id'))->groupBy('livestock_trade_id')->selectRaw('livestock_trade_id, sum(used_paisa)::bigint as paisa')->pluck('paisa', 'livestock_trade_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Written wrongly: money, animals and booking money go back together, all animals of the form at once. @throws FatSaleException undone; and those of Livestock and Vouchers */
    public static function undo(Business $b, string $key, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($b, $key, $reason, $userId) {
            DB::table('businesses')->where('id', $b->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $standing = self::of($b, $key)->reject(fn (FatSale $s) => $s->trade->isUndone());
            $standing->isEmpty() && throw new FatSaleException('undone', [], 'reason');
            // AdvanceKeeper lets the bookings stand again.
            $standing->each(fn (FatSale $s) => Trades::undo($s->trade, $reason, $userId));
        });
    }

    /** The buyer took an animal that had stayed. @throws FatSaleException handed */
    public static function hand(FatSale $sale, string $day): void
    {
        DB::transaction(function () use ($sale, $day) {
            $row = FatSale::query()->withoutGlobalScope('business')->whereKey($sale->getKey())->with('trade.unitRow.asset')->lockForUpdate()->firstOrFail();
            $row->stays() || throw new FatSaleException('handed', [], 'handed_on');
            $day < $row->trade->done_on->toDateString() && throw new FatSaleException('hand_day', [], 'handed_on');
            $row->forceFill(['handed_on' => $day])->save();
            Audit::record('agri.livestock.fat_sale.handed', $row, summary: (string) __('fat_sales.audit.handed', ['name' => $row->auditLabel()], 'bn'), meta: ['day' => $day], business: (string) $row->business_id);
        });
    }

    /** The sale of an animal that is gone, or null. */
    public static function ofUnit(LivestockUnit $unit): ?FatSale
    {
        return FatSale::query()->withoutGlobalScope('business')->where('business_id', $unit->business_id)->whereHas('trade', fn ($q) => $q->withoutGlobalScope('business')->standing()->where('livestock_unit_id', $unit->getKey()))->with(['trade.party', 'trade.voucher'])->first();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return list<array<string, mixed>> @throws FatSaleException rows, price, twice, too_many */
    private static function rows(array $data): array
    {
        $rows = array_values((array) ($data['rows'] ?? []));
        $most = (int) FatSaleSettings::get('animals_max');
        $rows === [] && throw new FatSaleException('rows', [], 'rows');
        count($rows) > $most && throw new FatSaleException('too_many', ['n' => Display::number($most)], 'rows');
        count(array_unique(array_column($rows, 'unit_id'))) < count($rows) && throw new FatSaleException('twice', [], 'rows');

        foreach ($rows as $r) {
            (int) ($r['price_paisa'] ?? 0) > 0 || throw new FatSaleException('price', [], 'rows.'.$r['unit_id'].'.price');
        }

        return $rows;
    }

    /** The buyer when he is known already; a name that is new is made by the first sale. @param array<string, mixed> $data */
    private static function buyer(Business $b, array $data): ?string
    {
        if (filled($data['party_id'] ?? null)) {
            return (string) $data['party_id'];
        }

        $name = trim((string) ($data['party_name'] ?? ''));

        return $name === '' ? null : (Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id'));
    }

    /** @param list<LivestockUnit> $units @param array<string, mixed> $data @throws FatSaleException booked */
    private static function booked(Business $b, array $units, ?string $party, array $data): void
    {
        $others = [];

        foreach ($units as $unit) {
            $a = Advances::standing($b, (string) $unit->getKey());

            if ($a !== null && (string) $a->party_id !== $party) {
                $others[] = $unit->asset->name.' ('.$a->party->name.')';
            }
        }

        if ($others !== [] && empty($data['booked_ok'])) {
            throw new FatSaleException('booked', ['names' => implode(', ', $others)], 'booked_ok');
        }
    }
}
