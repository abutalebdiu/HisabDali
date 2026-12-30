<?php

namespace App\Modules\GarageBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\GarageWarranties\Support\Comebacks;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Stock\Support\Num;
use App\Modules\Vat\Support\VatBook;
use App\Modules\Vat\Support\VatLines;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.03 The money of a job card, and the only writer of garage_bills and
 * garage_bill_lines. The way of Repairs\Support\RepairMoney.
 *
 *  - The bill is one ordinary sale with the job as its operation: parts out of
 *    the stock (they leave it now), labour and parts from outside as services
 *    (GarageItems). A free line is on it with a price of 0. What each line
 *    came to after discount and without VAT stands in garage_bill_lines.
 *  - Money before the bill is an ordinary collection with garage_job_id in its
 *    meta, set against nothing: an advance, never income. settle() sets it
 *    against the bill.
 *  - Nothing is kept here that the vouchers know: figuresOf() reads them.
 *    GarageKeeper sets the job right when a paper is taken back elsewhere.
 *  - Locks: the job first (Jobs::lock), then its vouchers.
 *  - The bill is not the return of the vehicle: that is Jobs::deliver, in the
 *    same press or later.
 *
 * Added by hand (batch 47).
 */
final class JobMoney
{
    /** Heading of money that was kept when nothing was billed for it. */
    public const KEPT = '4090';

    // -------------------------------------------------------------- writing

    /**
     * Money for a job: an advance before the bill (any sum), or a payment of the bill (never more than is left). The same form again gives the first one.
     *
     * @param  array<string, mixed>  $data  form_key, amount (taka, a string), account_id
     *
     * @throws GarageBillException amount, over_left, cancelled|\App\Modules\Sales\Support\SalesException
     */
    public static function take(J $job, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = Jobs::lock($job);
            $key = self::key($data);

            if (($again = self::own([(string) $row->getKey()])->whereRaw("meta->>'garage_form_key' = ?", [$key])->first()) !== null) {
                return $again;
            }

            $paisa = Money::toPaisa((string) ($data['amount'] ?? '0'));
            $paisa > 0 || throw new GarageBillException('amount', [], 'paid');
            self::cancelled($row) && throw new GarageBillException('cancelled');
            $now = self::figures($row);

            if ($now['billed'] && $paisa > $now['due']) {
                throw new GarageBillException('over_left', ['left' => Money::show($now['due'])], 'paid');
            }

            $voucher = self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            self::settle($row);

            return $voucher;
        }, BooksLock::ATTEMPTS);
    }

    /**
     * The bill of a job that is ready.
     *
     * @param  array<string, mixed>  $data  form_key; lines (job line id => [rate_paisa, free, discount_type, discount_value]); discount_type, discount_value (whole bill); store (id, or that of the shop); amount (taka or empty), account_id;
     *                                      rest (back|later|keep); override_reason; yes_how, yes_by (the customer agrees to this sum now, Consents); deliver (bool), taken_by; warranty (GarageWarranties\Support\Cover::fromBill); reminder (GarageReminders)
     *
     * @throws GarageBillException not_ready, billed, rate, ask_yes, over_fee, form|\App\Modules\Sales\Support\SalesException
     */
    public static function bill(J $job, array $data, string $userId): GarageBill
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = Jobs::lock($job);
            $business = Business::query()->findOrFail($row->business_id);
            $key = self::key($data);

            if (($again = GarageBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) !== null) {
                return $again;
            }

            self::standing($row) !== null && throw new GarageBillException('billed');
            $row->step === J::READY || throw new GarageBillException('not_ready');
            $rows = self::rows($business, $row, $data);
            self::yes($business, $row, $rows, $data, $userId);
            $paisa = filled($data['amount'] ?? null) ? Money::toPaisa((string) $data['amount']) : 0;
            // Money first, so that the credit limit sees what is really owed.
            $paisa > 0 && self::collect($row, $paisa, $data['account_id'] ?? null, $key, $userId);
            $voucher = null;

            if (self::needsSale($rows)) {
                [$voucher] = SalesService::createSale($business, ['override_reason' => $data['override_reason'] ?? null] + self::sale($row, $rows, $data), $userId);
            }

            $bill = (new GarageBill)->forceFill(['business_id' => $business->getKey(), 'job_id' => $row->getKey(), 'voucher_id' => $voucher?->getKey(), 'state' => GarageBill::OPEN, 'given_on' => self::today(), 'form_key' => $key, 'created_by' => $userId]);
            $bill->save();
            self::keepLines($bill, $rows, $voucher);
            self::settle($row);
            $over = self::figures($row)['over'];

            if ($paisa > 0 && $over > 0) {
                throw new GarageBillException('over_left', ['left' => Money::show(max(0, $paisa - $over))], 'paid');
            }

            self::rest($row, (string) ($data['rest'] ?? 'later'), $data['account_id'] ?? null, $userId);
            Others::billed($bill, $data, $userId);
            Audit::record('service.garage.bill.made', $row->operation, summary: __('garage_bills.audit.made', ['code' => $row->code()], 'bn'), business: $business);

            if (! empty($data['deliver'])) {
                Jobs::deliver($row, self::today(), $userId, $data['taken_by'] ?? null);
            }

            $job->setRawAttributes(J::query()->withoutGlobalScope('business')->findOrFail($row->getKey())->getAttributes(), true);

            return $bill;
        }, BooksLock::ATTEMPTS);
    }

    /** The bill was wrong: it goes, the parts are in the stock again, the vehicle is here and ready again; money that was taken stays for the job. @throws GarageBillException reversed, reason|\App\Modules\Sales\Support\SalesException */
    public static function undo(GarageBill $bill, string $reason, string $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId) {
            $job = Jobs::lock($bill->job);
            $row = GarageBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());
            $row->stands() || throw new GarageBillException('reversed', [], 'reason');
            mb_strlen(trim($reason)) >= 3 || throw new GarageBillException('reason', [], 'reason');

            // With a sale GarageKeeper does the rest, as it does from any other page.
            if ($row->voucher === null) {
                Others::mayGo($row);
                self::undone($row, $userId);
            } else {
                SalesService::reverseSale($row->voucher, mb_substr(__('garage_bills.papers.undone', ['n' => (string) $job->serial], 'bn').': '.trim($reason), 0, 250), $userId);
            }

            Audit::record('service.garage.bill.undone', $job->operation, summary: __('garage_bills.audit.undone', ['code' => $job->code()], 'bn'), meta: ['reason' => trim($reason)], business: $job->business_id);
        }, BooksLock::ATTEMPTS);
    }

    /** The bill does not stand any more. Called by undo() and GarageKeeper. */
    public static function undone(GarageBill $bill, ?string $userId = null): void
    {
        $row = Jobs::lock($bill->job);
        $bill->forceFill(['state' => GarageBill::REVERSED, 'reversed_at' => now()])->save();
        Others::billGone($bill);

        if ($row->step === J::DELIVERED) {
            Jobs::undeliver($row, $userId ?? (string) ($bill->created_by ?? ''));
        }

        self::settle($row);
    }

    /** What is over of the money of a job: back to the customer, kept as an income, or it stays for him. */
    public static function rest(J $row, string $how, ?string $accountId, string $userId): void
    {
        if (! in_array($how, ['back', 'keep'], true)) {
            return;
        }

        self::settle($row);
        $over = self::spare(self::figures($row));

        if ($over > 0) {
            $how === 'keep' ? self::keep($row, $over, $userId) : self::giveBack($row, $over, $accountId, $userId);
        }
    }

    /** Back to the customer, before the bill too: Dr 1100 of the customer / Cr money. The same $key (of the form) again does nothing. @throws GarageBillException nothing_left, back_over */
    public static function giveBack(J $job, int $paisa, ?string $accountId, string $userId, ?string $key = null): void
    {
        self::spend($job, $paisa, 'given_back', $key, function (Business $business, J $row) use ($paisa, $accountId, $userId) {
            $lines = SaleBuilder::moneyLines($business, [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]], 'account_id');

            return Vouchers::create($business, 'advance_back', ['voucher_date' => self::today(), 'party_id' => (string) $row->party_id, 'notes' => __('garage_bills.papers.back', ['n' => (string) $row->serial], 'bn'), 'meta' => ['garage_job_id' => (string) $row->getKey()]],
                [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $business->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $paisa], ...$lines], $userId);
        });
    }

    /** Only by an own press: an advance that the garage keeps. @throws GarageBillException nothing_left, back_over */
    public static function keep(J $job, int $paisa, string $userId, ?string $key = null): void
    {
        // An income that the customer "owes": it takes the advance on the account, no money moves.
        self::spend($job, $paisa, 'kept', $key, fn (Business $business, J $row) => CategoryVouchers::record($business, 'income', ['voucher_date' => self::today(), 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->getKey(), 'notes' => __('garage_bills.papers.kept', ['n' => (string) $row->serial], 'bn'),
            'lines' => [['account_id' => SalesBook::accountId((string) $business->getKey(), self::KEPT), 'amount_paisa' => $paisa, 'description' => __('garage_bills.papers.kept_line', [], 'bn')]]], $userId));
    }

    /** Sets the money of the job against its bill: what is set against a bill that does not stand, or is more than is owed on it, is free again; then free money pays what is open. */
    public static function settle(J $job): void
    {
        $bills = GarageBill::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->get();
        $sale = Voucher::query()->withoutGlobalScope('business')->where('status', Voucher::POSTED)->find($bills->firstWhere('state', GarageBill::OPEN)?->voucher_id);
        $mine = $bills->pluck('voucher_id')->filter()->map(strval(...))->all();
        $open = $sale === null ? [] : RepairMoney::openOf((string) $job->business_id, (string) $job->party_id, [$sale]);

        foreach (self::own([(string) $job->getKey()])->lockForUpdate()->get() as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];
            $free = (int) $paid->total_paisa;

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $id = (string) ($a['voucher_id'] ?? '');
                $sum = (int) ($a['amount_paisa'] ?? 0);

                if (! empty($a['garage_done'])) {
                    // Given back or kept: GarageKeeper takes it out when that is undone.
                } elseif (! isset($open[$id])) {
                    // A bill of this job that does not stand; one of something else (common page) is left alone.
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
    public static function figures(J $job): array
    {
        return self::figuresOf(Business::query()->findOrFail($job->business_id), [$job])[(string) $job->getKey()];
    }

    /**
     * All, paid and left of jobs, with a fixed number of queries. total = the bill (less returns), or before that the sum of the lines
     * that stand, VAT with it; paid = money set against the bill and money that waits; free = money that is set against nothing; over = more than all
     * (before the bill it says only that more was given than stands on the card).
     *
     * @param  iterable<J>  $jobs
     * @return array<string, array{total: int, paid: int, due: int, free: int, over: int, billed: bool}>
     */
    public static function figuresOf(Business $business, iterable $jobs): array
    {
        $jobs = collect($jobs)->keyBy(fn (J $j) => (string) $j->getKey());

        if ($jobs->isEmpty()) {
            return [];
        }

        $ids = $jobs->keys()->all();
        $bills = GarageBill::query()->withoutGlobalScope('business')->whereIn('job_id', $ids)->where('state', GarageBill::OPEN)->get()->keyBy('job_id');
        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $bills->pluck('voucher_id')->filter()->all())->where('status', Voucher::POSTED)->get();
        $open = RepairMoney::openOf((string) $business->getKey(), $jobs->pluck('party_id')->unique()->values()->all(), $sales, $worth);
        $free = self::own($ids)->get()->groupBy(fn (Voucher $v) => (string) $v->metaValue('garage_job_id'))->map(fn (Collection $all) => $all->sum(fn (Voucher $v) => RepairMoney::freeOf($v)));
        // Work under warranty costs nothing, before the bill as on it (batch 51).
        $gift = Comebacks::freeOfMany($jobs->except($bills->keys()->all()));
        $stands = DB::table('garage_job_lines')->whereIn('job_id', array_values(array_diff($ids, $bills->keys()->all())))->where('state', GarageJobLine::STANDS)->whereNotIn('id', $gift)->whereNotNull('price_paisa')->groupBy('job_id')->selectRaw('job_id, sum(round(qty * price_paisa)) as paisa')->pluck('paisa', 'job_id');
        // Before the bill the VAT that comes on top is in it too, as on the card (batch 51).
        $added = VatBook::enabled($business) && ! VatBook::inclusive($business) && $stands->isNotEmpty() ? Lines::vat($business, Lines::ofMany($stands->keys()->all()), $gift) : [];
        $out = [];

        foreach ($jobs as $id => $job) {
            $bill = $bills->get($id);
            $total = match (true) {
                $bill !== null => $worth[(string) $bill->voucher_id] ?? 0,
                self::cancelled($job) => 0,
                default => (int) ($stands[$id] ?? 0) + ($added[$id]['added'] ?? 0),
            };
            $waits = (int) ($free[$id] ?? 0);
            $paid = ($bill === null ? 0 : $total - ($open[(string) $bill->voucher_id] ?? 0)) + $waits;
            $out[(string) $id] = ['total' => $total, 'paid' => $paid, 'due' => max(0, $total - $paid), 'free' => $waits, 'over' => max(0, $paid - $total), 'billed' => $bill !== null];
        }

        return $out;
    }

    /** What may go back to the customer now: before the bill all that waits, after it what is over. @param array{over: int, free: int, billed: bool} $figures */
    public static function spare(array $figures): int
    {
        return $figures['billed'] ? $figures['over'] : $figures['free'];
    }

    /** The bill that stands. */
    public static function standing(J $job): ?GarageBill
    {
        return GarageBill::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->where('state', GarageBill::OPEN)->first();
    }

    /**
     * What the bill will come to, VAT with it, without writing anything (খসড়া বিল).
     *
     * @param  array<string, mixed>  $data  as bill()
     * @return array{rows: list<array<string, mixed>>, subtotal: int, discount: int, vat: int, total: int, missing: int} rows: line (GarageJobLine), rate (paisa or null), free, amount
     */
    public static function draft(J $job, array $data = []): array
    {
        $business = Business::query()->findOrFail($job->business_id);
        $rows = self::rows($business, $job, $data, false);
        $sums = ['subtotal' => 0, 'discount' => 0, 'vat' => 0, 'total' => 0];

        if (self::needsSale($rows)) {
            $sums = SaleBuilder::build($business, self::sale($job, $rows, $data))['totals'] + $sums;
        }

        return ['rows' => array_map(fn (array $r) => ['line' => $r['_line'], 'rate' => $r['_rate'], 'free' => $r['_free'], 'amount' => Num::mulDiv(Num::parse((string) $r['qty'], Num::QTY), (int) $r['_rate'], 1000)], $rows),
            'subtotal' => (int) $sums['subtotal'], 'discount' => (int) $sums['discount'], 'vat' => (int) $sums['vat'], 'total' => (int) $sums['total'], 'missing' => count(array_filter($rows, fn (array $r) => $r['_rate'] === null))];
    }

    /** Lines of a job that go on a bill. @return Collection<int, GarageJobLine> */
    public static function lines(J $job): Collection
    {
        return GarageJobLine::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->where('state', GarageJobLine::STANDS)->whereIn('kind', [GarageBillLine::LABOUR, GarageBillLine::PART, GarageBillLine::OUTSIDE])->with('item.baseUnit')
            ->orderByRaw("array_position(array['labour','part','outside']::text[], kind::text)")->orderBy('position')->orderBy('id')->get();
    }

    /** Money papers of the job for its page, the newest last. @return Collection<int, Voucher> */
    public static function papers(J $job): Collection
    {
        return self::own([(string) $job->getKey()], false)->get()
            ->concat(Voucher::query()->withoutGlobalScope('business')->where('business_id', $job->business_id)->where('party_id', $job->party_id)->where('voucher_type', 'advance_back')->whereRaw("meta->>'garage_job_id' = ?", [(string) $job->getKey()])->get())->sortBy('created_at')->values();
    }

    /** Collections of these jobs. @param list<string> $ids @return Builder<Voucher> */
    public static function own(array $ids, bool $standing = true): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'collection')->when($standing, fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereRaw("meta->>'garage_job_id' IS NOT NULL")->whereRaw("meta->>'garage_job_id' = ANY(?)", ['{'.implode(',', $ids).'}'])->orderBy('created_at')->orderBy('id');
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // -------------------------------------------------------------- inside

    private static function cancelled(J $job): bool
    {
        return $job->step === J::CANCELLED;
    }

    private static function collect(J $row, int $paisa, ?string $accountId, string $key, string $userId): Voucher
    {
        $business = Business::query()->findOrFail($row->business_id);

        return SalesService::createCollection($business, [
            'party_id' => (string) $row->party_id, 'voucher_date' => self::today(), 'notes' => __('garage_bills.papers.money', ['n' => (string) $row->serial], 'bn'), 'allocate' => false,
            'payments' => [['account_id' => $accountId ?: SalesBook::cashAccountId($business), 'amount' => Money::toTaka($paisa)]],
            'meta' => ['garage_job_id' => (string) $row->getKey(), 'garage_job_number' => (string) $row->serial, 'garage_form_key' => $key],
        ], $userId);
    }

    /**
     * The lines of the job as the sale takes them, with _line, _rate and _free for us.
     *
     * @return list<array<string, mixed>>
     *
     * @throws GarageBillException rate
     */
    private static function rows(Business $business, J $job, array $data, bool $strict = true): array
    {
        $given = (array) ($data['lines'] ?? []);
        $free = Others::freeLines($job);
        $rows = [];

        foreach (self::lines($job) as $line) {
            $id = (string) $line->getKey();
            $mine = (array) ($given[$id] ?? []);
            $isFree = array_key_exists('free', $mine) ? (bool) $mine['free'] : in_array($id, $free, true);
            $rate = $isFree ? 0 : (isset($mine['rate_paisa']) ? max(0, (int) $mine['rate_paisa']) : self::rateOf($line));

            if ($rate === null && $strict) {
                throw new GarageBillException('rate', ['name' => $line->name], 'rates.'.$id);
            }

            $part = $line->kind === GarageBillLine::PART && $line->item !== null;
            $item = $part ? $line->item : GarageItems::get($business, $line->kind === GarageBillLine::LABOUR ? 'labour' : 'outside');
            $rows[] = [
                'item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $line->qty, 'rate' => Money::toTaka((int) $rate),
                'line_name' => self::lineName($line, $isFree), '_line' => $line, '_rate' => $rate, '_free' => $isFree, '_stock' => $part && $line->item->track_stock,
            ] + ($part ? ['stock_location_id' => ($data['store'] ?? null) ?: SalesForms::defaultStore($business)] : [])
              + (! $isFree && filled($mine['discount_value'] ?? null) && (float) $mine['discount_value'] > 0 ? ['discount_type' => ($mine['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', 'discount_value' => (string) $mine['discount_value']] : []);
        }

        return $rows;
    }

    /** What is written on the memo. */
    private static function lineName(GarageJobLine $line, bool $free): string
    {
        $name = $line->kind === GarageBillLine::OUTSIDE ? (string) __('garage_bills.papers.outside', ['name' => $line->name], 'bn') : (string) $line->name;

        return $free ? (string) __('garage_bills.papers.free', ['name' => $name], 'bn') : $name;
    }

    /** What was written on the card, or for a part of the stock the price of the list. */
    private static function rateOf(GarageJobLine $line): ?int
    {
        return $line->price_paisa ?? ($line->kind !== GarageBillLine::PART || $line->item?->sell_price === null ? null : Money::toPaisa(SaleBuilder::taka($line->item->sell_price)));
    }

    /** A sale is written when something is to pay or something leaves the stock. @param list<array<string, mixed>> $rows */
    private static function needsSale(array $rows): bool
    {
        return array_filter($rows, fn (array $r) => $r['_stock'] || (int) $r['_rate'] > 0) !== [];
    }

    /** The rule of the garage: a bill above what the customer agreed to asks him first; said on the same form it is kept with the job. @throws GarageBillException ask_yes */
    private static function yes(Business $business, J $job, array $rows, array $data, string $userId): void
    {
        $sums = self::needsSale($rows) ? SaleBuilder::build($business, self::sale($job, $rows, $data))['totals'] : ['subtotal' => 0, 'discount' => 0, 'total' => 0];
        // What he agreed to is what he pays, VAT with it; a yes of before batch 51 was for the sum without it (Consents).
        [$sum, $pays] = [$sums['subtotal'] - $sums['discount'], (int) $sums['total']];

        // He did not want the work: nothing above the fee for looking that was said then.
        if ($job->refused() && $sum > ($fee = Lines::estimate($job)) && (int) Settings::of($business)['ask_yes'] === 1) {
            throw new GarageBillException('over_fee', ['sum' => Money::show($fee)], 'rates.'.$rows[0]['_line']->getKey());
        }

        if ($sum <= 0 || ! Consents::missing($job, ['pays' => $pays, 'sum' => $sum], $business)) {
            return;
        }

        filled($data['yes_how'] ?? null) || throw new GarageBillException('ask_yes', ['sum' => Money::show($pays)], 'yes_how');
        Consents::give($job, ['agreed_paisa' => $pays, 'how' => $data['yes_how'], 'said_by' => $data['yes_by'] ?? null], $userId);
    }

    /** What each line came to: read off the sale, line by line. */
    private static function keepLines(GarageBill $bill, array $rows, ?Voucher $voucher): void
    {
        $sold = $voucher === null ? collect() : VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $voucher->getKey())->where('line_kind', VoucherLine::ITEM)->orderBy('line_no')->get()->values();

        foreach ($rows as $i => $row) {
            $line = $sold->get($i);
            (new GarageBillLine)->forceFill([
                'business_id' => $bill->business_id, 'bill_id' => $bill->getKey(), 'job_line_id' => $row['_line']->getKey(), 'line_no' => $i + 1, 'kind' => $row['_line']->kind, 'name' => mb_substr((string) $row['_line']->name, 0, 160), 'qty' => $row['qty'],
                'rate_paisa' => (int) $row['_rate'], 'net_paisa' => $line === null ? 0 : (int) $line->amount_paisa - (int) $line->discount_paisa - VatLines::inclusiveVat($line), 'free' => $row['_free'],
            ])->save();
        }
    }

    /** @param list<array<string, mixed>> $rows @return array<string, mixed> as SalesService::createSale() takes it */
    private static function sale(J $row, array $rows, array $data): array
    {
        return [
            'party_id' => (string) $row->party_id, 'voucher_date' => self::today(), 'notes' => __('garage_bills.papers.bill', ['n' => (string) $row->serial], 'bn'), 'items' => array_map(fn (array $r) => array_filter($r, fn (string $k) => $k[0] !== '_', ARRAY_FILTER_USE_KEY), $rows),
            'bill_discount_type' => ($data['discount_type'] ?? null) === 'percent' ? 'percent' : 'amount', 'bill_discount_value' => filled($data['discount_value'] ?? null) && (float) $data['discount_value'] > 0 ? (string) $data['discount_value'] : null,
            'job_operation_id' => (string) $row->getKey(), 'extra_meta' => ['garage_job_id' => (string) $row->getKey(), 'garage_job_number' => (string) $row->serial],
        ];
    }

    /** @param \Closure(Business, J): Voucher $paper */
    private static function spend(J $job, int $paisa, string $how, ?string $key, \Closure $paper): void
    {
        DB::transaction(function () use ($job, $paisa, $how, $key, $paper) {
            $row = Jobs::lock($job);

            if ($key !== null && self::own([(string) $row->getKey()])->whereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['garage_key' => $key]])])->exists()) {
                return;
            }

            self::settle($row);
            $over = self::spare(self::figures($row));
            $over > 0 || throw new GarageBillException('nothing_left', [], 'back');

            if ($paisa <= 0 || $paisa > $over) {
                throw new GarageBillException('back_over', ['left' => Money::show($over)], 'back');
            }

            $voucher = $paper(Business::query()->findOrFail($row->business_id), $row);
            $left = $paisa;

            foreach (self::own([(string) $row->getKey()])->lockForUpdate()->get() as $paid) {
                $take = min($left, RepairMoney::freeOf($paid));

                if ($take > 0) {
                    $meta = (array) $paid->meta;
                    $meta['allocations'] = [...array_values((array) ($meta['allocations'] ?? [])), ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'garage_done' => $how] + ($key === null ? [] : ['garage_key' => $key])];
                    $paid->forceFill(['meta' => $meta])->save();
                    $left -= $take;
                }
            }

            Audit::record('service.garage.bill.'.$how, $row->operation, summary: __('garage_bills.audit.'.$how, ['code' => $row->code(), 'sum' => Money::toTaka($paisa)], 'bn'), business: $row->business_id);
        }, BooksLock::ATTEMPTS);
    }

    /** @throws GarageBillException form */
    private static function key(array $data): string
    {
        $key = $data['form_key'] ?? null;

        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new GarageBillException('form');
    }
}
