<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\GearHires\Models\GearHireLine;
use App\Modules\GearHires\Support\Types\GearHireType;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.05 The money of things lent for rent.
 *
 *  - Rent that is taken ahead is an ordinary collection with gear_hire_id in
 *    its meta, never set against other sales: an advance until the bill, never
 *    an income.
 *  - A deposit is a voucher GE on 2140: owed back, never an income and never
 *    counted as paid. GF settles it whole: what the customer owes is taken
 *    from it, the rest goes back.
 *  - The bill is one ordinary sale of services when everything is settled; its
 *    income carries the operation of the hire. The money, then the deposit,
 *    is set against it (meta allocations of KA and GF).
 *  - Called off: what is kept is an income (4090) with the operation, what
 *    goes back is a voucher KF, a deposit goes back whole.
 *  - Nothing is kept here that the vouchers know: figures() reads them.
 *  - Locks: Hires::lock first, then the vouchers.
 *
 * Pattern EventMoney\Support\EventMoney. Added by hand (batch 41).
 */
final class HireMoney
{
    /** Heading of money that was kept when a hire was called off. */
    public const KEPT = '4090';

    // -------------------------------------------------------------- writing

    /**
     * Rent: before it goes out, meanwhile, or after the bill. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws EventException amount, over_left, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(GearHire $hire, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($hire, $data, $userId) {
            $row = Hires::lock($hire);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'gear_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }

            $row->state === GearHire::CANCELLED && throw new EventException('gear_hires.cancelled', [], 'paid');
            $paisa = self::paisa($data, 'paid');
            $due = self::figures($row)['due'];
            $paisa > $due && throw new EventException('gear_hires.over_left', ['left' => Money::show($due)], 'paid');
            $business = Business::query()->findOrFail($row->business_id);
            $voucher = SalesService::createCollection($business, [
                'party_id' => (string) $row->party_id, 'voucher_date' => GearSettings::today(), 'notes' => (string) __('gear_hires.papers.money', ['code' => $row->code()], 'bn'), 'allocate' => false,
                'payments' => [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
                'meta' => ['gear_hire_id' => (string) $row->getKey(), 'gear_hire_number' => $row->code(), 'gear_form_key' => $key],
            ], $userId);
            self::settle($row);

            return $voucher;
        });
    }

    /**
     * A deposit that is given back when the things are. The same form again gives the first paper.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws EventException amount, state
     */
    public static function takeDeposit(GearHire $hire, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($hire, $data, $userId) {
            $row = Hires::lock($hire);
            $key = self::key($data);
            $before = Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('voucher_type', 'gear_deposit')->where('operation_id', $row->operation_id)->where('client_uuid', $key)->first();

            if ($before !== null) {
                return $before;
            }

            $row->isOpen() || throw new EventException('gear_hires.state', ['state' => $row->stateLabel()], 'deposit');
            $paisa = self::paisa($data, 'deposit');
            $business = Business::query()->findOrFail($row->business_id);
            SystemAccounts::ensure($business, GearHireType::DEPOSIT);

            return Vouchers::create($business, 'gear_deposit', self::header($row, 'deposit') + ['client_uuid' => $key], self::money($business, $paisa, $data['account_id'] ?? null), $userId);
        });
    }

    /**
     * Everything is back and settled: one sale, the money is set against it, then the deposit: what is still owed is taken from it, the rest goes back. Twice pressed = once.
     *
     * @param  array<string, mixed>  $data  form_key, billed_on (day, empty = today), amount (taka or empty: rent paid now), account_id, override_reason; seen (paisa the page showed as total and deposit, joined with "-")
     *
     * @throws EventException state, still_out, damage_waits, bill_day, seen|\App\Modules\Sales\Support\SalesException
     */
    public static function bill(GearHire $hire, array $data, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $data, $userId) {
            $row = Hires::lock($hire);

            if ($row->state === GearHire::BACK) {
                return $hire->setRawAttributes($row->getAttributes(), true);
            }

            $row->state === GearHire::OUT || throw new EventException('gear_hires.state', ['state' => $row->stateLabel()]);
            $row->isSettled() || throw new EventException('gear_hires.still_out');
            $waits = $row->lines->first(fn (GearHireLine $l) => $l->gone() > 0 && $l->damage_paisa === null);
            $waits === null || throw new EventException('gear_hires.damage_waits', ['name' => $waits->name], 'damages.'.$waits->getKey());
            $today = GearSettings::today();
            $day = filled($data['billed_on'] ?? null) ? (string) $data['billed_on'] : $today;
            $day >= $row->gone_on->toDateString() && $day <= $today || throw new EventException('gear_hires.bill_day', [], 'billed_on');
            $money = self::figures($row);
            // Somebody else changed it since the page was opened: nobody is given back another sum than was shown.
            isset($data['seen']) && (string) $data['seen'] !== self::seen($money) && throw new EventException('gear_hires.seen');
            $business = Business::query()->findOrFail($row->business_id);
            // Money first, so that the credit limit sees what is really owed.
            filled($data['amount'] ?? null) && Money::toPaisa((string) $data['amount']) > 0 && self::take($row, $data, $userId);
            $voucher = self::sell($business, $row, $day, $money['deposit'], $data['override_reason'] ?? null, $userId);
            Hires::move($row, GearHire::BACK, null, ['voucher_id' => $voucher?->getKey(), 'billed_on' => $day]);
            self::settle($row);
            self::returnDeposit($business, $row, $data['account_id'] ?? null, $userId);
            Audit::record('service.events.hire.billed', $row->operation, summary: (string) __('gear_hires.audit.billed', ['code' => $row->code()], 'bn'), business: $business);

            return $hire->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /** What a deposit and a total looked like on the page. @param array<string, int> $money figures() */
    public static function seen(array $money): string
    {
        return $money['total'].'-'.$money['paid'].'-'.$money['deposit'];
    }

    /** A deposit that still stands after the bill, or after calling off (its paper was taken back): taken for what is owed, the rest given back. @throws EventException state, no_deposit */
    public static function settleDeposit(GearHire $hire, ?string $accountId, string $userId): void
    {
        DB::transaction(function () use ($hire, $accountId, $userId) {
            $row = Hires::lock($hire);
            in_array($row->state, [GearHire::BACK, GearHire::CANCELLED], true) || throw new EventException('gear_hires.state', ['state' => $row->stateLabel()]);
            self::settle($row);
            self::returnDeposit(Business::query()->findOrFail($row->business_id), $row, $accountId, $userId) || throw new EventException('gear_hires.no_deposit');
        });
    }

    /** The bill was written by mistake: it goes, and with it what was done with the deposit; the hire is out again with everything back. @throws EventException state, reason|\App\Modules\Sales\Support\SalesException */
    public static function undoBill(GearHire $hire, string $reason, string $userId): void
    {
        DB::transaction(function () use ($hire, $reason, $userId) {
            $row = Hires::lock($hire);
            $row->state === GearHire::BACK || throw new EventException('gear_hires.state', ['state' => $row->stateLabel()], 'reason');
            mb_strlen(trim($reason)) >= 3 || throw new EventException('gear_hires.reason', [], 'reason');
            // With a sale HireKeeper does the rest, as it does from any other page.
            $row->bill?->status === Voucher::POSTED ? SalesService::reverseSale($row->bill, mb_substr(__('gear_hires.papers.unbilled', ['code' => $row->code()], 'bn').': '.trim($reason), 0, 250), $userId) : self::unbilled($row, $userId, trim($reason));
            $hire->setRawAttributes(GearHire::query()->withoutGlobalScope('business')->findOrFail($row->getKey())->getAttributes(), true)->setRelations([]);
        });
    }

    /** The bill does not stand any more: out again, and the deposit is held again. Called by undoBill() and HireKeeper, inside a transaction. */
    public static function unbilled(GearHire $hire, ?string $userId, ?string $reason = null): void
    {
        $row = Hires::lock($hire);

        if ($row->state === GearHire::BACK) {
            $words = $reason ?? (string) __('gear_hires.papers.unbilled', ['code' => $row->code()], 'bn');
            Hires::move($row, GearHire::OUT, $words, ['voucher_id' => null, 'billed_on' => null]);

            foreach (self::papersOf($row, 'gear_deposit_back')->where('status', Voucher::POSTED)->get() as $back) {
                Vouchers::reverse($back, mb_substr($words, 0, 250), $userId);
            }

            Audit::record('service.events.hire.unbilled', $row->operation, summary: (string) __('gear_hires.audit.unbilled', ['code' => $row->code()], 'bn'), business: $row->business_id);
        }

        self::settle($row);
    }

    /**
     * Called off before it goes out: the things are free at once, a deposit goes back whole; of the rent what stays and what goes back is said here, the rest stands for the customer.
     *
     * @param  array<string, mixed>  $data  form_key, reason, keep_paisa, back_paisa, account_id
     *
     * @throws EventException state, reason, keep_over
     */
    public static function callOff(GearHire $hire, array $data, string $userId): GearHire
    {
        return DB::transaction(function () use ($hire, $data, $userId) {
            $row = Hires::lock($hire);

            if ($row->state === GearHire::CANCELLED) {
                return $hire->setRawAttributes($row->getAttributes(), true);
            }

            $row->state === GearHire::PROMISED || throw new EventException('gear_hires.state', ['state' => $row->stateLabel()], 'reason');
            $reason = trim((string) ($data['reason'] ?? ''));
            mb_strlen($reason) >= 3 || throw new EventException('gear_hires.reason', [], 'reason');
            $paid = self::figures($row)['paid'];
            [$keep, $back] = [max(0, (int) ($data['keep_paisa'] ?? 0)), max(0, (int) ($data['back_paisa'] ?? 0))];
            $keep + $back <= $paid || throw new EventException('gear_hires.keep_over', ['paid' => Money::show($paid)], 'keep');
            $business = Business::query()->findOrFail($row->business_id);
            $keep > 0 && self::spend($row, $keep, 'kept', $userId);
            $back > 0 && self::spend($row, $back, 'given_back', $userId, $data['account_id'] ?? null);
            Hires::move($row, GearHire::CANCELLED, mb_substr($reason, 0, 200), ['cancel_reason' => mb_substr($reason, 0, 200), 'cancelled_at' => now()]);
            self::returnDeposit($business, $row, $data['account_id'] ?? null, $userId);
            Audit::record('service.events.hire.cancelled', $row->operation, summary: (string) __('gear_hires.audit.cancelled', ['code' => $row->code()], 'bn'), meta: ['reason' => $reason], business: $business);

            return $hire->setRawAttributes($row->getAttributes(), true)->setRelations([]);
        });
    }

    /**
     * Money that is over (called off, or it cost less than was paid) goes back to the customer, or stays as an income.
     *
     * @throws EventException form, nothing_left, back_over
     */
    public static function settleOver(GearHire $hire, int $paisa, bool $keep, ?string $accountId, string $userId, string $formKey): void
    {
        DB::transaction(function () use ($hire, $paisa, $keep, $accountId, $userId, $formKey) {
            $row = Hires::lock($hire);
            Str::isUuid($formKey) || throw new EventException('event_bookings.form');

            // The same form a second time: it is done already.
            if (self::own([(string) $row->getKey()])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['gear_key' => strtolower($formKey)]])])->exists()) {
                return;
            }

            self::settle($row);
            $over = self::figures($row)['over'];
            $over > 0 || throw new EventException('gear_hires.nothing_left', [], 'back');
            $paisa > 0 && $paisa <= $over || throw new EventException('gear_hires.back_over', ['left' => Money::show($over)], 'back');
            self::spend($row, $paisa, $keep ? 'kept' : 'given_back', $userId, $accountId, strtolower($formKey));
        });
    }

    /** Sets the money of the hire against its bill: what is set against a bill that does not stand, or for more than is owed on it, is free again; then free money pays what is open. */
    public static function settle(GearHire $hire): void
    {
        $sale = $hire->voucher_id === null ? null : Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($hire->voucher_id);
        $sales = $sale === null ? [] : [$sale];
        $open = self::openOf((string) $hire->business_id, (string) $hire->party_id, $sales);

        foreach (self::own([(string) $hire->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = self::worthOf($paid);

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['gear_done'])) {
                    // Given back or kept: HireKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // Money that a person set against another sale on a common page is left alone.
                    $sum = Voucher::query()->withoutGlobalScope('business')->whereKey($id)->where('status', Voucher::POSTED)->exists() ? $sum : 0;
                } elseif ($open[$id] < 0) {
                    $less = min($sum, -$open[$id]);
                    [$sum, $open[$id]] = [$sum - $less, $open[$id] + $less];
                }

                $sum > 0 && $rows[] = ['amount_paisa' => $sum] + $a;
                $free -= $sum;
            }

            foreach ($sales as $one) {
                $id = (string) $one->getKey();
                $take = min($free, max(0, $open[$id]));

                if ($take > 0) {
                    $rows[] = ['voucher_id' => $id, 'number' => (string) $one->number, 'amount_paisa' => $take];
                    [$free, $open[$id]] = [$free - $take, $open[$id] - $take];
                }
            }

            if ($rows != array_values((array) ($meta['allocations'] ?? []))) {
                $paid->forceFill(['meta' => ['allocations' => $rows] + $meta])->save();
            }
        }
    }

    // ------------------------------------------------------------- reading

    /** @return array<string, int> paisa, see figuresOf() */
    public static function figures(GearHire $hire): array
    {
        return self::figuresOf(Business::query()->findOrFail($hire->business_id), [$hire])[(string) $hire->getKey()];
    }

    /**
     * All, paid, left and the deposit of hires, with a fixed number of queries. total = the bill (less returns), or before it what was agreed with the VAT it will have; nothing for one that was called off.
     * taken = rent that came in; used = what was taken from the deposit; paid = what of both still counts for this hire; over = more than all; kept, back = what one that was called off left here, and what went back;
     * deposit = held now on 2140 (out of the ledger); never part of paid.
     *
     * @param  iterable<GearHire>  $hires
     * @return array<string, array{total: int, vat: int, billed: int, taken: int, used: int, paid: int, due: int, free: int, over: int, kept: int, back: int, deposit: int}>
     */
    public static function figuresOf(Business $business, iterable $hires): array
    {
        $hires = collect($hires)->keyBy(fn (GearHire $h) => (string) $h->getKey());

        if ($hires->isEmpty()) {
            return [];
        }

        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $hires->pluck('voucher_id')->filter()->values()->all())->where('status', Voucher::POSTED)->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $open = self::openOf((string) $business->getKey(), $hires->pluck('party_id')->unique()->values()->all(), $sales, $worth);
        $money = self::own($hires->keys()->all())->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('gear_hire_id'));
        $vat = self::vatToCome($business, $hires->filter(fn (GearHire $h) => $h->isOpen())->values());
        $held = self::held($business, $hires->keys()->all());
        $out = [];

        foreach ($hires as $id => $hire) {
            $mine = $money->get($id) ?? collect();
            $done = ['kept' => 0, 'given_back' => 0];

            foreach ($mine as $paid) {
                foreach ((array) $paid->metaValue('allocations', []) as $a) {
                    isset($done[$a['gear_done'] ?? '']) && $done[$a['gear_done']] += (int) ($a['amount_paisa'] ?? 0);
                }
            }

            $free = (int) $mine->sum(fn (Voucher $v) => self::freeOf($v));
            $sale = (string) $hire->voucher_id;
            $billed = $worth[$sale] ?? 0;
            $total = $hire->state === GearHire::BACK ? $billed : ($hire->isOpen() ? $hire->total_paisa + ($vat[$id]['more'] ?? 0) : 0);
            $paid = $billed - ($open[$sale] ?? 0) + $free;
            $out[(string) $id] = ['total' => $total, 'vat' => $hire->state === GearHire::BACK ? (int) ($sales->get($sale)?->metaValue('vat_total_paisa') ?? 0) : ($vat[$id]['vat'] ?? 0), 'billed' => $billed,
                'taken' => (int) $mine->where('voucher_type', 'collection')->sum('total_paisa'), 'used' => (int) $mine->where('voucher_type', 'gear_deposit_back')->sum(fn (Voucher $v) => self::worthOf($v)), 'paid' => $paid,
                'due' => max(0, $total - $paid), 'free' => $free, 'over' => max(0, $paid - $total), 'kept' => $done['kept'], 'back' => $done['given_back'], 'deposit' => $held[$id] ?? 0];
        }

        return $out;
    }

    /** Deposits held now, out of the ledger. @param list<string>|null $ids @return array<string, int> hire id => paisa, only those with something */
    public static function held(Business $business, ?array $ids = null): array
    {
        $account = SalesBook::accountId((string) $business->getKey(), GearHireType::DEPOSIT);

        return $account === null ? [] : DB::table('ledger_lines as l')->join('gear_hires as h', 'h.operation_id', '=', 'l.operation_id')->where('l.business_id', $business->getKey())->where('l.account_id', $account)->when($ids !== null, fn ($q) => $q->whereIn('h.id', $ids))
            ->groupBy('h.id')->havingRaw('sum(l.credit) <> sum(l.debit)')->selectRaw('h.id, sum(l.credit) - sum(l.debit) as held')->pluck('held', 'id')->map(fn ($v) => (int) $v)->all();
    }

    /** Papers of the hire for its page; those that do not stand too; the newest last. @return Collection<int, Voucher> */
    public static function papers(GearHire $hire): Collection
    {
        return collect(['collection', 'advance_back', 'sale', 'gear_deposit', 'gear_deposit_back'])->flatMap(fn (string $type) => self::papersOf($hire, $type)->get())
            ->concat(Voucher::query()->withoutGlobalScope('business')->where('business_id', $hire->business_id)->where('voucher_type', 'income')->where('operation_id', $hire->operation_id)->get())->sortBy('created_at')->values();
    }

    /** What pays for these hires: rent that came in, and what was taken from a deposit. @param list<string> $ids */
    public static function own(array $ids): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->whereIn('voucher_type', ['collection', 'gear_deposit_back'])->where('status', Voucher::POSTED)
            ->whereRaw("meta->>'gear_hire_id' IS NOT NULL")->whereRaw("meta->>'gear_hire_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    /**
     * The lines of the bill as they will be: rent of each thing, days late, carrying, broken and missing.
     *
     * @return list<array{kind: string, name: string, qty: int, rate: int, paisa: int}>
     */
    public static function billLines(GearHire $hire): array
    {
        $out = [];
        $say = fn (string $key, array $v = []) => mb_substr((string) __('gear_hires.lines.'.$key, $v, 'bn'), 0, 120);

        foreach ($hire->lines as $l) {
            $rate = $l->rate_paisa * ($l->rent_by === GearHireLine::DAY ? $hire->days : 1);
            $out[] = ['kind' => HireItems::RENT, 'name' => $l->rent_by === GearHireLine::DAY ? $say('days', ['name' => $l->name, 'n' => self::bangla($hire->days)]) : $say('whole', ['name' => $l->name]), 'qty' => $l->count(), 'rate' => $rate, 'paisa' => $l->paisa];
        }

        $out[] = ['kind' => HireItems::RENT, 'name' => $say('late'), 'qty' => 1, 'rate' => $hire->late_paisa, 'paisa' => $hire->late_paisa];
        $out[] = ['kind' => HireItems::CARRY, 'name' => $hire->carry_words ?? $say('carry'), 'qty' => 1, 'rate' => $hire->carry_paisa, 'paisa' => $hire->carry_paisa];

        foreach ($hire->lines as $l) {
            $out[] = ['kind' => HireItems::DAMAGE, 'name' => $say('damage', ['name' => $l->name, 'n' => self::bangla($l->gone())]), 'qty' => 1, 'rate' => (int) $l->damage_paisa, 'paisa' => (int) $l->damage_paisa];
        }

        return array_values(array_filter($out, fn (array $l) => $l['paisa'] > 0));
    }

    // -------------------------------------------------------------- inside

    /** The sale of a hire; null when there is nothing to pay. */
    private static function sell(Business $business, GearHire $row, string $day, int $deposit, ?string $overrideReason, string $userId): ?Voucher
    {
        if ($row->total_paisa <= 0) {
            return null;
        }

        $items = array_map(function (array $l) use ($business) {
            $item = HireItems::of($business, $l['kind']);

            return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $l['qty'], 'rate' => Money::toTaka($l['rate']), 'line_name' => $l['name']];
        }, self::billLines($row));

        [$voucher] = SalesService::createSale($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => $day, 'notes' => (string) __('gear_hires.papers.bill', ['code' => $row->code()], 'bn'), 'override_reason' => $overrideReason, 'items' => $items,
            'bill_discount_type' => 'amount', 'bill_discount_value' => $row->discount_paisa > 0 ? Money::toTaka($row->discount_paisa) : null, 'discount_by' => $row->discount_paisa > 0 ? self::agreedBy($business, $row, $userId) : null,
            // The deposit pays in the same moment.
            'settled_paisa' => $deposit,
            'job_operation_id' => (string) $row->operation_id, 'extra_meta' => ['gear_hire_id' => (string) $row->getKey(), 'gear_hire_number' => $row->code()],
        ], $userId);

        return $voucher;
    }

    /** Whoever agreed to the discount, while their limit still covers it; else who writes the bill. */
    private static function agreedBy(Business $business, GearHire $row, string $userId): string
    {
        $limit = $row->discount_by === null ? 0.0 : DiscountLimits::limitFor($business, (string) $row->discount_by);

        return $limit === null || DiscountLimits::within($row->discount_paisa, $row->goods_paisa + $row->late_paisa + $row->damage_paisa, $limit) ? (string) $row->discount_by : $userId;
    }

    /** The whole deposit is settled in one paper: for what is owed, and the rest in the hand of the customer. Inside a transaction that has the lock. @return bool whether there was one */
    private static function returnDeposit(Business $business, GearHire $row, ?string $accountId, string $userId): bool
    {
        $money = self::figures($row);

        if ($money['deposit'] <= 0) {
            return false;
        }

        $taken = min($money['deposit'], $money['due']);
        $cash = $money['deposit'] - $taken;
        $header = self::header($row, 'deposit_back');
        $header['meta'] += ['taken_paisa' => $taken, 'cash_paisa' => $cash];
        Vouchers::create($business, 'gear_deposit_back', $header, [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), GearHireType::DEPOSIT), 'amount_paisa' => $money['deposit']], ...($cash > 0 ? self::money($business, $cash, $accountId) : [])], $userId);
        self::settle($row);
        Audit::record('service.events.hire.deposit_back', $row->operation, summary: (string) __('gear_hires.audit.deposit_back', ['code' => $row->code()], 'bn'), business: $business);

        return true;
    }

    /** Free money of the hire is spent on a paper: kept (income 4090 that the customer "owes", no money moves) or given back (KF). Inside a transaction that has the lock. */
    private static function spend(GearHire $row, int $paisa, string $how, string $userId, ?string $accountId = null, ?string $formKey = null): void
    {
        $business = Business::query()->findOrFail($row->business_id);
        $id = (string) $business->getKey();

        if ($how === 'kept') {
            $voucher = CategoryVouchers::record($business, 'income', ['voucher_date' => GearSettings::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'notes' => (string) __('gear_hires.papers.kept', ['code' => $row->code()], 'bn'),
                'lines' => [['account_id' => SalesBook::accountId($id, self::KEPT), 'amount_paisa' => $paisa, 'operation_id' => (string) $row->operation_id, 'description' => (string) __('gear_hires.papers.kept_line', [], 'bn')]]], $userId);
        } else {
            $voucher = Vouchers::create($business, 'advance_back', ['voucher_date' => GearSettings::today(), 'party_id' => (string) $row->party_id, 'notes' => (string) __('gear_hires.papers.back', ['code' => $row->code()], 'bn'), 'meta' => ['gear_hire_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId($id, AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...self::money($business, $paisa, $accountId)], $userId);
        }

        $left = $paisa;

        foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
            $take = min($left, self::freeOf($paid));

            if ($take > 0) {
                $meta = (array) $paid->meta;
                $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'gear_done' => $how] + ($formKey === null ? [] : ['gear_key' => $formKey])];
                $paid->forceFill(['meta' => $meta])->save();
                $left -= $take;
            }
        }

        $left > 0 && throw new EventException('gear_hires.nothing_left', [], 'back');
        Audit::record('service.events.hire.'.$how, $row->operation, summary: (string) __('gear_hires.audit.'.$how, ['code' => $row->code()], 'bn'), business: $business);
    }

    /**
     * What is owed on each of these sales now; below zero = more was set against it than it comes to.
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

    /**
     * The VAT that the bill of an open hire will have, reckoned as the sale reckons it.
     *
     * @param  Collection<int, GearHire>  $hires
     * @return array<string, array{vat: int, more: int}> more = what comes on top of what was agreed
     */
    private static function vatToCome(Business $business, Collection $hires): array
    {
        if ($hires->isEmpty() || ! VatBook::enabled($business)) {
            return [];
        }

        $ids = HireItems::ids($business);
        $rates = VatBook::ratesFor($business, array_values($ids));
        $usual = VatBook::defaultRate($business);
        $inside = VatBook::inclusive($business);
        $lines = GearHireLine::query()->withoutGlobalScope('business')->whereIn('hire_id', $hires->map(fn (GearHire $h) => (string) $h->getKey())->all())->orderBy('position')->get()->groupBy('hire_id');
        $out = [];

        foreach ($hires as $hire) {
            // A copy, so that the lines of the caller stay as they are.
            $mine = self::billLines((clone $hire)->setRelation('lines', $lines->get((string) $hire->getKey()) ?? collect()));
            $net = array_column($mine, 'paisa');
            $sum = 0;

            foreach ($net === [] ? [] : SaleBuilder::spread(min(array_sum($net), $hire->discount_paisa), $net) as $i => $share) {
                $id = $ids[$mine[$i]['kind']] ?? null;
                $sum += VatBook::lineVatWith($id === null ? $usual : ($rates[$id] ?? null), $net[$i] - $share, $inside)['vat_paisa'];
            }

            $out[(string) $hire->getKey()] = ['vat' => $sum, 'more' => $inside ? 0 : $sum];
        }

        return $out;
    }

    /** What a paper brought to the account of the customer: all of a collection, of a settled deposit what was taken from it. */
    private static function worthOf(Voucher $paid): int
    {
        return $paid->voucher_type === 'collection' ? (int) $paid->total_paisa : (int) $paid->metaValue('taken_paisa', 0);
    }

    /** What of it is set against nothing. */
    private static function freeOf(Voucher $paid): int
    {
        return max(0, self::worthOf($paid) - (int) array_sum(array_map(fn ($a) => (int) ($a['amount_paisa'] ?? 0), (array) $paid->metaValue('allocations', []))));
    }

    /** @return Builder<Voucher> */
    private static function papersOf(GearHire $hire, string $type): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $hire->business_id)->where('voucher_type', $type)->whereRaw("meta->>'gear_hire_id' = ?", [(string) $hire->getKey()])->orderBy('created_at')->orderBy('id');
    }

    /** @return array<string, mixed> of a paper on the deposit */
    private static function header(GearHire $row, string $words): array
    {
        return ['voucher_date' => GearSettings::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->operation_id, 'notes' => (string) __('gear_hires.papers.'.$words, ['code' => $row->code()], 'bn'), 'meta' => ['gear_hire_id' => (string) $row->getKey(), 'gear_hire_number' => $row->code()]];
    }

    /** @return list<array<string, mixed>> the payment line, from cash when no account is said */
    private static function money(Business $business, int $paisa, ?string $accountId): array
    {
        return SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');
    }

    /** @throws EventException amount */
    private static function paisa(array $data, string $field): int
    {
        $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));

        return $paisa > 0 ? $paisa : throw new EventException('gear_hires.amount', [], $field);
    }

    /** Numbers in the books are Bangla, whoever writes. */
    private static function bangla(int $n): string
    {
        $now = app()->getLocale();

        try {
            app()->setLocale('bn');

            return Display::number($n);
        } finally {
            app()->setLocale($now);
        }
    }

    /** @throws EventException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new EventException('event_bookings.form');
    }
}
