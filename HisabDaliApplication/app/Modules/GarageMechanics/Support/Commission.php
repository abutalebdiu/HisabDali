<?php

namespace App\Modules\GarageMechanics\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Models\GarageBillLine;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Models\GarageCommissionRule;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M84.04 The only writer of garage_commissions: what each line of labour on a
 * bill gives who did it, by the rule of the day of the bill.
 *
 *     Commission::billed($bill, $userId)   the bill was made: called by GarageBills in its transaction
 *     Commission::billGone($bill)          the bill is taken back; refused while a reckoning has the commission
 *     Commission::mayGo($bill), ::held()   the same asked before, and the names
 *     Commission::returned($sale, $userId) goods or work of the bill came back, or that was undone
 *     Commission::byMechanic(), ::byJob()  for reports
 *
 * Percent: of the labour after discount, by share, without parts and VAT.
 * Fixed: for one line of labour, divided by share. Work the customer does not
 * pay for gives nothing, unless the rule for a fixed sum says so. Without a
 * rule it waits. For a mechanic whose money stands in the books it goes to
 * WorkWages (trade garage, one job for each line); for all others it is only
 * counted here. Work the customer gets money back for takes its part of the
 * commission with it (back_paisa, batch 51): off what is not reckoned yet,
 * else as an entry below zero that the next reckonings set off. Locks: the job card, the business, then the rows. Added by
 * hand (batch 47).
 */
final class Commission
{
    /** Paper of the entries in WorkWages. */
    public const SOURCE = 'garage_bill_line';

    /** One at a time for mechanics, rules and commission of a business: its row, as every voucher and every reckoning takes it. */
    public static function lock(Business|string $business): void
    {
        Business::query()->whereKey($business instanceof Business ? $business->getKey() : $business)->lockForUpdate()->first(['id']);
    }

    /** Call it inside the transaction that writes the bill, after its lines. @throws MechanicException wage */
    public static function billed(GarageBill $bill, string $userId): void
    {
        DB::transaction(function () use ($bill, $userId) {
            self::lock((string) $bill->business_id);
            self::write($bill, GarageBillLine::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey())->where('kind', GarageBillLine::LABOUR)->whereNotNull('job_line_id')->orderBy('line_no')->get(), $userId);
        });
    }

    /** Call it inside the transaction that takes the bill back. @throws MechanicException reckoned */
    public static function billGone(GarageBill $bill): void
    {
        DB::transaction(function () use ($bill) {
            self::lock((string) $bill->business_id);
            self::drop(GarageCommission::query()->withoutGlobalScope('business')->standing()->where('bill_id', $bill->getKey())->orderBy('id')->lockForUpdate()->get());
        });
    }

    /** Asked before a bill is taken back. @throws MechanicException reckoned */
    public static function mayGo(GarageBill $bill): void
    {
        $names = self::held($bill);
        $names === [] || throw new MechanicException('reckoned', ['names' => implode(', ', $names)], 'reason');
    }

    /** Names of mechanics whose commission of this bill is in a reckoning: it has to be undone first. @return list<string> */
    public static function held(GarageBill $bill): array
    {
        return DB::table('garage_commissions as c')->join('work_entries as e', fn ($j) => $j->on('e.id', '=', 'c.entry_id')->orOn(fn ($o) => $o->on('e.source_id', '=', 'c.id')->where('e.source_type', WorkEntry::BACK)->whereNull('e.dropped_at')))
            ->join('garage_mechanics as m', 'm.id', '=', 'c.mechanic_id')->where('c.bill_id', $bill->getKey())->whereNull('c.gone_at')->whereNotNull('e.run_id')->distinct()->orderBy('m.name')->pluck('m.name')->all();
    }

    /** Something of a sale came back to the garage, or that was undone. Called by SalesService and GarageKeeper, in their transaction, with the sale and the business locked; nothing happens for other sales. */
    public static function returned(Voucher $sale, ?string $userId): void
    {
        $bill = Str::isUuid($sale->metaValue('garage_job_id')) ? GarageBill::query()->withoutGlobalScope('business')->where('voucher_id', $sale->getKey())->where('state', GarageBill::OPEN)->first() : null;

        if ($bill !== null) {
            self::lock((string) $bill->business_id);
            self::even($bill, (string) ($userId ?? $bill->created_by));
        }
    }

    /** Somebody else is written on a line that has been billed: it is counted anew. Called by Hands. @throws MechanicException reckoned, wage */
    public static function recount(string $businessId, string $jobLineId, string $userId): void
    {
        $line = GarageBillLine::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('job_line_id', $jobLineId)->where('kind', GarageBillLine::LABOUR)->whereHas('bill', fn ($q) => $q->withoutGlobalScope('business')->where('state', GarageBill::OPEN))->with('bill')->first();

        if ($line !== null) {
            self::drop(GarageCommission::query()->withoutGlobalScope('business')->standing()->where('bill_line_id', $line->getKey())->orderBy('id')->lockForUpdate()->get(), 'shares');
            self::write($line->bill, collect([$line]), $userId);
            self::even($line->bill, $userId);
        }
    }

    /** Work that waits gets its worth where a rule fits now. Called by Rules, with the business locked. @param Collection<int, GarageCommissionRule> $rules @throws MechanicException wage */
    public static function price(Business $business, Collection $rules, string $userId): void
    {
        $rows = GarageCommission::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->whereNull('rule_id')->with('mechanic')->orderBy('bill_on')->orderBy('id')->lockForUpdate()->get();
        $can = Mechanics::bookable($business, $rows->pluck('mechanic')->filter()->unique('id')->values());

        foreach ($rows as $row) {
            $rule = Rules::pick($rules, (string) $row->mechanic_id, $row->bill_on->toDateString());

            if ($rule !== null) {
                $row->forceFill(['rule_id' => $rule->getKey(), 'amount_paisa' => self::worth($rule, $row->line_paisa, $row->share_from, $row->share, $row->share_all, $row->free), 'books' => $row->books && isset($can[(string) $row->mechanic_id])]);
                self::book($business, $row, $row->mechanic, $userId);
                $row->save();
            }
        }

        // Some of that work may have been given back while it waited.
        GarageBill::query()->withoutGlobalScope('business')->whereIn('id', $rows->whereNotNull('rule_id')->pluck('bill_id')->unique()->all())->whereNotNull('voucher_id')->orderBy('id')->get()->each(fn (GarageBill $b) => self::even($b, $userId));
    }

    /**
     * What was only counted for this mechanic since a day goes into the books now (HR was switched on, or he is linked to a person).
     *
     * @return int how many
     *
     * @throws MechanicException not_bookable, wage
     */
    public static function toBooks(Business $business, GarageMechanic $mechanic, string $from, string $userId): int
    {
        return DB::transaction(function () use ($business, $mechanic, $from, $userId) {
            self::lock($business);
            $row = Mechanics::query($business)->findOrFail($mechanic->getKey());
            Mechanics::bookable($business, collect([$row])) !== [] || throw new MechanicException('not_bookable', ['name' => $row->name]);
            $some = self::loose($row)->where('bill_on', '>=', $from)->orderBy('bill_on')->orderBy('id')->lockForUpdate()->get();

            foreach ($some as $c) {
                self::book($business, $c->forceFill(['books' => true]), $row, $userId);
                $c->save();
            }

            $some->isEmpty() || Audit::record('service.garage.mechanic.to_books', $row, summary: (string) __('garage_commission.audit.to_books', ['name' => $row->name], 'bn'), business: $business);

            return $some->count();
        });
    }

    /** Commission of a mechanic that is only counted and could stand in the books. */
    public static function loose(GarageMechanic $mechanic): Builder
    {
        return GarageCommission::query()->withoutGlobalScope('business')->standing()->where('mechanic_id', $mechanic->getKey())->where('books', false)->where(fn ($q) => $q->whereNull('amount_paisa')->orWhere('amount_paisa', '>', 0));
    }

    /**
     * Work and commission by mechanic, by the day of the bill.
     *
     * @return array<string, array{mechanic_id: string, name: string, contract: bool, jobs: int, works: int, labour_paisa: int, commission_paisa: int, reckoned_paisa: int, loose_paisa: int, waiting: int}> mechanic id => sums; loose: counted, not in the books; waiting: works without a rule
     */
    public static function byMechanic(Business $business, string $from, string $to, ?string $mechanicId = null): array
    {
        return DB::table('garage_commissions as c')->join('garage_mechanics as m', 'm.id', '=', 'c.mechanic_id')->leftJoin('work_entries as e', 'e.id', '=', 'c.entry_id')->where('c.business_id', $business->getKey())->whereNull('c.gone_at')->whereBetween('c.bill_on', [$from, $to])->when($mechanicId !== null, fn ($q) => $q->where('c.mechanic_id', $mechanicId))
            ->groupBy('m.id', 'm.name', 'm.kind')->orderByRaw('lower(m.name)')->selectRaw('m.id::text as id, m.name, m.kind, count(distinct c.job_id) as jobs, count(*) as works, sum(c.base_paisa - c.back_base_paisa) as labour, coalesce(sum(c.amount_paisa - c.back_paisa), 0) as paisa, coalesce(sum(c.amount_paisa - c.back_paisa) filter (where e.run_id is not null), 0) as reckoned, coalesce(sum(c.amount_paisa - c.back_paisa) filter (where not c.books), 0) as loose, count(*) filter (where c.rule_id is null) as waiting')
            ->get()->mapWithKeys(fn (object $r) => [$r->id => ['mechanic_id' => $r->id, 'name' => (string) $r->name, 'contract' => $r->kind === GarageMechanic::CONTRACT, 'jobs' => (int) $r->jobs, 'works' => (int) $r->works, 'labour_paisa' => (int) $r->labour, 'commission_paisa' => (int) $r->paisa, 'reckoned_paisa' => (int) $r->reckoned, 'loose_paisa' => (int) $r->loose, 'waiting' => (int) $r->waiting]])->all();
    }

    /** @param list<string> $jobIds @return array<string, array{commission_paisa: int, waiting: int, mechanics: list<string>}> every id asked for */
    public static function byJob(Business $business, array $jobIds): array
    {
        $out = array_fill_keys($jobIds, ['commission_paisa' => 0, 'waiting' => 0, 'mechanics' => []]);

        foreach ($jobIds === [] ? [] : DB::table('garage_commissions as c')->join('garage_mechanics as m', 'm.id', '=', 'c.mechanic_id')->where('c.business_id', $business->getKey())->whereNull('c.gone_at')->whereIn('c.job_id', $jobIds)
            ->groupBy('c.job_id', 'm.id', 'm.name')->orderByRaw('lower(m.name)')->selectRaw('c.job_id::text as job, m.name, coalesce(sum(c.amount_paisa - c.back_paisa), 0) as paisa, count(*) filter (where c.rule_id is null) as waiting')->get() as $r) {
            $out[$r->job]['commission_paisa'] += (int) $r->paisa;
            $out[$r->job]['waiting'] += (int) $r->waiting;
            $out[$r->job]['mechanics'][] = (string) $r->name;
        }

        return $out;
    }

    /** What a rule gives for the part of a line from $from on, $share of $all: parts of one line add up to the paisa. */
    public static function worth(GarageCommissionRule $rule, int $line, int $from, int $share, int $all, bool $free): int
    {
        return match ($rule->basis) {
            GarageCommissionRule::PERCENT => $free ? 0 : self::part($line * (int) $rule->permyriad, $from, $share, $all * 10000),
            GarageCommissionRule::FIXED => $free && ! $rule->free_counts ? 0 : self::part((int) $rule->each_paisa, $from, $share, $all),
            default => 0,
        };
    }

    // --------------------------------------------------------------- inside

    private static function part(int $sum, int $from, int $share, int $all): int
    {
        return Num::mulDiv($sum, $from + $share, $all) - Num::mulDiv($sum, $from, $all);
    }

    /** @param Collection<int, GarageBillLine> $lines labour of one bill */
    private static function write(GarageBill $bill, Collection $lines, string $userId): void
    {
        $hands = Hands::of($lines->map(fn (GarageBillLine $l) => (string) $l->job_line_id)->values()->all());

        if ($hands === []) {
            return;
        }

        $business = Business::query()->findOrFail($bill->business_id);
        $rules = Rules::all($business);
        $who = Mechanics::query($business)->whereIn('id', array_values(array_unique(array_merge(...array_map(fn (array $h) => array_column($h, 'mechanic_id'), array_values($hands))))))->get()->keyBy(fn (GarageMechanic $m) => (string) $m->getKey());
        $can = Mechanics::bookable($business, $who->values());
        $day = $bill->given_on->toDateString();

        foreach ($lines as $line) {
            $mine = $hands[(string) $line->job_line_id] ?? [];
            [$all, $from] = [array_sum(array_column($mine, 'share')), 0];

            foreach ($mine as $h) {
                $rule = Rules::pick($rules, $h['mechanic_id'], $day);
                $free = (bool) $line->free;
                $row = (new GarageCommission)->forceFill([
                    'business_id' => $bill->business_id, 'job_id' => $bill->job_id, 'bill_id' => $bill->getKey(), 'bill_line_id' => $line->getKey(), 'job_line_id' => $line->job_line_id, 'mechanic_id' => $h['mechanic_id'], 'bill_on' => $day, 'words' => $line->name, 'free' => $free,
                    'line_paisa' => $line->net_paisa, 'share_from' => $from, 'share' => $h['share'], 'share_all' => $all, 'base_paisa' => self::part($line->net_paisa, $from, $h['share'], $all),
                    'rule_id' => $rule?->getKey(), 'amount_paisa' => $rule === null ? null : self::worth($rule, $line->net_paisa, $from, $h['share'], $all, $free), 'books' => isset($can[$h['mechanic_id']]),
                ]);
                self::book($business, $row, $who[$h['mechanic_id']], $userId);
                $row->save();
                $from += $h['share'];
            }
        }
    }

    /** Into the books of wages, when it belongs there, is worth something and is not there yet. $paisa: it was there before and gets this sum. */
    private static function book(Business $business, GarageCommission $row, GarageMechanic $mechanic, string $userId, ?int $paisa = null): void
    {
        $there = $paisa !== null;
        $paisa ??= (int) $row->amount_paisa - (int) $row->back_paisa;

        if (! $row->books || $paisa <= 0 || $row->entry_id !== null) {
            return;
        }

        try {
            $entry = Entries::write($business, Trades::GARAGE, ['party_id' => (string) $mechanic->party_id, 'contract' => $mechanic->isContract(), 'day' => $row->bill_on->toDateString(), 'kind' => WorkEntry::JOB, 'source_type' => self::SOURCE, 'source_id' => (string) $row->bill_line_id, 'operation_id' => (string) $row->job_id, 'share' => $row->share_all > $row->share ? $row->share : null, 'amount_paisa' => $paisa, 'words' => $row->words], $userId, $there);
        } catch (WageException $e) {
            throw new MechanicException('wage', ['name' => $mechanic->name, 'words' => $e->userMessage()]);
        }

        $row->forceFill(['entry_id' => $entry->getKey()]);
    }

    /** What stands for each line of labour of a bill follows what is left of it after returns. The business is locked. */
    private static function even(GarageBill $bill, string $userId): void
    {
        $rows = GarageCommission::query()->withoutGlobalScope('business')->standing()->where('bill_id', $bill->getKey())->with('mechanic')->orderBy('id')->lockForUpdate()->get();

        if ($rows->isEmpty() || $bill->voucher_id === null) {
            return;
        }

        $business = Business::query()->findOrFail($bill->business_id);
        // The lines of a bill are those of its sale, one after the other (JobMoney::keepLines).
        $sold = VoucherLine::query()->withoutGlobalScopes()->where('voucher_id', $bill->voucher_id)->where('line_kind', VoucherLine::ITEM)->orderBy('line_no')->get()->values();
        $gone = SalesBook::returned($sold->map(fn (VoucherLine $l) => (string) $l->getKey())->all());
        $no = GarageBillLine::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey())->pluck('line_no', 'id');

        foreach ($rows as $row) {
            $line = $sold->get((int) $no[$row->bill_line_id] - 1);
            $all = $line === null ? 0 : Num::parse((string) $line->qty, Num::QTY);
            $left = $line === null ? 0 : max(0, $all - ($gone[(string) $line->getKey()]['qty'] ?? 0));

            if ($all === 0) {
                continue;
            }

            $row->forceFill(['back_paisa' => (int) $row->amount_paisa - Num::mulDiv((int) $row->amount_paisa, $left, $all), 'back_base_paisa' => $row->base_paisa - Num::mulDiv($row->base_paisa, $left, $all)]);

            if ($row->isDirty()) {
                self::evenBooks($business, $row, $userId);
                $row->save();
                Audit::record('service.garage.mechanic.commission_back', $row->mechanic, summary: (string) __('garage_commission.audit.back', ['name' => $row->mechanic->name, 'work' => $row->words], 'bn'), business: $business);
            }
        }
    }

    /** The entries of the wages together come to what the work still gives: what is reckoned stays, what is open is written anew, the rest goes below zero. */
    private static function evenBooks(Business $business, GarageCommission $row, string $userId): void
    {
        if (! $row->books) {
            return;
        }

        $entries = WorkEntry::query()->withoutGlobalScope('business')->standing()->where(fn ($q) => $q->whereKey($row->entry_id)->orWhere(fn ($b) => $b->where('source_type', WorkEntry::BACK)->where('source_id', $row->getKey())))->orderBy('id')->lockForUpdate()->get();
        $rest = (int) $row->amount_paisa - $row->back_paisa - (int) $entries->filter(fn (WorkEntry $e) => $e->isReckoned())->sum('amount_paisa');

        foreach ($entries->reject(fn (WorkEntry $e) => $e->isReckoned()) as $open) {
            Entries::dropOne($open);
            (string) $open->getKey() === (string) $row->entry_id && $row->forceFill(['entry_id' => null]);
        }

        if ($rest > 0 && $row->entry_id === null) {
            self::book($business, $row, $row->mechanic, $userId, $rest);
        } elseif ($rest !== 0) {
            Entries::back($business, Trades::GARAGE, ['party_id' => (string) $row->mechanic->party_id, 'contract' => $row->mechanic->isContract(), 'day' => CarbonImmutable::now('Asia/Dhaka')->toDateString(), 'source_id' => (string) $row->getKey(), 'operation_id' => (string) $row->job_id, 'amount_paisa' => $rest,
                'words' => (string) __('garage_commission.back.'.($rest < 0 ? 'words' : 'again'), ['work' => $row->words], 'bn')], $userId);
        }
    }

    /** @param Collection<int, GarageCommission> $rows @param string $field where a refusal stands on the page */
    private static function drop(Collection $rows, string $field = 'reason'): void
    {
        $back = $rows->isEmpty() ? collect() : WorkEntry::query()->withoutGlobalScope('business')->standing()->where('source_type', WorkEntry::BACK)->whereIn('source_id', $rows->modelKeys())->orderBy('id')->lockForUpdate()->get();

        if ($back->contains(fn (WorkEntry $e) => $e->isReckoned())) {
            throw new MechanicException('reckoned', ['names' => $rows->load('mechanic')->whereIn('id', $back->filter(fn (WorkEntry $e) => $e->isReckoned())->pluck('source_id'))->map(fn (GarageCommission $c) => $c->mechanic?->name)->unique()->implode(', ')], $field);
        }

        foreach ($rows->whereNotNull('entry_id')->groupBy(fn (GarageCommission $c) => (string) $c->bill_line_id) as $lineId => $some) {
            try {
                Entries::drop(Business::query()->findOrFail($some->first()->business_id), self::SOURCE, (string) $lineId);
            } catch (WageException) {
                throw new MechanicException('reckoned', ['names' => $rows->load('mechanic', 'entry')->filter(fn (GarageCommission $c) => $c->entry?->isReckoned())->map(fn (GarageCommission $c) => $c->mechanic?->name)->unique()->implode(', ')], $field);
            }
        }

        $back->each(fn (WorkEntry $e) => Entries::dropOne($e));
        $rows->isEmpty() || GarageCommission::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->update(['gone_at' => now(), 'updated_at' => now()]);
    }
}
