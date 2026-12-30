<?php

namespace App\Modules\GarageBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageBills\Models\GarageOutsidePart as Part;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.03 Parts that were bought at another shop for a job; the only writer of
 * garage_outside_parts.
 *
 *  - It is a cost of the job on the day it is bought (heading 5944, operation
 *    = the job), not at the bill: paid out of a money account, or owed to the
 *    shop (a supplier, paid with the common payment of suppliers). The rows of
 *    one form that belong to one job share one voucher.
 *  - The price on the bill is on the line of the job card; the cost is shown
 *    to nobody without report.view but on the form where it is typed.
 *  - undo(): it was taken back, or written by mistake. change(): exchanged,
 *    or another sum. A part that was bought and not used stays a cost of the
 *    job; who puts it on his shelf undoes it here and writes a purchase.
 *  - Locks: the jobs first, in the order of their ids.
 *
 * Added by hand (batch 47).
 */
final class OutsideParts
{
    public const HEADING = '5944';

    public const ROWS_MAX = 12;

    /**
     * @param  array<string, mixed>  $data  form_key, day; party_id, or shop_name with shop_mobile; owed (bool), account_id (money it was paid out of); paid_paisa (batch 51: only so much of all was paid now, the rest is owed);
     *                                      rows: list of job_id, line_id (an outside line that stands on the card) or name, qty (text), cost_paisa (for all of them), price_paisa (for one, on the bill; null = later)
     * @return Collection<int, Part>
     *
     * @throws GarageBillException
     */
    public static function buy(Business $business, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $key = Str::isUuid($data['form_key'] ?? null) ? strtolower((string) $data['form_key']) : throw new GarageBillException('form');
            // The number of a row stays, so that a word of refusal stands at its own row.
            $rows = (array) ($data['rows'] ?? []);
            $rows === [] && throw new GarageBillException('no_rows', [], 'rows');
            count($rows) > self::ROWS_MAX && throw new GarageBillException('many_rows', ['n' => Display::number(self::ROWS_MAX)], 'rows');
            $day = (string) ($data['day'] ?? JobMoney::today());
            $day > JobMoney::today() && throw new GarageBillException('day_ahead', [], 'day');
            // A line of a card says itself which job it is for.
            $of = GarageJobLine::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', collect($rows)->pluck('line_id')->filter(fn ($id) => Str::isUuid($id))->all())->get(['id', 'job_id', 'qty']);
            $cards = $of->pluck('qty', 'id');
            $of = $of->pluck('job_id', 'id');
            $rows = array_map(fn (array $r) => ['job_id' => $of[$r['line_id'] ?? ''] ?? $r['job_id'] ?? null] + $r, $rows);
            $jobs = self::jobs($business, array_column($rows, 'job_id'));

            if (($old = self::query($business)->where('form_key', $key)->orderBy('row_no')->get())->isNotEmpty()) {
                return $old;
            }

            $owed = ! empty($data['owed']);
            $left = $owed ? null : ($data['paid_paisa'] ?? null);

            if ($left !== null && ($left <= 0 || $left >= array_sum(array_map(fn (array $r) => (int) ($r['cost_paisa'] ?? 0), $rows)))) {
                throw new GarageBillException('part_paid', [], 'paid');
            }

            $party = self::shop($business, $data, $owed || $left !== null);
            $account = $owed ? null : (($data['account_id'] ?? null) ?: SalesBook::cashAccountId($business));
            $made = collect();

            foreach ($rows as $i => $row) {
                $job = $jobs->get((string) ($row['job_id'] ?? '')) ?? throw new GarageBillException('job', [], "rows.$i.job_id");
                // No number: as it stands on the card.
                $qty = Num::parse((string) (filled($row['qty'] ?? null) ? $row['qty'] : ($cards[(string) ($row['line_id'] ?? '')] ?? '1')), Num::QTY);
                $cost = (int) ($row['cost_paisa'] ?? 0);
                $qty > 0 || throw new GarageBillException('qty', [], "rows.$i.qty");
                $cost > 0 || throw new GarageBillException('cost', [], "rows.$i.cost");
                $line = self::line($job, $row, Num::format($qty, 3), $i, $userId);
                $made->push((new Part)->forceFill([
                    'business_id' => $business->getKey(), 'job_id' => $job->getKey(), 'job_line_id' => $line->getKey(), 'party_id' => $party?->getKey(), 'shop' => $party === null ? self::text($data['shop_name'] ?? null, 120) : null,
                    'name' => mb_substr((string) $line->name, 0, 160), 'qty' => Num::format($qty, 3), 'cost_paisa' => $cost, 'day' => $day, 'account_id' => $account, 'state' => Part::STANDS, 'form_key' => $key, 'row_no' => $made->count(), 'created_by' => $userId,
                ]));
            }

            foreach ($made->groupBy(fn (Part $p) => (string) $p->job_id) as $jobId => $parts) {
                $voucher = CategoryVouchers::record($business, 'expense', self::paper($business, $jobs->get($jobId), $parts, $left), $userId);
                $left === null || $left = max(0, $left - (int) $parts->sum('cost_paisa'));
                $parts->each(fn (Part $p) => $p->forceFill(['voucher_id' => $voucher->getKey()])->save());
                Audit::record('service.garage.outside.bought', $jobs->get($jobId)->operation, summary: __('garage_bills.audit.bought', ['code' => $jobs->get($jobId)->code(), 'n' => Display::number($parts->count())], 'bn'), business: $business);
            }

            return $made;
        }, BooksLock::ATTEMPTS);
    }

    /** Taken back to the shop, or written by mistake: the cost goes; with $drop its line leaves the job card too. @throws GarageBillException gone, reason, billed_line */
    public static function undo(Part $part, string $reason, bool $drop, string $userId): void
    {
        self::on($part, function (Part $row, GarageJob $job, Business $business) use ($reason, $drop, $userId) {
            mb_strlen(trim($reason)) >= 3 || throw new GarageBillException('reason', [], 'reason');
            $drop && JobMoney::standing($job) !== null && throw new GarageBillException('billed_line', [], 'drop');
            $why = mb_substr(trim($reason), 0, 200);
            $rest = self::ofVoucher($row)->reject(fn (Part $p) => $p->is($row));
            $said = $row->only(['voucher_id', 'cost_paisa', 'day', 'account_id', 'party_id', 'shop']);
            self::rewrite($business, $job, $row->voucher, $rest, $why, $userId);
            // follow() takes all parts of the old voucher along: this one stays behind, as it was.
            $row->refresh()->forceFill(['state' => Part::UNDONE, 'undo_reason' => $why, 'undone_at' => now()] + $said)->save();

            if ($drop && $row->line !== null && $row->line->state === GarageJobLine::STANDS && ! self::query($business)->where('job_line_id', $row->job_line_id)->where('state', Part::STANDS)->exists()) {
                Lines::drop($row->line);
            }

            Audit::record('service.garage.outside.undone', $job->operation, summary: __('garage_bills.audit.outside_undone', ['code' => $job->code(), 'name' => $row->name], 'bn'), meta: ['reason' => $why], business: $business);
        });
    }

    /** Exchanged for another, or the shop took another sum. @throws GarageBillException gone, reason, qty, cost */
    public static function change(Part $part, string $qty, int $costPaisa, string $reason, string $userId): void
    {
        self::on($part, function (Part $row, GarageJob $job, Business $business) use ($qty, $costPaisa, $reason, $userId) {
            $n = Num::parse($qty, Num::QTY);
            $n > 0 || throw new GarageBillException('qty', [], 'qty');
            $costPaisa > 0 || throw new GarageBillException('cost', [], 'cost');
            mb_strlen(trim($reason)) >= 3 || throw new GarageBillException('reason', [], 'reason');
            $parts = self::ofVoucher($row)->map(fn (Part $p) => $p->is($row) ? $p->forceFill(['qty' => Num::format($n, 3), 'cost_paisa' => $costPaisa]) : $p);
            self::rewrite($business, $job, $row->voucher, $parts, mb_substr(trim($reason), 0, 200), $userId);
            Audit::record('service.garage.outside.changed', $job->operation, summary: __('garage_bills.audit.outside_changed', ['code' => $job->code(), 'name' => $row->name], 'bn'), meta: ['reason' => trim($reason)], business: $business);
        });
    }

    // ----------------------------------------------- for GarageKeeper, Vouchers

    /** The jobs of a voucher that is about to be taken back on some page. */
    public static function lockOf(Voucher $voucher): void
    {
        $job = Part::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', Part::STANDS)->first()?->job;
        $job === null || Jobs::lock($job);
    }

    /** Its voucher was taken back: these parts cost nothing any more. */
    public static function voucherGone(Voucher $voucher): void
    {
        Part::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', Part::STANDS)->update(['state' => Part::UNDONE, 'undone_at' => now(), 'undo_reason' => mb_substr((string) $voucher->reversal_reason, 0, 200), 'updated_at' => now()]);
    }

    /** The voucher was put right on the common page of expenses (Vouchers::correct): the parts go with it while it is still a cost of this job; another sum is shared by what they cost. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        if ($old->voucher_type !== 'expense' || (string) $old->operation_id !== (string) $new->operation_id) {
            return;
        }

        $parts = Part::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->whereNotNull('undone_at')->orderBy('row_no')->get();
        $sum = $parts->isEmpty() ? 0 : (int) VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $new->getKey())->where('line_kind', VoucherLine::ACCOUNT)->where('account_id', SalesBook::accountId((string) $new->business_id, self::HEADING))->sum('amount_paisa');

        if ($sum <= 0) {
            return;
        }

        $shares = SaleBuilder::spread($sum, $parts->map(fn (Part $p) => (int) $p->cost_paisa)->all());
        $money = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $new->getKey())->where('line_kind', 'payment')->value('account_id');

        foreach ($parts->values() as $i => $part) {
            $part->forceFill(['voucher_id' => $new->getKey(), 'state' => Part::STANDS, 'undone_at' => null, 'undo_reason' => null, 'cost_paisa' => $shares[$i], 'day' => $new->voucher_date, 'account_id' => $money] + ($new->party_id === null ? [] : ['party_id' => $new->party_id, 'shop' => null]))->save();
        }
    }

    // ------------------------------------------------------------- reading

    /** @return Collection<int, Part> of a job, the newest last */
    public static function of(GarageJob $job): Collection
    {
        return Part::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->with(['party', 'voucher'])->orderBy('created_at')->orderBy('row_no')->get();
    }

    /** What the parts of these jobs cost. @param list<string> $jobIds @return array<string, int> job id => paisa */
    public static function costs(array $jobIds): array
    {
        return DB::table('garage_outside_parts')->whereIn('job_id', $jobIds)->where('state', Part::STANDS)->groupBy('job_id')->selectRaw('job_id, sum(cost_paisa) as paisa')->pluck('paisa', 'job_id')->map(fn ($p) => (int) $p)->all();
    }

    /** Lines of kind outside that stand on open cards and have no cost yet, for the form. @return Collection<int, GarageJobLine> */
    public static function waiting(Business $business): Collection
    {
        return GarageJobLine::query()->withoutGlobalScope('business')->where('garage_job_lines.business_id', $business->getKey())->where('kind', GarageBillLine::OUTSIDE)->where('state', GarageJobLine::STANDS)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('garage_outside_parts as p')->whereColumn('p.job_line_id', 'garage_job_lines.id')->where('p.state', Part::STANDS))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('garage_jobs as j')->whereColumn('j.id', 'garage_job_lines.job_id')->whereNotIn('j.step', [GarageJob::DELIVERED, GarageJob::CANCELLED]))->orderBy('created_at')->limit(100)->get();
    }

    /** The owner deletes the account: words of the closed garages go, the sums stay with the books. */
    public static function forget(string $userId): void
    {
        DB::table('garage_outside_parts')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['shop' => null, 'undo_reason' => null]);
    }

    // -------------------------------------------------------------- inside

    private static function query(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return Part::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** @param \Closure(Part, GarageJob, Business): void $do */
    private static function on(Part $part, \Closure $do): void
    {
        DB::transaction(function () use ($part, $do) {
            $job = Jobs::lock($part->job);
            $row = Part::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($part->getKey());
            $row->stands() || throw new GarageBillException('gone');
            $do($row, $job, Business::query()->findOrFail($row->business_id));
        }, BooksLock::ATTEMPTS);
    }

    /** Rows that share the voucher of this one, itself with it. @return Collection<int, Part> */
    private static function ofVoucher(Part $row): Collection
    {
        return $row->voucher_id === null ? collect([$row]) : Part::query()->withoutGlobalScope('business')->where('voucher_id', $row->voucher_id)->where('state', Part::STANDS)->orderBy('row_no')->get();
    }

    /** The voucher says what these parts cost now: put right, or taken back when nothing is left. @param Collection<int, Part> $parts */
    private static function rewrite(Business $business, GarageJob $job, ?Voucher $voucher, Collection $parts, string $why, string $userId): void
    {
        if ($voucher === null) {
            return;
        }

        // The books want a longer word than a mechanic writes.
        $why = mb_substr(__('garage_bills.papers.outside_why', ['n' => (string) $job->serial], 'bn').': '.$why, 0, 250);

        if ($parts->isEmpty()) {
            Vouchers::reverse($voucher, $why, $userId);

            return;
        }

        $said = $parts->map(fn (Part $p) => ['day' => $p->day->toDateString()] + $p->only(['id', 'qty', 'cost_paisa']))->keyBy('id');
        $paper = ['payments' => self::paid($voucher, (int) $parts->sum('cost_paisa'))] + self::paper($business, $job, $parts);
        // Books closed since it was bought: the new voucher stands on the first open day, where the taking back of the old one stands too.
        $lock = $business->lock_date === null ? null : CarbonImmutable::parse($business->lock_date);
        $lock === null || $paper['voucher_date'] = max($paper['voucher_date'], $lock->addDay()->toDateString());
        [$header, $lines] = CategoryVouchers::build('expense', $paper);
        $new = Vouchers::correct($voucher, $why, $header, $lines, $userId);

        foreach ($parts as $part) {
            Part::query()->withoutGlobalScope('business')->whereKey($part->getKey())->update(['voucher_id' => $new->getKey(), 'state' => Part::STANDS, 'undone_at' => null, 'undo_reason' => null, 'qty' => $said[$part->getKey()]['qty'], 'cost_paisa' => $said[$part->getKey()]['cost_paisa'], 'day' => $said[$part->getKey()]['day'], 'updated_at' => now()]);
        }
    }

    /** Paid as the voucher says: out of the same money, and what was owed of it on the common page is not paid by a change. @return list<array{account_id: string, amount_paisa: int}> */
    private static function paid(Voucher $voucher, int $total): array
    {
        $rows = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $voucher->getKey())->where('line_kind', 'payment')->orderBy('line_no')->get(['account_id', 'amount_paisa']);
        $left = (int) $rows->sum('amount_paisa') >= (int) $voucher->total_paisa ? $total : min($total, (int) $rows->sum('amount_paisa'));
        $out = [];

        foreach ($rows as $i => $row) {
            $take = $i === $rows->count() - 1 ? $left : min($left, (int) $row->amount_paisa);
            $take > 0 && $out[] = ['account_id' => (string) $row->account_id, 'amount_paisa' => $take];
            $left -= $take;
        }

        return $out;
    }

    /** As CategoryVouchers::record() takes it. @param Collection<int, Part> $parts @param int|null $paid no more than this was paid; null = all, unless it is owed @return array<string, mixed> */
    private static function paper(Business $business, GarageJob $job, Collection $parts, ?int $paid = null): array
    {
        $first = $parts->first();
        $paid = $first->account_id === null ? 0 : min($paid ?? PHP_INT_MAX, (int) $parts->sum('cost_paisa'));
        $heading = (string) SystemAccounts::ensure($business, self::HEADING)->getKey();

        return [
            'voucher_date' => $first->day->toDateString(), 'party_id' => $first->party_id, 'operation_id' => (string) $job->getKey(),
            'notes' => trim(__('garage_bills.papers.bought', ['n' => (string) $job->serial], 'bn').($first->party_id === null && filled($first->shop) ? ': '.$first->shop : '')),
            'lines' => $parts->map(fn (Part $p) => ['account_id' => $heading, 'amount_paisa' => (int) $p->cost_paisa, 'description' => mb_substr($p->name.' × '.Display::quantity((string) $p->qty), 0, 200), 'operation_id' => (string) $job->getKey()])->values()->all(),
            'payments' => $paid === 0 ? [] : [['account_id' => (string) $first->account_id, 'amount_paisa' => $paid]],
        ];
    }

    /** The jobs of a form, locked in the order of their ids. @return Collection<string, GarageJob> */
    private static function jobs(Business $business, array $ids): Collection
    {
        $ids = collect($ids)->filter(fn ($id) => Str::isUuid($id))->unique()->sort()->values();
        $found = GarageJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('id')->get();

        return $found->mapWithKeys(fn (GarageJob $j) => [(string) $j->getKey() => Jobs::lock($j)]);
    }

    /** The line of the card this part is for: one that stands there, or a new one. */
    private static function line(GarageJob $job, array $row, string $qty, int|string $i, string $userId): GarageJobLine
    {
        $job->step === GarageJob::CANCELLED && throw new GarageBillException('cancelled', [], "rows.$i.job_id");
        $price = isset($row['price_paisa']) ? max(0, (int) $row['price_paisa']) : null;
        $billed = JobMoney::standing($job) !== null;

        if (filled($row['line_id'] ?? null)) {
            $line = (Str::isUuid($row['line_id']) ? JobMoney::lines($job)->firstWhere('id', $row['line_id']) : null);
            $line !== null && $line->kind === GarageBillLine::OUTSIDE || throw new GarageBillException('line', [], "rows.$i.line_id");

            return $price === null || $billed ? $line : Lines::change($line, ['price_paisa' => $price]);
        }

        // After the bill the cost of a part that stands on it may still come in, a new part may not.
        $billed && throw new GarageBillException('billed_line', [], "rows.$i.job_id");
        $name = self::text($row['name'] ?? null, 120) ?? throw new GarageBillException('name', [], "rows.$i.name");

        return Lines::add($job, ['kind' => GarageBillLine::OUTSIDE, 'name' => $name, 'qty' => $qty, 'price_paisa' => $price], $userId);
    }

    /** The shop: chosen, added now, or only a name when it was paid at once. */
    private static function shop(Business $business, array $data, bool $owed): ?Party
    {
        $parties = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
        $name = self::text($data['shop_name'] ?? null, 100);

        if (filled($data['party_id'] ?? null)) {
            $party = (Str::isUuid($data['party_id']) ? $parties()->find($data['party_id']) : null) ?? throw new GarageBillException('shop', [], 'party_id');
        } elseif (! $owed) {
            return null;
        } else {
            $name ?? throw new GarageBillException('shop', [], 'party_id');
            $mobile = ($data['shop_mobile'] ?? null) ?: null;
            $party = $mobile === null ? null : $parties()->where('mobile', $mobile)->first();

            if ($party !== null && mb_strtolower((string) $party->name) !== mb_strtolower($name)) {
                throw new GarageBillException('mobile_other', ['name' => (string) $party->name], 'shop_mobile');
            }

            $party ??= $parties()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($mobile !== null, fn ($q) => $q->whereNull('mobile'))->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->first();
            $party ??= Suppliers::quickAdd($business, $name, $mobile);
        }

        Suppliers::ensureRole($party);

        return $party;
    }

    private static function text(mixed $value, int $max): ?string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
