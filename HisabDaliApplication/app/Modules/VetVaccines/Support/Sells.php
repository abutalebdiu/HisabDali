<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVisits\Models\VetVisit;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M78.03 A vaccine that was given out of the goods of the clinic leaves the
 * stock by a sale, once: on the bill of the visit (VetVisits\Support\VisitBills,
 * vet_bill_lines.vaccine_id) or by a common sale written here. Nothing is
 * kept twice: whether it is sold says the bill or the sale, so one that is
 * taken back, from whatever page, frees it again. Expiry is watched by
 * ExpiryWatch\Support\SaleStops as in every sale. Added by hand (batch 45).
 */
final class Sells
{
    /** Which of these are sold, and by what. @param list<string> $ids @return array<string, array{voucher_id: string, number: string}> */
    public static function sold(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $bills = DB::table('vet_bill_lines as l')->join('vet_bills as b', 'b.id', '=', 'l.bill_id')->join('vouchers as v', 'v.id', '=', 'b.voucher_id')->where('b.stands', true)->whereIn('l.vaccine_id', $ids)->get(['l.vaccine_id as id', 'v.id as voucher_id', 'v.number']);
        $sales = DB::table('vet_vaccines as x')->join('vouchers as v', 'v.id', '=', 'x.voucher_id')->where('v.status', Voucher::POSTED)->whereIn('x.id', $ids)->get(['x.id', 'v.id as voucher_id', 'v.number']);

        return $bills->concat($sales)->mapWithKeys(fn ($r) => [(string) $r->id => ['voucher_id' => (string) $r->voucher_id, 'number' => (string) $r->number]])->all();
    }

    /** Given out of the goods and not sold yet, the oldest first. @return Collection<int, VetVaccine> */
    public static function waiting(Business $business): Collection
    {
        return self::open($business)->with(['animal.party', 'item.baseUnit', 'lot'])->orderBy('given_on')->orderBy('id')->limit(200)->get()->toBase();
    }

    /**
     * Rows for the bill of a visit: its vaccines out of the goods that are not sold. One of each; the vet writes how much it was.
     *
     * @return list<array{vaccine_id: string, item: Item, qty: string, lot_id: ?string, name: string, paisa: ?int}>
     */
    public static function forBill(VetVisit $visit): array
    {
        $rows = Vaccines::ofVisit($visit)->filter(fn (VetVaccine $v) => $v->item !== null);
        $sold = self::sold($rows->map(fn (VetVaccine $v) => (string) $v->getKey())->values()->all());

        return $rows->reject(fn (VetVaccine $v) => isset($sold[(string) $v->getKey()]))->map(fn (VetVaccine $v) => [
            'vaccine_id' => (string) $v->getKey(), 'item' => $v->item, 'qty' => '1', 'lot_id' => $v->lot_id === null ? null : (string) $v->lot_id, 'name' => $v->item->name.' ('.$v->animal->label().')', 'paisa' => self::price($v),
        ])->values()->all();
    }

    /**
     * For VisitBills::write, inside its transaction: these vaccines are of this visit, out of these goods and not sold. They stay locked until the bill is written.
     *
     * @param  array<string, string>  $items  vaccine id => item id
     *
     * @throws VetException sold, stock
     */
    public static function claim(VetVisit $visit, array $items): void
    {
        if ($items === []) {
            return;
        }

        $rows = VetVaccine::query()->withoutGlobalScope('business')->where('business_id', $visit->business_id)->where('visit_id', $visit->getKey())->where('state', VetVaccine::GIVEN)->whereIn('id', array_keys($items))->orderBy('id')->lockForUpdate()->get();
        ($rows->count() === count($items) && $rows->every(fn (VetVaccine $v) => (string) $v->item_id === $items[(string) $v->getKey()])) || throw Vaccines::no('stock');
        self::sold(array_keys($items)) === [] || throw Vaccines::no('sold');
    }

    /**
     * A common sale of vaccines that were given, to their owner.
     *
     * $data: rows (vaccine id => [qty in the unit of the item, rate in taka of one]), day, pay (now|part|due), amount (taka, for part), account_id, override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VetException sold, stock, one_owner, qty, amount|\Throwable
     */
    public static function sale(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $given = (array) $data['rows'];
            $rows = Vaccines::query($business)->whereIn('id', array_keys($given))->where('state', VetVaccine::GIVEN)->orderBy('id')->lockForUpdate()->get();
            ($rows->isNotEmpty() && $rows->count() === count($given)) || throw Vaccines::no('stock');
            $rows->load(['animal', 'item', 'lot']);
            $rows->every(fn (VetVaccine $v) => $v->item !== null) || throw Vaccines::no('stock');
            $rows->pluck('animal.party_id')->unique()->count() === 1 || throw Vaccines::no('one_owner');
            self::sold($rows->map(fn (VetVaccine $v) => (string) $v->getKey())->all()) === [] || throw Vaccines::no('sold');
            $store = SalesForms::defaultStore($business);
            $items = [];

            foreach ($rows as $v) {
                ['qty' => $qty, 'rate' => $rate] = $given[(string) $v->getKey()] + ['qty' => null, 'rate' => null];
                (float) $qty > 0 || throw Vaccines::no('qty', 'rows.'.$v->getKey().'.qty');
                $in = $v->lot === null ? [] : Watch::stores($v->lot);
                $items[] = [
                    'item_id' => (string) $v->item_id, 'unit_id' => (string) $v->item->base_unit_id, 'qty' => (string) $qty, 'rate' => blank($rate) ? '0' : (string) $rate, 'lot_id' => $v->lot_id,
                    // The named lot is taken from where it lies.
                    'stock_location_id' => $in === [] || isset($in[$store]) ? $store : (string) array_key_first($in),
                ];
            }

            $input = ['party_id' => (string) $rows->first()->animal->party_id, 'voucher_date' => $data['day'], 'items' => $items, 'notes' => (string) __('vet_vaccines.papers.sale', [], 'bn'), 'override_reason' => ($data['override_reason'] ?? null) ?: null];
            $total = (int) SaleBuilder::build($business, $input)['totals']['total'];
            $paid = match ($data['pay'] ?? 'now') {
                'due' => 0, 'part' => filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0, default => $total
            };
            ($data['pay'] ?? 'now') !== 'part' || ($paid > 0 && $paid <= $total) || throw Vaccines::no('amount', 'amount', ['total' => Money::show($total)]);
            $paid > 0 && $input['payments'] = [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paid)]];
            [$sale] = SalesService::createSale($business, $input, $userId);
            $rows->each(fn (VetVaccine $v) => $v->forceFill(['voucher_id' => $sale->getKey()])->save());
            Audit::record('health.vet.vaccine.sold', $sale, summary: (string) __('vet_vaccines.audit.sold', ['no' => $sale->number], 'bn'), business: $business);

            return $sale;
        });
    }

    /** One of it, by the list of products, in paisa. */
    public static function price(VetVaccine $v): ?int
    {
        return $v->item?->sell_price === null ? null : Money::toPaisa(SaleBuilder::taka($v->item->sell_price));
    }

    /** @return Builder<VetVaccine> */
    private static function open(Business $business): Builder
    {
        return Vaccines::query($business)->where('state', VetVaccine::GIVEN)->whereNotNull('item_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vet_bill_lines as l')->join('vet_bills as b', 'b.id', '=', 'l.bill_id')->where('b.stands', true)->whereColumn('l.vaccine_id', 'vet_vaccines.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'vet_vaccines.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }
}
