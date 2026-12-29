<?php

namespace App\Modules\VetVisits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Lots\Models\Lot;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetFees\Support\VetFees;
use App\Modules\VetVaccines\Support\Sells;
use App\Modules\VetVisits\Models\VetBill;
use App\Modules\VetVisits\Models\VetBillLine;
use App\Modules\VetVisits\Models\VetVisit as V;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M78.02, M78.04 The bill of a visit, and the only writer of vet_bills and
 * vet_bill_lines (the way of Repairs\Support\RepairMoney and ColdRents\Support\Rents).
 *
 *  - One ordinary sale (M12) to the owner of the animals: fees, the charge
 *    for the farm and the way, other work as services (income 4990), and
 *    medicine out of the stock as goods, with the rules of lots and expiry
 *    every sale has. Dues, collections, receipts and returns are the common ones.
 *  - What each line was for stands in vet_bill_lines; sums stand in the sale.
 *  - A bill stands or falls with its sale, from whatever page that is taken
 *    back (VisitKeeper): the visit is not billed again then.
 *
 * Added by hand (batch 45).
 */
final class VisitBills
{
    /** The bill that stands. */
    public static function of(V $visit): ?VetBill
    {
        return VetBill::query()->withoutGlobalScope('business')->where('visit_id', $visit->getKey())->where('stands', true)->first();
    }

    /**
     * What the bill would hold by the fees of the day and by what was advised out of the goods. Nothing is written.
     * paisa null: no fee was set for it.
     *
     * @return array{fees: list<array{kind: string, name: string, qty: string, paisa: ?int}>, work: list<array{name: string, paisa: int}>, goods: list<array{item: Item, name: string, qty: ?string, paisa: ?int, lot_id: ?string, vaccine_id: ?string}>}
     */
    public static function proposal(V $visit): array
    {
        $business = Business::query()->findOrFail($visit->business_id);
        $visit->loadMissing(['animals', 'medicines.item.baseUnit']);
        $day = VetFees::on($business, $visit->day->toDateString());
        $species = $visit->animals->pluck('species')->all();
        $first = $species[0] ?? null;
        $again = $visit->atFarm() ? null : VetFees::pick($day, 'again', $first);
        $kind = $visit->atFarm() ? 'farm' : ($again !== null && Visits::seenWithin($visit, (int) $again->within_days) ? 'again' : 'clinic');
        $fees = [self::fee($kind, '1', $kind === 'again' ? $again->amount_paisa : VetFees::pick($day, $kind, $first)?->amount_paisa)];

        // Each animal beyond the first, at the price of its own kind.
        foreach (collect(array_slice($species, 1))->groupBy(fn ($s) => (string) VetFees::pick($day, 'further', $s)?->amount_paisa) as $sum => $same) {
            $fees[] = self::fee('further', (string) $same->count(), $sum === '' ? null : (int) $sum);
        }
        if ($visit->atFarm() && (float) $visit->km > 0) {
            $fees[] = self::fee('way', rtrim(rtrim((string) $visit->km, '0'), '.'), VetFees::pick($day, 'way', null)?->amount_paisa);
        }

        return [
            'fees' => $fees,
            'work' => VetFees::work($day, $species)->map(fn ($f) => ['name' => (string) $f->name, 'paisa' => $f->amount_paisa])->values()->all(),
            // Vaccines out of the goods that were given at this visit and are not sold yet (M78.03), then what was advised.
            'goods' => [...Sells::forBill($visit), ...$visit->medicines->filter(fn ($m) => $m->item !== null && $m->item->status === Item::ACTIVE && $m->item->item_type !== 'service')->unique('item_id')->map(fn ($m) => ['item' => $m->item, 'name' => (string) $m->item->name, 'qty' => null, 'paisa' => self::listPrice($m->item), 'lot_id' => null, 'vaccine_id' => null])->values()->all()],
        ];
    }

    /**
     * The bill, and the visit is done with it. The same form sent twice gives the first bill back.
     *
     * $data: form_key; fees: rows of kind (VetFee::KINDS), name (other work), qty, paisa (for one); goods: rows of item_id, qty (base unit), paisa (for one; null = the price of
     * the list), lot_id, vaccine_id (M78.03: the vaccine this line sells); discount_type (amount|percent), discount_value; pay (now|part|due), amount (taka, for part),
     * account_id; day (today when left out); override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VetException billed, state, later, bill_day, nothing, goods, goods_price, amount|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function write(V $visit, array $data, string $userId): VetBill
    {
        return DB::transaction(function () use ($visit, $data, $userId) {
            $row = Visits::lock($visit);
            $business = Business::query()->findOrFail($row->business_id);
            $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : throw Visits::no('form');

            if (($again = VetBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) !== null) {
                // An old page of a bill that was taken back since, or of another visit, is no bill of this one.
                return $again->stands && (string) $again->visit_id === (string) $row->getKey() ? $again : throw Visits::no('form');
            }

            self::of($row) !== null && throw Visits::no('billed');
            $row->state === V::CANCELLED && throw Visits::no('state', ['state' => __('vet_visits.states.'.$row->state)]);
            $row->day->toDateString() > Animals::today() && throw Visits::no('later');

            ($data['day'] ?? Animals::today()) < $row->day->toDateString() && throw Visits::no('bill_day', [], 'day');

            // Of this visit, and not sold before: they stay locked until the bill is written, and before rows() locks the business, as Sells::sale does.
            $given = array_filter(self::goods($data), fn (array $g) => filled($g['vaccine_id'] ?? null));
            $vaccines = array_map(strval(...), array_column($given, 'item_id', 'vaccine_id'));
            count($vaccines) === count($given) || throw Visits::no('form');
            Sells::claim($row, $vaccines);
            [$items, $kinds] = self::rows($business, $data);
            $items === [] && throw Visits::no('nothing');
            $input = [
                'party_id' => (string) $row->party_id, 'voucher_date' => $data['day'] ?? Animals::today(), 'notes' => (string) __('vet_visits.papers.bill', ['visit' => $row->label('bn')], 'bn'), 'items' => $items, 'override_reason' => ($data['override_reason'] ?? null) ?: null,
                'bill_discount_type' => ($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', 'bill_discount_value' => (float) ($data['discount_value'] ?? 0) > 0 ? (string) $data['discount_value'] : null, 'extra_meta' => ['vet_visit_id' => (string) $row->getKey()],
            ];
            $paid = self::paid($business, $input, $data);
            $paid > 0 && $input['payments'] = [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paid)]];
            [$sale] = SalesService::createSale($business, $input, $userId);

            $bill = (new VetBill)->forceFill(['business_id' => $business->getKey(), 'visit_id' => $row->getKey(), 'voucher_id' => $sale->getKey(), 'form_key' => $key, 'created_by' => $userId]);
            $bill->save();

            foreach (SalesBook::lines($sale, 'item')->values() as $i => $line) {
                (new VetBillLine)->forceFill(['business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'voucher_line_id' => $line->getKey()] + $kinds[$i])->save();
            }

            $row->forceFill(['state' => V::DONE, 'free' => false, 'arrived_at' => $row->arrived_at ?? now(), 'done_at' => $row->done_at ?? now()])->save();
            Audit::record('health.vet.visit.billed', $row, summary: __('vet_visits.audit.billed', ['visit' => $row->label('bn'), 'no' => $sale->number], 'bn'), business: $business);

            return $bill->setRelation('voucher', $sale);
        });
    }

    /** The sale does not stand any more (VisitKeeper, inside its transaction): the visit waits for a bill again. */
    public static function undone(VetBill $bill): void
    {
        $bill->forceFill(['stands' => false, 'undone_at' => now()])->save();
    }

    /**
     * Sums of the bills of these visits, with a fixed number of queries. total = the sale less what came back.
     *
     * @param  iterable<V>  $visits
     * @return array<string, array{number: string, voucher_id: string, total: int, paid: int, open: int}> by visit id; only visits with a bill
     */
    public static function figures(Business $business, iterable $visits): array
    {
        $bills = VetBill::query()->withoutGlobalScope('business')->whereIn('visit_id', collect($visits)->map(fn (V $v) => (string) $v->getKey())->all())->where('stands', true)->get();
        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $bills->pluck('voucher_id')->all())->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $open = RepairMoney::openOf((string) $business->getKey(), $sales->pluck('party_id')->unique()->map(strval(...))->values()->all(), $sales, $worth);
        $out = [];

        foreach ($bills as $bill) {
            $id = (string) $bill->voucher_id;
            $left = max(0, $open[$id] ?? 0);
            $out[(string) $bill->visit_id] = ['number' => (string) $sales[$id]->number, 'voucher_id' => $id, 'total' => $worth[$id] ?? 0, 'paid' => ($worth[$id] ?? 0) - $left, 'open' => $left];
        }

        return $out;
    }

    /** Done and nobody wrote a bill yet, the oldest first. @return Builder<V> */
    public static function waiting(Business $business): Builder
    {
        return Visits::query($business)->where('state', V::DONE)->where('free', false)->whereDoesntHave('bill')->orderBy('day')->orderBy('serial');
    }

    /** With a bill that stands, the newest first. @return Builder<V> */
    public static function billed(Business $business): Builder
    {
        return Visits::query($business)->whereHas('bill')->orderByDesc('day')->orderByDesc('serial');
    }

    /** The price of one in the list of products, in paisa. */
    public static function listPrice(Item $item): ?int
    {
        return $item->sell_price === null ? null : Money::toPaisa(SaleBuilder::taka($item->sell_price));
    }

    // -------------------------------------------------------------- inside

    /** @return array{kind: string, name: string, qty: string, paisa: ?int} */
    private static function fee(string $kind, string $qty, ?int $paisa): array
    {
        return ['kind' => $kind, 'name' => (string) __('vet_visits.lines.'.$kind), 'qty' => $qty, 'paisa' => $paisa];
    }

    /**
     * Rows as SaleBuilder takes them, and beside them what each is for. A fee of nothing is no line; goods given for nothing are one, because they leave the stock.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{kind: string, vaccine_id: ?string}>}
     */
    private static function rows(Business $business, array $data): array
    {
        $rows = $kinds = [];

        foreach ((array) ($data['fees'] ?? []) as $fee) {
            $kind = is_array($fee) && isset(VisitItems::OF[$fee['kind'] ?? '']) ? (string) $fee['kind'] : throw Visits::no('form');

            if ((int) ($fee['paisa'] ?? 0) <= 0 || (float) ($fee['qty'] ?? 1) <= 0) {
                continue;
            }

            $item = VisitItems::get($business, $kind);
            $rows[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) ($fee['qty'] ?? '1'), 'rate' => Money::toTaka((int) $fee['paisa']), 'line_name' => $kind === 'work' && filled($fee['name'] ?? null) ? (string) $fee['name'] : (string) __('vet_visits.lines.'.$kind, [], 'bn')];
            $kinds[] = ['kind' => $kind, 'vaccine_id' => null];
        }

        $goods = self::goods($data);
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_filter(array_column($goods, 'item_id'), fn ($id) => is_string($id) && Str::isUuid($id)))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $store = $goods === [] ? null : SalesForms::defaultStore($business);

        foreach ($goods as $i => $g) {
            $item = $items->get((string) $g['item_id']);
            $item !== null && $item->item_type !== 'service' || throw Visits::no('goods', [], 'goods.'.$i.'.item_id');
            $paisa = $g['paisa'] ?? self::listPrice($item) ?? throw Visits::no('goods_price', ['item' => $item->name], 'goods.'.$i.'.rate');
            $lot = Str::isUuid($g['lot_id'] ?? null) ? Lot::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $item->getKey())->find($g['lot_id']) : null;
            // A named lot is taken from where it lies.
            $in = $lot === null ? [] : Watch::stores($lot);
            $rows[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $g['qty'], 'rate' => Money::toTaka((int) $paisa), 'stock_location_id' => $in === [] || isset($in[$store]) ? $store : (string) array_key_first($in), 'lot_id' => $lot === null ? null : (string) $lot->getKey()];
            $kinds[] = ['kind' => VetBillLine::GOODS, 'vaccine_id' => ($g['vaccine_id'] ?? null) ?: null];
        }

        return [$rows, $kinds];
    }

    /** Rows of goods that say what and how much. The keys stay: a refusal is shown at its row. @return array<int|string, array<string, mixed>> */
    private static function goods(array $data): array
    {
        return array_filter((array) ($data['goods'] ?? []), fn ($g) => is_array($g) && filled($g['item_id'] ?? null) && (float) ($g['qty'] ?? 0) > 0);
    }

    /** What is paid now, in paisa. */
    private static function paid(Business $business, array $input, array $data): int
    {
        if (($data['pay'] ?? 'now') === 'due') {
            return 0;
        }

        $total = (int) SaleBuilder::build($business, $input)['totals']['total'];

        if (($data['pay'] ?? 'now') === 'now') {
            return $total;
        }

        $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
        $paisa > 0 || throw Visits::no('amount', [], 'amount');
        $paisa <= $total || throw Visits::no('amount_over', ['total' => Money::show($total)], 'amount');

        return $paisa;
    }
}
