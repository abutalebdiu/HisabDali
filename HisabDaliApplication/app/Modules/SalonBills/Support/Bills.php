<?php

namespace App\Modules\SalonBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Models\AppointmentLine;
use App\Modules\Appointments\Support\Visits;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosPrices;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Models\SalonBillLine;
use App\Modules\SalonCommission\Support\Commission;
use App\Modules\SalonPackages\Models\SalonCardTerm;
use App\Modules\SalonPackages\Support\Buyers;
use App\Modules\SalonPackages\Support\Cards;
use App\Modules\SalonPackages\Support\Packages;
use App\Modules\SalonPackages\Support\PlanMoney;
use App\Modules\SalonPackages\Support\Types\SalonPlanType;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonSupplies\Support\Usage;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.03 The bill of a salon: the only writer of salon_bills and their lines.
 *
 * The money is a POS sale (PosSale: outlet, shift, stock, discount limit,
 * credit limit, VAT, change), written in one transaction with what the sale
 * does not know: the visit, who did what, uses of packages, the card.
 *
 *  - Price: the service's own (or the one agreed in the visit). Higher only
 *    where it is a price "from" or none is written; lower is a discount and
 *    counts against the person's limit. The card's percent comes off the
 *    price itself, so it does not.
 *  - A use of a package costs what it is worth, VAT inside, with nothing off;
 *    2160 pays it (PV voucher, written before the sale so that no credit
 *    limit is in the way, and set against that sale).
 *  - preview() writes the same bill and takes it back: there is no second
 *    way of working it out.
 *  - It stands or falls with its sale, from whatever page that is reversed
 *    (SalonBillKeeper).
 *
 * Added by hand (batch 26).
 */
final class Bills
{
    /**
     * @param  array<string, mixed>  $data  form_key; outlet_id; party_id or new_name and new_mobile; customer_name; appointment_id;
     *                                      services: list of [service_id, staff_id, price, discount_type, discount_value, package_line_id, line_id];
     *                                      goods: list of [item_id, unit_id, qty, price, discount_type, discount_value];
     *                                      bill_discount_type, bill_discount_value, use_card (default true), payments [account_id, amount], auto_pay, notes, override_reason
     *
     * @throws BillException|\App\Modules\SalonPackages\Support\PlanException|\App\Modules\Pos\Support\PosException|\App\Modules\Sales\Support\SalesException|\App\Modules\Appointments\Support\AppointmentException|\Throwable
     */
    public static function create(Business $business, array $data, string $userId): SalonBill
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = strtolower((string) $data['form_key']);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['salon.bill:'.$key]);

            if (($have = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $have;
            }

            $outlet = self::outlet($business, $data['outlet_id'] ?? null, $userId);
            $visit = self::visit($business, $data['appointment_id'] ?? null);
            $party = Buyers::of($business, $data);
            $partyId = $party === null ? ($visit?->party_id === null ? null : (string) $visit->party_id) : (string) $party->getKey();
            $term = ($data['use_card'] ?? true) ? Cards::termFor($business, $partyId) : null;

            $rows = [...self::services($business, array_values((array) ($data['services'] ?? [])), $visit, $partyId, $term), ...self::goods($business, $outlet, array_values((array) ($data['goods'] ?? [])), $partyId, $term)];

            if ($rows === []) {
                throw new BillException('empty');
            }

            $worth = array_sum(array_map(fn (array $r) => $r['taken']['paisa'] ?? 0, $rows));
            $uses = array_filter($rows, fn (array $r) => isset($r['taken'])) !== [];
            $sale = ['party_id' => $partyId, 'notes' => $data['notes'] ?? null, 'override_reason' => $data['override_reason'] ?? null, 'client_uuid' => $key] + self::saleRows($rows, $data, $uses);
            [$sale, $tendered, $change] = self::money($business, $outlet, $sale, (array) ($data['payments'] ?? []), ! empty($data['auto_pay']), $worth);

            // First what the packages pay: the sale's credit check then sees it.
            $paid = $worth === 0 ? null : Vouchers::create($business, 'salon_package_use', ['voucher_date' => PlanMoney::today(), 'party_id' => $partyId], [PlanMoney::line($business, SalonPlanType::OWED, 'debit', $worth)], $userId);
            $done = PosSale::create($business, $outlet, $sale, $userId);
            $voucher = $done['voucher'];
            $paid?->forceFill(['meta' => ['allocations' => [['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $worth]]] + (array) $paid->meta])->save();

            $bill = self::write($business, $voucher, $rows, [
                'package_voucher_id' => $paid?->getKey(), 'appointment_id' => $visit?->getKey(),
                'customer_name' => $partyId !== null ? null : (mb_substr(trim((string) ($data['customer_name'] ?? '')), 0, 100) ?: $visit?->customer_name),
                'card_term_id' => $term?->getKey(), 'package_paisa' => $worth, 'source' => SalonBill::BILL, 'form_key' => $key,
                'tendered_paisa' => $worth > 0 ? $tendered : $done['tendered_paisa'], 'change_paisa' => $worth > 0 ? $change : $done['change_paisa'],
            ], $userId);

            $visit === null || Visits::billed($visit, (string) $bill->getKey());
            Usage::billed($bill);

            return $bill;
        });
    }

    /**
     * The bill as it would be, written and taken back. What is handed over
     * does not matter here: total_paisa less package_paisa is to be paid.
     *
     * @param  array<string, mixed>  $data  as create()
     *
     * @throws \Throwable what create() refuses
     */
    public static function preview(Business $business, array $data, string $userId): SalonBill
    {
        // Made if it is not there yet, outside of what is taken back.
        PosOutlets::ensureDefault($business, $userId);
        $cash = SalesBook::cashAccountId($business);

        try {
            DB::transaction(function () use ($business, $data, $userId, $cash) {
                $bill = self::create($business, ['payments' => [['account_id' => $cash]], 'auto_pay' => true] + $data, $userId);

                throw new PreviewDone($bill->load(['lines.staff', 'lines.package', 'party', 'cardTerm']));
            });
        } catch (PreviewDone $e) {
            return $e->bill;
        }
    }

    /** @throws BillException reversed|\App\Modules\Sales\Support\SalesException|\Throwable */
    public static function reverse(SalonBill $bill, string $reason, string $userId): SalonBill
    {
        return DB::transaction(function () use ($bill, $reason, $userId) {
            $row = self::lock($bill);

            if (! $row->stands()) {
                throw new BillException('reversed', ['number' => $row->number()], 'reason');
            }

            SalesService::reverseSale($row->voucher, $reason, $userId);

            return $row->refresh();
        });
    }

    /** The sale is reversed (SalonBillKeeper, inside its transaction): the visit waits for a bill again and the uses are back in their packages. */
    public static function undone(SalonBill $bill): void
    {
        $bill->forceFill(['state' => SalonBill::REVERSED, 'reversed_at' => now()])->save();
        Packages::giveBack($bill);
        Visits::unbilled((string) $bill->getKey());
        Usage::unbilled($bill);
    }

    /**
     * A sale with services made at the plain counter gets its staff.
     *
     * @param  array<string, ?string>  $staff  sale line id => staff id
     *
     * @throws BillException not_a_sale, no_service, staff
     */
    public static function adopt(Business $business, Voucher $sale, array $staff, string $userId): SalonBill
    {
        return DB::transaction(function () use ($business, $sale, $staff, $userId) {
            $sale = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'sale')->lockForUpdate()->findOrFail($sale->getKey());

            if (($have = self::query($business)->where('voucher_id', $sale->getKey())->first()) !== null) {
                return $have;
            }
            if (! $sale->isPosted()) {
                throw new BillException('not_a_sale');
            }

            $lines = SalesBook::lines($sale, 'item');
            $services = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('item_id', $lines->pluck('item_id'))->get()->keyBy('item_id');

            if ($services->isEmpty()) {
                throw new BillException('no_service');
            }

            $rows = $lines->map(function (VoucherLine $l) use ($business, $services, $staff) {
                $service = $services->get($l->item_id);

                return [
                    'kind' => $service === null ? SalonBillLine::GOODS : SalonBillLine::SERVICE, 'service_id' => $service?->getKey(), 'item_id' => (string) $l->item_id, 'unit_id' => $l->unit_id,
                    'staff_id' => $service === null ? null : self::staffId($business, $staff[(string) $l->getKey()] ?? null), 'price' => (int) $l->rate_paisa, 'name' => $service?->name_bn ?? (string) $l->description,
                ];
            })->values()->all();

            $bill = self::write($business, $sale, $rows, [
                'source' => SalonBill::POS, 'form_key' => (string) $sale->getKey(), 'tendered_paisa' => (int) data_get($sale->meta, 'pos.tendered_paisa', 0), 'change_paisa' => (int) data_get($sale->meta, 'pos.change_paisa', 0),
            ], $userId);
            Usage::billed($bill);

            return $bill;
        });
    }

    /** Who did it, written or changed later. In a month whose commission is closed a name can be added, not changed. @throws BillException reversed, staff, month_closed */
    public static function setStaff(SalonBillLine $line, ?string $staffId): SalonBillLine
    {
        return DB::transaction(function () use ($line, $staffId) {
            $bill = self::lock($line->bill);
            $line = SalonBillLine::query()->withoutGlobalScope('business')->where('kind', SalonBillLine::SERVICE)->lockForUpdate()->findOrFail($line->getKey());
            $business = Business::query()->findOrFail($bill->business_id);
            $staffId = $staffId === $line->staff_id ? $staffId : self::staffId($business, $staffId);

            if (! $bill->stands()) {
                throw new BillException('reversed', ['number' => $bill->number()], 'staff');
            }
            if ($staffId === $line->staff_id) {
                return $line;
            }
            if ($line->staff_id !== null && Commission::monthClosed($business, substr($bill->dayString(), 0, 7))) {
                throw new BillException('month_closed', [], 'staff');
            }

            $was = $line->staff?->name;
            $line->forceFill(['staff_id' => $staffId])->save();
            $line->unsetRelation('staff');
            Audit::record('service.salon.bill.staff', $bill, summary: __('salon_bills.audit.staff', ['number' => $bill->number(), 'service' => $line->name, 'staff' => $line->staff?->name ?? '-'], 'bn'),
                changes: Audit::compare(['staff' => $was], ['staff' => $line->staff?->name]), business: $business);

            return $line;
        });
    }

    // ------------------------------------------------------------- reading

    /**
     * Services of the bills that stand, with ->day (Y-m-d) and ->number of
     * the bill. What was given back through a sale return is off already:
     * net_paisa is what is left (not to be saved), and a line given back
     * whole is not in the list. Lines nobody's name is on have staff_id null.
     *
     * @return Collection<int, SalonBillLine>
     */
    public static function serviceLines(Business $business, string $from, string $to, ?string $staffId = null): Collection
    {
        return self::linesOf($business, $from, $to, SalonBillLine::SERVICE, $staffId);
    }

    /** The same for goods sold on these bills. @return Collection<int, SalonBillLine> */
    public static function goodsLines(Business $business, string $from, string $to, ?string $staffId = null): Collection
    {
        return self::linesOf($business, $from, $to, SalonBillLine::GOODS, $staffId);
    }

    /** Bills of a customer that stand, the latest first. @return Collection<int, SalonBill> */
    public static function forParty(Business $business, string $partyId): Collection
    {
        return self::query($business)->standing()->where('party_id', $partyId)->with(['voucher', 'lines.staff', 'lines.service', 'lines.package'])->orderByDesc('day')->orderByDesc('created_at')->get();
    }

    /** Sales with services made at the plain counter that nobody's name is on. */
    public static function withoutBill(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('vouchers.business_id', $business->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('voucher_lines')->join('salon_services', 'salon_services.item_id', '=', 'voucher_lines.item_id')->whereColumn('voucher_lines.voucher_id', 'vouchers.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('salon_bills')->whereColumn('salon_bills.voucher_id', 'vouchers.id'));
    }

    /** Services on bills that nobody's name is on. */
    public static function withoutStaff(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return SalonBillLine::query()->withoutGlobalScope('business')->where('salon_bill_lines.business_id', $business->getKey())->where('salon_bill_lines.kind', SalonBillLine::SERVICE)->whereNull('salon_bill_lines.staff_id')
            ->whereHas('bill', fn ($q) => $q->where('state', SalonBill::OPEN));
    }

    /** Of these sales, what packages bought before have paid. @param list<string> $saleIds */
    public static function paidByPackages(array $saleIds): int
    {
        return $saleIds === [] ? 0 : (int) SalonBill::query()->withoutGlobalScope('business')->whereIn('voucher_id', $saleIds)->sum('package_paisa');
    }

    public static function query(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return SalonBill::query()->withoutGlobalScope('business')->where('salon_bills.business_id', $business->getKey());
    }

    // -------------------------------------------------------------- inside

    private static function linesOf(Business $business, string $from, string $to, string $kind, ?string $staffId): Collection
    {
        $lines = SalonBillLine::query()->withoutGlobalScope('business')->select('salon_bill_lines.*')->selectRaw("to_char(salon_bills.day, 'YYYY-MM-DD') as day, vouchers.number as number")
            ->join('salon_bills', 'salon_bills.id', '=', 'salon_bill_lines.salon_bill_id')->join('vouchers', 'vouchers.id', '=', 'salon_bills.voucher_id')
            ->where('salon_bills.business_id', $business->getKey())->where('salon_bills.state', SalonBill::OPEN)->whereBetween('salon_bills.day', [$from, $to])
            ->where('salon_bill_lines.kind', $kind)->when($staffId !== null, fn ($q) => $q->where('salon_bill_lines.staff_id', $staffId))
            ->with(['service', 'staff'])->orderBy('salon_bills.day')->orderBy('vouchers.number')->orderBy('salon_bill_lines.line_no')->get()->toBase();
        $back = [];

        foreach ($lines->pluck('voucher_line_id')->filter()->chunk(1000) as $ids) {
            $back += VoucherLine::query()->withoutGlobalScope('business')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')->whereIn('voucher_lines.ref_line_id', $ids->all())
                ->where('vouchers.voucher_type', 'sale_return')->where('vouchers.status', Voucher::POSTED)->get(['voucher_lines.*'])
                ->groupBy('ref_line_id')->map(fn ($g) => ['net' => $g->sum(fn (VoucherLine $l) => (int) $l->amount_paisa - VatLines::inclusiveVat($l)), 'qty' => $g->sum(fn (VoucherLine $l) => Num::parse((string) $l->qty, Num::QTY))])->all();
        }

        return $lines->each(function (SalonBillLine $l) use ($back) {
            if (($gone = $back[$l->voucher_line_id] ?? null) !== null) {
                $l->net_paisa = max(0, $l->net_paisa - (int) $gone['net']);
                $l->qty = Num::format(max(0, Num::parse((string) $l->qty, Num::QTY) - (int) $gone['qty']), 3);
            }
        })->filter(fn (SalonBillLine $l) => Num::parse((string) $l->qty, Num::QTY) > 0)->values();
    }

    /** @param list<array<string, mixed>> $rows @param array<string, mixed> $fields */
    private static function write(Business $business, Voucher $voucher, array $rows, array $fields, string $userId): SalonBill
    {
        $lines = SalesBook::lines($voucher, 'item')->values();
        $out = [];

        foreach ($rows as $i => $row) {
            /** @var VoucherLine $line in the same order as they were given */
            $line = $lines[$i];
            $whole = Num::mulDiv(Num::parse((string) $line->qty, Num::QTY), (int) $row['price'], 1000);
            $out[] = [
                'line_no' => $i + 1, 'voucher_line_id' => $line->getKey(), 'kind' => $row['kind'], 'service_id' => $row['service_id'] ?? null, 'item_id' => $row['item_id'], 'staff_id' => $row['staff_id'] ?? null,
                'appointment_line_id' => $row['line_id'] ?? null, 'name' => mb_substr((string) $row['name'], 0, 200), 'qty' => $line->qty, 'unit_id' => $line->unit_id, 'price_paisa' => (int) $row['price'],
                'discount_paisa' => $whole - $line->netPaisa(), 'card_paisa' => $whole - (int) $line->amount_paisa, 'net_paisa' => $line->netPaisa() - VatLines::inclusiveVat($line), 'vat_paisa' => VatLines::vatOf($line),
                'package_id' => isset($row['taken']) ? $row['taken']['package']->getKey() : null,
            ];
        }

        $bill = new SalonBill;
        $bill->forceFill($fields + [
            'business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'outlet_id' => data_get($voucher->meta, 'outlet_id'), 'party_id' => $voucher->party_id, 'day' => SalesService::dateOf($voucher), 'state' => SalonBill::OPEN,
            'total_paisa' => (int) $voucher->total_paisa, 'discount_paisa' => array_sum(array_column($out, 'discount_paisa')), 'card_paisa' => array_sum(array_column($out, 'card_paisa')), 'vat_paisa' => array_sum(array_column($out, 'vat_paisa')), 'created_by' => $userId,
        ])->save();

        foreach ($out as $i => $row) {
            $line = new SalonBillLine;
            $line->forceFill($row + ['business_id' => $business->getKey(), 'salon_bill_id' => $bill->getKey()])->save();
            isset($rows[$i]['taken']) && Packages::write($bill, $line, $rows[$i]['taken'], $userId);
        }

        return $bill->setRelation('voucher', $voucher)->load('lines');
    }

    /**
     * Lines of services: from the visit's prices or the list, uses of packages taken out.
     *
     * @return list<array<string, mixed>> kind, service_id, item_id, unit_id, staff_id, line_id, qty, price, rate, off, name, taken
     */
    private static function services(Business $business, array $given, ?Appointment $visit, ?string $partyId, ?SalonCardTerm $term): array
    {
        $given = array_values(array_filter($given, fn ($r) => filled($r['service_id'] ?? null) || filled($r['package_line_id'] ?? null)));
        $agreed = $visit === null ? collect() : $visit->lines()->get()->keyBy(fn (AppointmentLine $l) => (string) $l->getKey());
        $wanted = array_values(array_filter(array_map(fn ($r) => (string) ($r['package_line_id'] ?? ''), $given)));

        if ($wanted !== [] && $partyId === null) {
            throw new BillException('package_party', [], 'party_id');
        }

        $taken = $wanted === [] ? [] : Packages::take($business, $partyId, $wanted, PlanMoney::today());
        $all = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_filter(array_column($given, 'service_id')))->get()->keyBy('id');
        $rows = [];

        foreach ($given as $i => $row) {
            $use = filled($row['package_line_id'] ?? null) ? array_shift($taken) : null;
            $service = $use === null ? $all->get($row['service_id']) : $use['line']->service;

            if ($service === null || ! $service->active) {
                throw new BillException('service', ['n' => Display::number($i + 1)], "services.$i.service_id");
            }

            $from = $agreed->get((string) ($row['line_id'] ?? ''));
            $base = ['kind' => SalonBillLine::SERVICE, 'service_id' => (string) $service->getKey(), 'item_id' => (string) $service->item_id, 'unit_id' => (string) $service->item->base_unit_id, 'name' => $service->name_bn, 'qty' => '1',
                'staff_id' => self::staffId($business, $row['staff_id'] ?? null, "services.$i.staff_id"), 'line_id' => $from?->getKey()];

            if ($use !== null) {
                $rows[] = $base + ['price' => $use['paisa'], 'rate' => $use['paisa'], 'off' => 0, 'taken' => $use];

                continue;
            }

            $list = $from !== null && (string) $from->service_id === (string) $service->getKey() && $from->price_paisa !== null ? (int) $from->price_paisa : $service->price_paisa;
            $rows[] = $base + self::price($row, $list, (bool) $service->price_from ? null : (int) $service->price_paisa, 1000, $term?->services_bp ?? 0, $service->label(), "services.$i");
        }

        return $rows;
    }

    /** Goods out of the outlet's store. @return list<array<string, mixed>> as services() */
    private static function goods(Business $business, Outlet $outlet, array $given, ?string $partyId, ?SalonCardTerm $term): array
    {
        $given = array_values(array_filter($given, fn ($r) => filled($r['item_id'] ?? null)));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->whereIn('id', array_column($given, 'item_id'))->get()->keyBy('id');
        $rows = [];

        foreach ($given as $i => $row) {
            $item = $items->get($row['item_id']) ?? throw new BillException('item', ['n' => Display::number($i + 1)], "goods.$i.item_id");
            $unit = (string) (($row['unit_id'] ?? null) ?: $item->base_unit_id);
            $qty = Num::parse((string) (($row['qty'] ?? null) ?: '1'), Num::QTY);
            $list = PosPrices::rate($business, $outlet, (string) $item->getKey(), $unit, $partyId)['rate_paisa'] ?? null;
            $rows[] = ['kind' => SalonBillLine::GOODS, 'item_id' => (string) $item->getKey(), 'unit_id' => $unit, 'name' => (string) $item->name, 'qty' => Num::format($qty, 3), 'staff_id' => self::staffId($business, $row['staff_id'] ?? null, "goods.$i.staff_id")]
                + self::price($row, $list, 0, $qty, $term?->goods_bp ?? 0, (string) $item->name, "goods.$i");
        }

        return $rows;
    }

    /**
     * The price of one, the rate after the card, and what else comes off the
     * line. $most: how high it may be typed over the list, null = a price "from"
     * (the list of today counts too, when the visit agreed on an older one).
     *
     * @return array{price: int, rate: int, off: int}
     *
     * @throws BillException price_needed, price_over
     */
    private static function price(array $row, ?int $list, ?int $most, int $qty, int $bp, string $name, string $field): array
    {
        $typed = filled($row['price'] ?? null) ? Money::toPaisa(SaleBuilder::taka($row['price'])) : null;
        $list = $list > 0 ? $list : null;
        $price = $list ?? $typed ?? throw new BillException('price_needed', ['name' => $name], $field.'.price');

        if ($typed !== null && $typed > $price) {
            $most === null || $typed <= $most || throw new BillException('price_over', ['name' => $name, 'price' => Money::show($price)], $field.'.price');
            $price = $typed;
        }

        $rate = $price - Num::mulDiv($price, $bp, 10000);
        // A price typed lower than the list is a discount of that much.
        $lower = $typed === null ? 0 : Num::mulDiv($qty, $price - $typed, 1000);
        $whole = Num::mulDiv($qty, $rate, 1000);

        return ['price' => $price, 'rate' => $rate, 'off' => $lower + SaleBuilder::discount((string) ($row['discount_type'] ?? 'amount'), $row['discount_value'] ?? null, max(0, $whole - $lower))];
    }

    /** @return array{items: list<array<string, mixed>>, bill_discount_type: string, bill_discount_value: ?string} */
    private static function saleRows(array $rows, array $data, bool $uses): array
    {
        [$type, $value] = [(string) ($data['bill_discount_type'] ?? 'amount'), $data['bill_discount_value'] ?? null];

        // The discount of the whole bill does not touch what a package has paid: it goes on the other lines.
        if ($uses && filled($value)) {
            $left = array_map(fn (array $r) => isset($r['taken']) ? 0 : max(0, Num::mulDiv(Num::parse($r['qty'], Num::QTY), $r['rate'], 1000) - $r['off']), $rows);
            $whole = SaleBuilder::discount($type, $value, array_sum($left));

            if ($whole > array_sum($left)) {
                throw new BillException('discount_over', [], 'bill_discount_value');
            }

            foreach (SaleBuilder::spread($whole, $left) as $i => $part) {
                $rows[$i]['off'] += $part;
            }

            $value = null;
        }

        return ['bill_discount_type' => $type, 'bill_discount_value' => $value, 'items' => array_map(fn (array $r) => [
            'item_id' => $r['item_id'], 'unit_id' => $r['unit_id'], 'qty' => $r['qty'], 'rate' => Money::toTaka($r['rate']),
            'discount_type' => 'amount', 'discount_value' => $r['off'] > 0 ? Money::toTaka($r['off']) : null, 'vat_inside' => isset($r['taken']),
        ], $rows)];
    }

    /**
     * The money lines. With uses of packages the change is worked out here:
     * they pay their part first, and the sale only hears of the rest.
     *
     * @return array{0: array<string, mixed>, 1: int, 2: int} sale, handed over, change
     */
    private static function money(Business $business, Outlet $outlet, array $sale, array $payments, bool $all, int $worth): array
    {
        $payments = array_values(array_filter($payments, fn ($p) => filled($p['account_id'] ?? null) && ($all || filled($p['amount'] ?? null))));

        if ($worth === 0) {
            return [$sale + ['payments' => $payments, 'auto_pay' => $all && count($payments) === 1], 0, 0];
        }

        $rest = PosSale::total($business, PosSale::input($outlet, $sale)) - $worth;

        if ($all && count($payments) === 1) {
            $payments[0]['amount'] = Money::toTaka($rest);
        }

        [$payments, $tendered, $change] = PosSale::payments($payments, $rest, (string) $outlet->payment_account_id);

        return [$sale + ['payments' => $payments, 'auto_pay' => false], $tendered, $change];
    }

    private static function outlet(Business $business, ?string $id, string $userId): Outlet
    {
        if (filled($id)) {
            return Outlet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) ?? throw new BillException('outlet', [], 'outlet_id');
        }

        PosOutlets::ensureDefault($business, $userId);

        return PosOutlets::last($business, $userId) ?? PosOutlets::forUser($business, $userId)->first() ?? throw new BillException('outlet', [], 'outlet_id');
    }

    /** The visit, locked. @throws BillException visit, visit_billed */
    private static function visit(Business $business, ?string $id): ?Appointment
    {
        if (blank($id)) {
            return null;
        }

        $visit = Appointment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->find($id) ?? throw new BillException('visit', [], 'appointment_id');

        if ($visit->isBilled()) {
            throw new BillException('visit_billed', [], 'appointment_id');
        }

        return $visit;
    }

    /** @throws BillException staff */
    private static function staffId(Business $business, ?string $id, string $field = 'staff'): ?string
    {
        if (blank($id)) {
            return null;
        }

        return SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($id)->exists() ? (string) $id : throw new BillException('staff', [], $field);
    }

    private static function lock(SalonBill $bill): SalonBill
    {
        return SalonBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());
    }
}
