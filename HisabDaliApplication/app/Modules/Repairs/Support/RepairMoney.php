<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairBill;
use App\Modules\Repairs\Models\RepairMove;
use App\Modules\Repairs\Models\RepairPart;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.03 The money of a repair, and the only writer of repair_bills. The way
 * of TailorOrders\Support\OrderMoney, with one bill for one ticket.
 *
 *  - The bill at handing back is one ordinary sale: parts out of the stock,
 *    parts in words and the work as services. The parts leave the stock now.
 *  - Money before that is an ordinary collection with repair_ticket_id in its
 *    meta, set against nothing: an advance (1100 below zero), never income.
 *    settle() sets it against the bill.
 *  - Nothing is kept here that the vouchers know: figures() reads them, so a
 *    paper that is taken back on a common page is right at once.
 *    RepairKeeper sets the ticket and the advances right.
 *  - Locks: the ticket first (Tickets::lock), then its vouchers.
 *
 * Added by hand (batch 38).
 */
final class RepairMoney
{
    /** Heading of money that was kept when nothing was billed for it. */
    public const KEPT = '4090';

    // -------------------------------------------------------------- writing

    /**
     * Money for a ticket, before it is handed back or after. Returns the collection (the same form again gives the first one).
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws RepairException amount, over_left, state|\App\Modules\Sales\Support\SalesException
     */
    public static function take(T $ticket, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($ticket, $data, $userId) {
            $row = Tickets::lock($ticket);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'repair_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }

            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));

            if ($paisa <= 0) {
                throw new RepairException('amount', [], 'paid');
            }

            $voucher = self::advance($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            self::settle($row);

            return $voucher;
        });
    }

    /** An ordinary collection that belongs to this ticket and is set against nothing yet; inside a transaction that has the ticket. @throws RepairException over_left, state */
    public static function advance(T $row, int $paisa, ?string $accountId, string $key, string $userId): Voucher
    {
        $now = self::figures($row);

        // Not more than is owed, or than was told; without a price any sum is an advance.
        if ($row->state === T::CANCELLED || ($row->isOpen() && $row->failed())) {
            throw new RepairException('state', ['state' => __('repairs.states.'.($row->failed() ? 'failed' : $row->state))]);
        }
        if (($row->state === T::DELIVERED || $row->price_paisa !== null) && $paisa > $now['due']) {
            throw new RepairException($row->state === T::DELIVERED ? 'over_left' : 'over_price', ['left' => Money::show($now['due'])], 'paid');
        }

        return self::collect($row, $paisa, $accountId, $key, $userId);
    }

    /**
     * The thing goes back to the customer, with the bill, the money and what happens to an advance that is over.
     *
     * @param  array<string, mixed>  $data  form_key; work_paisa (or the fee for looking when it was not repaired), rates (part id => paisa), discount_type, discount_value, amount (taka or empty), account_id, rest (back|later|keep), override_reason
     *
     * @throws RepairException not_ready, part_rate, over_left, form|\App\Modules\Sales\Support\SalesException
     */
    public static function handBack(T $ticket, array $data, string $userId): RepairBill
    {
        return DB::transaction(function () use ($ticket, $data, $userId) {
            $row = Tickets::lock($ticket);
            $business = Business::query()->findOrFail($row->business_id);
            $key = self::key($data);

            if (($again = RepairBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) !== null) {
                return $again;
            }
            if ($row->state !== T::READY) {
                throw new RepairException('not_ready');
            }

            $rows = self::rows($business, $row, $data, true);
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
            // Money first, so that the credit limit sees what is really owed.
            $paisa > 0 && self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            $voucher = null;

            if ($rows !== []) {
                [$voucher] = SalesService::createSale($business, ['override_reason' => $data['override_reason'] ?? null] + self::sale($row, $rows, $data), $userId);
            }

            $bill = (new RepairBill)->forceFill(['ticket_id' => $row->getKey(), 'business_id' => $business->getKey(), 'voucher_id' => $voucher?->getKey(), 'state' => RepairBill::OPEN, 'given_on' => Tickets::today(), 'work_paisa' => max(0, (int) ($data['work_paisa'] ?? 0)), 'form_key' => $key, 'created_by' => $userId]);
            $bill->save();
            $days = $row->failed() ? 0 : ($row->warranty_days ?? (int) RepairSettings::of($business)['warranty_days']);
            $row->forceFill(['warranty_until' => $days > 0 ? CarbonImmutable::parse(Tickets::today())->addDays($days)->toDateString() : null]);
            Steps::put($row, T::GIVEN, $userId);
            self::settle($row);
            $over = self::figures($row)['over'];

            if ($paisa > 0 && $over > 0) {
                throw new RepairException('over_left', ['left' => Money::show(max(0, $paisa - $over))], 'paid');
            }

            self::rest($row, (string) ($data['rest'] ?? 'later'), $data['account_id'] ?? null, $userId);
            Audit::record('commerce.phone_shop.repair.given', $row->operation, summary: __('repairs.audit.given', ['code' => $row->code()], 'bn'), business: $business);
            $ticket->setRawAttributes($row->getAttributes(), true);

            return $bill;
        });
    }

    /** Handed back by mistake: the bill goes, the thing is here and ready again, its parts are in the stock again; money that was taken stays for the ticket. @throws RepairException reversed, reason|\App\Modules\Sales\Support\SalesException */
    public static function undo(RepairBill $bill, string $reason, string $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId) {
            $ticket = Tickets::lock($bill->ticket);
            $row = RepairBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());

            if (! $row->stands()) {
                throw new RepairException('reversed', [], 'reason');
            }
            if (mb_strlen(trim($reason)) < 3) {
                throw new RepairException('reason', [], 'reason');
            }

            // With a sale RepairKeeper does the rest, as it does from any other page.
            $row->voucher === null ? self::undone($row) : SalesService::reverseSale($row->voucher, mb_substr(__('repairs.papers.undone', ['n' => $ticket->serial], 'bn').': '.trim($reason), 0, 250), $userId);
            Audit::record('commerce.phone_shop.repair.undone', $ticket->operation, summary: __('repairs.audit.undone', ['code' => $ticket->code()], 'bn'), meta: ['reason' => trim($reason)], business: $ticket->business_id);
        });
    }

    /** The bill does not stand any more: the thing was never handed back. Called by undo() and RepairKeeper. */
    public static function undone(RepairBill $bill): void
    {
        $bill->forceFill(['state' => RepairBill::REVERSED, 'reversed_at' => now()])->save();
        $row = Tickets::lock($bill->ticket);

        if ($row->step === T::GIVEN) {
            RepairMove::query()->withoutGlobalScope('business')->where('ticket_id', $row->getKey())->where('to_step', T::GIVEN)->whereNull('undone_at')->update(['undone_at' => now()]);
            $row->forceFill(['step' => T::READY, 'warranty_until' => null])->save();
            Steps::follow($row);
        }

        self::settle($row);
    }

    /** What is over of the money of a ticket that is closed: back to the customer (KF), kept as an income, or it stays for him. */
    public static function rest(T $row, string $how, ?string $accountId, string $userId): void
    {
        if (! in_array($how, ['back', 'keep'], true)) {
            return;
        }

        self::settle($row);
        $over = self::figures($row)['over'];

        if ($over > 0) {
            $how === 'keep' ? self::keep($row, $over, $userId) : self::giveBack($row, $over, $accountId, $userId);
        }
    }

    /** Back to the customer: Dr 1100 of the customer / Cr money. @throws RepairException nothing_left, back_over */
    public static function giveBack(T $ticket, int $paisa, ?string $accountId, string $userId): void
    {
        self::spend($ticket, $paisa, 'given_back', function (Business $business, T $row) use ($paisa, $accountId, $userId) {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');

            return Vouchers::create($business, 'advance_back', ['voucher_date' => Tickets::today(), 'party_id' => (string) $row->party_id, 'notes' => __('repairs.papers.back', ['n' => $row->serial], 'bn'), 'meta' => ['repair_ticket_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        });
    }

    /** @throws RepairException nothing_left, back_over */
    public static function keep(T $ticket, int $paisa, string $userId): void
    {
        // An income that the customer "owes": it takes the advance on the account, no money moves.
        self::spend($ticket, $paisa, 'kept', fn (Business $business, T $row) => CategoryVouchers::record($business, 'income', ['voucher_date' => Tickets::today(), 'party_id' => (string) $row->party_id, 'notes' => __('repairs.papers.kept', ['n' => $row->serial], 'bn'),
            'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'description' => __('repairs.papers.kept_line', [], 'bn')]]], $userId));
    }

    /** Sets the money of the ticket against its bill: money set against a bill that does not stand, or for more than is owed on it, is free again; then free money pays what is open. */
    public static function settle(T $ticket): void
    {
        $bills = $ticket->bills()->get();
        $sale = Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($bills->firstWhere('state', RepairBill::OPEN)?->voucher_id);
        $mine = $bills->pluck('voucher_id')->filter()->map(strval(...))->all();
        $open = $sale === null ? [] : self::openOf((string) $ticket->business_id, (string) $ticket->party_id, [$sale]);

        foreach (self::own([(string) $ticket->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['repair_done'])) {
                    // Given back or kept: RepairKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // A bill of this ticket that does not stand; one of something else (common page) is left alone.
                    $sum = in_array($id, $mine, true) ? 0 : $sum;
                } elseif ($open[$id] < 0) {
                    $less = min($sum, -$open[$id]);
                    [$sum, $open[$id]] = [$sum - $less, $open[$id] + $less];
                }

                $sum > 0 && $rows[] = ['amount_paisa' => $sum] + $a;
                $free -= $sum;
            }

            if ($sale !== null && ($take = min($free, max(0, $open[(string) $sale->getKey()]))) > 0) {
                $rows[] = ['voucher_id' => (string) $sale->getKey(), 'number' => (string) $sale->number, 'amount_paisa' => $take];
                $open[(string) $sale->getKey()] -= $take;
            }

            if ($rows != array_values((array) ($meta['allocations'] ?? []))) {
                $paid->forceFill(['meta' => ['allocations' => $rows] + $meta])->save();
            }
        }
    }

    // ------------------------------------------------------------- reading

    /** @return array{total: int, paid: int, due: int, free: int, over: int, billed: bool} paisa, see figuresOf() */
    public static function figures(T $ticket): array
    {
        return self::figuresOf(Business::query()->findOrFail($ticket->business_id), [$ticket])[(string) $ticket->getKey()];
    }

    /**
     * All, paid and left of tickets, with a fixed number of queries. total = the bill (less returns), or before that the price that was
     * told (nothing for one that could not be repaired); paid = money set against the bill and money that waits; free = money that is set against nothing; over = more than all.
     *
     * @param  iterable<T>  $tickets
     * @return array<string, array{total: int, paid: int, due: int, free: int, over: int, billed: bool}>
     */
    public static function figuresOf(Business $business, iterable $tickets): array
    {
        $tickets = collect($tickets)->keyBy(fn (T $t) => (string) $t->getKey());

        if ($tickets->isEmpty()) {
            return [];
        }

        $ids = $tickets->keys()->all();
        $bills = RepairBill::query()->withoutGlobalScope('business')->whereIn('ticket_id', $ids)->where('state', RepairBill::OPEN)->get()->keyBy('ticket_id');
        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $bills->pluck('voucher_id')->filter()->all())->where('status', Voucher::POSTED)->get();
        $open = self::openOf((string) $business->getKey(), $tickets->pluck('party_id')->unique()->values()->all(), $sales, $worth);
        $free = self::own($ids)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('repair_ticket_id'))->map(fn (Collection $all) => $all->sum(fn (Voucher $v) => self::freeOf($v)));
        $out = [];

        foreach ($tickets as $id => $ticket) {
            $bill = $bills->get($id);
            $total = match (true) {
                $bill !== null => $worth[(string) $bill->voucher_id] ?? 0,
                ! $ticket->isOpen(), $ticket->failed() => 0,
                default => (int) $ticket->price_paisa,
            };
            $waits = (int) ($free[$id] ?? 0);
            $paid = ($bill === null ? 0 : $total - ($open[(string) $bill->voucher_id] ?? 0)) + $waits;
            $out[(string) $id] = ['total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid), 'free' => $waits, 'over' => max(0, $paid - $total), 'billed' => $bill !== null];
        }

        return $out;
    }

    /**
     * What the bill will come to with what stands on the page of handing back, VAT with it, without writing anything.
     *
     * @return array{work: int, rates: array<string, int|null>, parts: int, total: int, vat: int}
     */
    public static function proposal(T $ticket): array
    {
        $business = Business::query()->findOrFail($ticket->business_id);
        $rates = $parts = [];

        foreach ($ticket->failed() ? [] : $ticket->parts()->with('item')->get() as $part) {
            $rates[(string) $part->getKey()] = $rate = self::rateOf($ticket, $part);
            $parts[] = Num::mulDiv(Num::parse((string) $part->qty, Num::QTY), (int) $rate, 1000);
        }

        // What was told is for everything: the work is what the parts leave of it.
        $work = $ticket->failed() ? 0 : max(0, (int) $ticket->price_paisa - array_sum($parts));
        $rows = self::rows($business, $ticket, ['work_paisa' => $work, 'rates' => array_map(intval(...), $rates)], false);
        $sums = $rows === [] ? ['total' => 0, 'vat' => 0] : SaleBuilder::build($business, self::sale($ticket, $rows, []))['totals'];

        return ['work' => $work, 'rates' => $rates, 'parts' => array_sum($parts), 'total' => (int) $sums['total'], 'vat' => (int) $sums['vat']];
    }

    /** Money papers of the ticket for its page, the newest last. @return Collection<int, Voucher> */
    public static function papers(T $ticket): Collection
    {
        return self::own([(string) $ticket->getKey()], false)->get()
            ->concat(Voucher::query()->withoutGlobalScope('business')->where('business_id', $ticket->business_id)->where('party_id', $ticket->party_id)->where('voucher_type', 'advance_back')->whereRaw("meta->>'repair_ticket_id' = ?", [(string) $ticket->getKey()])->get())->sortBy('created_at')->values();
    }

    /** Collections of these tickets. @param list<string> $ids @return Builder<Voucher> */
    public static function own(array $ids, bool $standing = true): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereRaw("meta->>'repair_ticket_id' IS NOT NULL")->whereRaw("meta->>'repair_ticket_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    /** What of a collection is set against nothing. */
    public static function freeOf(Voucher $paid): int
    {
        return max(0, (int) $paid->total_paisa - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    // -------------------------------------------------------------- inside

    private static function collect(T $row, int $paisa, ?string $accountId, string $key, string $userId): Voucher
    {
        $business = Business::query()->findOrFail($row->business_id);

        return SalesService::createCollection($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => Tickets::today(), 'notes' => __('repairs.papers.money', ['n' => $row->serial], 'bn'), 'allocate' => false,
            'payments' => [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
            'meta' => ['repair_ticket_id' => (string) $row->getKey(), 'repair_ticket_number' => (string) $row->serial, 'repair_form_key' => $key],
        ], $userId);
    }

    /** The price of one of a part: what was written with it, nothing within the warranty of the repair, or that of the list. */
    private static function rateOf(T $ticket, RepairPart $part): ?int
    {
        return $part->rate_paisa ?? ($ticket->free ? 0 : ($part->item?->sell_price === null ? null : Money::toPaisa(SaleBuilder::taka($part->item->sell_price))));
    }

    /**
     * The lines of the bill; none when there is nothing to pay and nothing leaves the stock.
     *
     * @return list<array<string, mixed>>
     *
     * @throws RepairException part_rate
     */
    private static function rows(Business $business, T $ticket, array $data, bool $keep): array
    {
        $rows = [];
        $work = max(0, (int) ($data['work_paisa'] ?? 0));
        $work > 0 && $rows[] = self::service($business, $ticket->failed() ? 'look' : 'work', '1', $work, null);

        foreach ($ticket->failed() ? [] : $ticket->parts()->with('item')->get() as $part) {
            $rate = ($data['rates'] ?? [])[(string) $part->getKey()] ?? self::rateOf($ticket, $part) ?? throw new RepairException('part_rate', ['name' => $part->name], 'rates.'.$part->getKey());
            $keep && $part->rate_paisa !== $rate && $part->forceFill(['rate_paisa' => $rate])->save();

            if ($part->item !== null) {
                $rows[] = ['item_id' => (string) $part->item_id, 'unit_id' => (string) $part->item->base_unit_id, 'qty' => (string) $part->qty, 'rate' => Money::toTaka($rate), 'stock_location_id' => SalesForms::defaultStore($business)];
            } elseif ($rate > 0) {
                $rows[] = self::service($business, 'part', (string) $part->qty, $rate, $part->name);
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private static function service(Business $business, string $which, string $qty, int $paisa, ?string $name): array
    {
        $item = RepairItems::get($business, $which);

        return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => $qty, 'rate' => Money::toTaka($paisa), 'line_name' => $name ?? (string) $item->name];
    }

    /** @param list<array<string, mixed>> $rows @return array<string, mixed> as SalesService::createSale() takes it */
    private static function sale(T $row, array $rows, array $data): array
    {
        return [
            'party_id' => (string) $row->party_id, 'voucher_date' => Tickets::today(), 'notes' => __('repairs.papers.bill', ['n' => $row->serial], 'bn'), 'items' => $rows,
            'bill_discount_type' => ($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', 'bill_discount_value' => filled($data['discount_value'] ?? null) && (float) $data['discount_value'] > 0 ? (string) $data['discount_value'] : null,
            'extra_meta' => ['repair_ticket_id' => (string) $row->getKey(), 'repair_ticket_number' => (string) $row->serial],
        ];
    }

    /** @param \Closure(Business, T): Voucher $paper */
    private static function spend(T $ticket, int $paisa, string $how, \Closure $paper): void
    {
        DB::transaction(function () use ($ticket, $paisa, $how, $paper) {
            $row = Tickets::lock($ticket);
            self::settle($row);
            $over = self::figures($row)['over'];

            // While it is open the money waits for the bill.
            if ($over <= 0 || $row->isOpen()) {
                throw new RepairException('nothing_left', [], 'back');
            }
            if ($paisa <= 0 || $paisa > $over) {
                throw new RepairException('back_over', ['left' => Money::show($over)], 'back');
            }

            $voucher = $paper(Business::query()->findOrFail($row->business_id), $row);
            $left = $paisa;

            foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
                $take = min($left, self::freeOf($paid));

                if ($take > 0) {
                    $meta = (array) $paid->meta;
                    $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'repair_done' => $how]];
                    $paid->forceFill(['meta' => $meta])->save();
                    $left -= $take;
                }
            }

            Audit::record('commerce.phone_shop.repair.'.$how, $row->operation, summary: __('repairs.audit.'.$how, ['code' => $row->code(), 'sum' => Money::toTaka($paisa)], 'bn'), business: $row->business_id);
        });
    }

    /**
     * What is owed on each of these sales now; below zero = more was set against it than it comes to (goods came back).
     *
     * @param  string|list<string>  $partyIds
     * @param  iterable<Voucher>  $sales
     * @param  array<string, int>|null  $worth  the sale less what came back
     * @return array<string, int>
     */
    private static function openOf(string $businessId, string|array $partyIds, iterable $sales, ?array &$worth = null): array
    {
        $worth = $open = [];

        foreach ($sales as $sale) {
            $worth[(string) $sale->getKey()] = (int) $sale->total_paisa;
            $open[(string) $sale->getKey()] = (int) $sale->total_paisa - (int) $sale->paid_paisa;
        }

        if ($open === []) {
            return [];
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', array_keys($open))->get(['id', 'ref_voucher_id', 'total_paisa', 'paid_paisa']) as $back) {
            $worth[(string) $back->ref_voucher_id] -= (int) $back->total_paisa;
            $open[(string) $back->ref_voucher_id] -= (int) $back->total_paisa - (int) $back->paid_paisa;
        }

        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('party_id', (array) $partyIds)->whereIn('voucher_type', SalesBook::CLOSERS)->where('status', Voucher::POSTED)->get(['id', 'meta']) as $paid) {
            foreach ((array) $paid->metaValue('allocations', []) as $a) {
                isset($open[$id = (string) ($a['voucher_id'] ?? '')]) && $open[$id] -= (int) ($a['amount_paisa'] ?? 0);
            }
        }

        return $open;
    }

    /** @throws RepairException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new RepairException('form');
    }
}
