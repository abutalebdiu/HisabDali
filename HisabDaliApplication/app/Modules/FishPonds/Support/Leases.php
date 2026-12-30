<?php

namespace App\Modules\FishPonds\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\Farm\Support\LeaseTerms;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Models\FishLeasePond;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.01 The leases of ponds: the only writer of fish_leases and
 * fish_lease_ponds.
 *
 *  - The days of the money are ONE lease_due schedule (Farm\Support\LeaseTerms)
 *    on the first pond of the lease, so several ponds of one owner give one
 *    reminder, not seven. Each pond's part of the money is on its own row.
 *  - What was paid is one expense voucher each time (CategoryVouchers), with
 *    a line for each pond (asset) and meta.fish_lease {id, due}; nothing of it
 *    is kept here, so taking a voucher back on its own page leaves nothing wrong.
 *  - A lease belongs to the pond and its days, not to a cycle: LeaseCost
 *    works out what a pond cost between two days (for M85.06).
 *  - Lock order: the business, the ponds, the lease.
 *
 * Added by hand (batch 47).
 */
final class Leases
{
    /** Newest first, with party and ponds. @return Collection<int, FishLease> */
    public static function all(Business $business, bool $ended = true): Collection
    {
        return FishLease::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $ended, fn ($q) => $q->running())->with(['party', 'ponds.unit.asset', 'schedule'])
            ->orderByRaw("case when state = 'running' then 0 else 1 end")->orderByDesc('from_on')->orderByDesc('created_at')->get();
    }

    /** One lease of this business, or 404. */
    public static function find(Business $business, string $id): FishLease
    {
        Str::isUuid($id) || abort(404);

        return FishLease::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['party', 'ponds.unit.asset', 'ponds.unit.fish', 'schedule', 'renewedFrom'])->find($id) ?? abort(404);
    }

    /** The running lease of a pond, or null. */
    public static function of(LivestockUnit $unit): ?FishLease
    {
        return FishLeasePond::query()->withoutGlobalScope('business')->where('running_pond_id', $unit->getKey())->with(['lease.party', 'lease.ponds.unit.asset'])->first()?->lease;
    }

    /**
     * $data: form_key, ponds (ids of units), party_id or party_name, from_on,
     * to_on, freq, timing, amount_paisa (one period, all ponds), first_due_on
     * (what was due before is paid already and not in these books), remind_days, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PondException ponds, pond_leased, area, party, to_needed, first_due
     */
    public static function create(Business $business, array $data, ?string $userId, ?FishLease $renews = null): FishLease
    {
        return DB::transaction(function () use ($business, $data, $userId, $renews) {
            DB::table('businesses')->where('id', $business->getKey())->lockForUpdate()->first();
            $again = FishLease::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $units = self::units($business, array_values(array_unique((array) ($data['ponds'] ?? []))));
            $old = $renews === null ? null : self::hold($renews);

            if ($old !== null) {
                $old->isRunning() || throw new PondException('lease_over', [], 'from_on');
                $data['from_on'] > $old->from_on->toDateString() || throw new PondException('renew_from', ['day' => Display::date($old->from_on)], 'from_on');
                $last = CarbonImmutable::parse($data['from_on'])->subDay()->toDateString();
                self::end($old, FishLease::RENEWED, $old->to_on !== null && $old->to_on->toDateString() < $last ? $old->to_on->toDateString() : $last);
            }

            foreach ($units as $unit) {
                if (FishLeasePond::query()->withoutGlobalScope('business')->where('running_pond_id', $unit->getKey())->exists()) {
                    throw new PondException('pond_leased', ['name' => $unit->asset->name], 'ponds');
                }
            }

            $party = self::party($business, $data);
            $firstDue = self::firstDue($data);
            $lease = new FishLease;
            $lease->forceFill(['business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'party_id' => $party, 'first_due_on' => $firstDue, 'state' => FishLease::RUNNING, 'renewed_from_id' => $old?->getKey(), 'created_by' => $userId] + self::terms($data))->save();

            foreach (Ponds::shares((int) $data['amount_paisa'], $units) as $id => $paisa) {
                (new FishLeasePond)->forceFill(['business_id' => $business->getKey(), 'fish_lease_id' => $lease->getKey(), 'livestock_unit_id' => $id, 'area_dec' => Ponds::area($units[$id]), 'amount_paisa' => $paisa, 'running_pond_id' => $id])->save();
                Ponds::held($units[$id], $party, $lease->to_on?->toDateString());
            }

            self::plan($lease->load('ponds.unit.asset'));
            Audit::record('agri.fishery.lease.'.($old === null ? 'created' : 'renewed'), $lease, summary: self::said($old === null ? 'created' : 'renewed', $lease), meta: ['from' => $lease->from_on->toDateString(), 'to' => $lease->to_on?->toDateString(), 'freq' => $lease->freq, 'amount_paisa' => $lease->amount_paisa], business: $business);

            return self::find($business, (string) $lease->getKey());
        });
    }

    /** New terms from a new day on; the old lease keeps what was still to be paid on it. @param array<string, mixed> $data as create(), without ponds */
    public static function renew(FishLease $lease, array $data, ?string $userId): FishLease
    {
        return self::create(Business::query()->findOrFail($lease->business_id), ['ponds' => $lease->ponds->pluck('livestock_unit_id')->map(strval(...))->all(), 'party_id' => (string) $lease->party_id] + $data, $userId, $lease);
    }

    /**
     * The whole of it while nothing was written on it; after that only the note, the reminder and the last day.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PondException lease_over, has_money, to_before
     */
    public static function update(FishLease $lease, array $data): FishLease
    {
        return DB::transaction(function () use ($lease, $data) {
            $row = self::hold($lease);
            $row->isRunning() || throw new PondException('lease_over', [], 'form');
            $free = self::vouchers($row)->isEmpty();
            $change = $free ? self::terms($data) : ['remind_days' => $data['remind_days'], 'note' => ($data['note'] ?? null) ?: null];
            $row->forceFill($change + ($free ? ['first_due_on' => self::firstDue($data)] : []))->save();

            if ($free) {
                $units = $row->load('ponds.unit.asset')->ponds->map(fn (FishLeasePond $p) => $p->unit);

                foreach (Ponds::shares((int) $row->amount_paisa, $units) as $id => $paisa) {
                    FishLeasePond::query()->withoutGlobalScope('business')->where('fish_lease_id', $row->getKey())->where('livestock_unit_id', $id)->update(['amount_paisa' => $paisa, 'area_dec' => Ponds::area($units->first(fn ($u) => (string) $u->getKey() === (string) $id))]);
                    Ponds::held($units->first(fn ($u) => (string) $u->getKey() === (string) $id), (string) $row->party_id, $row->to_on?->toDateString());
                }
            }

            self::plan($row->load('ponds.unit.asset'));
            $changes = array_diff_key(Audit::diff($row), ['schedule_id' => 1]);
            $changes === [] || Audit::record('agri.fishery.lease.updated', $row, summary: self::said('updated', $row), changes: $changes, business: (string) $row->business_id);

            return $row;
        });
    }

    /**
     * The days of the money of a lease, oldest first: what is due, what was
     * written for it (posted vouchers, paid or owed), what is left. Days up
     * to $until (default: the next day after today).
     *
     * @return list<array{on: string, due: int, written: int, left: int, late: bool}>
     */
    public static function dues(FishLease $lease, ?string $until = null): array
    {
        $today = PondSettings::today();
        $written = self::vouchers($lease)->groupBy(fn (Voucher $v) => (string) $v->metaValue('fish_lease.due'))->map(fn (Collection $c) => (int) $c->sum('total_paisa'));
        $out = [];

        foreach (self::days($lease) as $day) {
            if ($until === null ? ($day > $today && $out !== [] && end($out)['on'] > $today) : $day > $until) {
                break;
            }

            $paid = (int) ($written[$day] ?? 0);
            $out[] = ['on' => $day, 'due' => (int) $lease->amount_paisa, 'written' => $paid, 'left' => max(0, (int) $lease->amount_paisa - $paid), 'late' => $day < $today && $paid < $lease->amount_paisa];
        }

        return $out;
    }

    /** By year of the due day: due, written, left; what was written outside these days stands under its own year. @return array<int, array{due: int, written: int, left: int}> */
    public static function years(FishLease $lease): array
    {
        $out = [];
        $row = fn (string $day) => (int) substr($day, 0, 4);
        $dues = self::dues($lease);
        $shown = array_column($dues, 'on');

        foreach ($dues as $d) {
            $y = $row($d['on']);
            $out[$y] ??= ['due' => 0, 'written' => 0, 'left' => 0];
            $out[$y]['due'] += $d['due'];
            $out[$y]['written'] += $d['written'];
            $out[$y]['left'] += $d['left'];
        }
        foreach (self::vouchers($lease) as $v) {
            $due = (string) $v->metaValue('fish_lease.due');

            // Also what was paid ahead for a day that is far off, or that fell away when the pond went back or was renewed: the money was given.
            if (! in_array($due, $shown, true)) {
                $y = $row($due === '' ? $v->voucher_date->toDateString() : $due);
                $out[$y] ??= ['due' => 0, 'written' => 0, 'left' => 0];
                $out[$y]['written'] += (int) $v->total_paisa;
            }
        }

        ksort($out);

        return $out;
    }

    /** Vouchers of the money of this lease that stand, newest first. @return Collection<int, Voucher> */
    public static function vouchers(FishLease $lease): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $lease->business_id)->where('voucher_type', 'expense')->where('status', Voucher::POSTED)->whereRaw("meta->'fish_lease'->>'id' = ?", [(string) $lease->getKey()])->orderByDesc('voucher_date')->orderByDesc('created_at')->get();
    }

    /**
     * Money of the lease, all or a part of one day of it: paid now, or
     * written as owed to the owner of the pond.
     *
     * $data: form_key, day, due (one of dues(), or null: outside the days, such as a settling of accounts), amount_paisa, pay (now|due), payment_account_id, note.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PondException due, over, account, amount
     */
    public static function pay(FishLease $lease, array $data, ?string $userId): Voucher
    {
        return DB::transaction(function () use ($lease, $data, $userId) {
            $row = self::hold($lease)->load('ponds.unit.asset');
            $business = Business::query()->findOrFail($row->business_id);
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('client_uuid', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $amount = (int) $data['amount_paisa'];
            $due = ($data['due'] ?? null) ?: null;
            $row->state === FishLease::CANCELLED && throw new PondException('lease_over', [], 'form');
            $amount > 0 || throw new PondException('amount', [], 'amount');

            if ($due !== null) {
                $of = collect(self::dues($row, max($due, PondSettings::today())))->firstWhere('on', $due) ?? throw new PondException('due', [], 'due');
                $amount <= $of['left'] || throw new PondException('over', ['left' => Money::show($of['left'])], 'amount');
            }
            if (($data['pay'] ?? 'now') === 'now' && blank($data['payment_account_id'] ?? null)) {
                throw new PondException('account', [], 'payment_account_id');
            }

            $heading = (string) (Account::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('code', PondSettings::leaseAccount($business))->value('id') ?? throw new PondException('heading', [], 'form'));
            $lines = [];

            foreach (Records::split($amount, $row->ponds->map(fn (FishLeasePond $p) => max(0, (int) $p->amount_paisa))->all()) as $i => $paisa) {
                $paisa > 0 && $lines[] = ['account_id' => $heading, 'amount_paisa' => $paisa, 'asset_id' => (string) $row->ponds[$i]->unit->asset_id, 'description' => mb_substr($row->ponds[$i]->unit->asset->name, 0, 200)];
            }

            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => (string) $row->party_id, 'asset_id' => count($lines) === 1 ? $lines[0]['asset_id'] : null, 'client_uuid' => $data['form_key'], 'fish_lease' => ['id' => (string) $row->getKey(), 'due' => (string) $due],
                'notes' => mb_substr(implode(', ', array_filter([(string) __('fish_leases.voucher', ['ponds' => $row->pondNames(), 'day' => $due === null ? '' : Display::date(CarbonImmutable::parse($due))], 'bn'), $data['note'] ?? null])), 0, 300),
                'lines' => $lines, 'payments' => ($data['pay'] ?? 'now') === 'now' ? [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $amount]] : [],
            ], $userId);
            self::settle($row, $due);

            return $voucher;
        });
    }

    /** Money written wrongly goes back. */
    public static function takeBack(FishLease $lease, string $voucherId, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($lease, $voucherId, $reason, $userId) {
            $row = self::hold($lease);
            $voucher = self::vouchers($row)->firstWhere('id', $voucherId) ?? throw new PondException('gone', [], 'reason');
            Vouchers::reverse($voucher, $reason, $userId);
            self::settle($row, (string) $voucher->metaValue('fish_lease.due') ?: null);
        });
    }

    /** A voucher of a lease was corrected on its own page: the new one is for the same day. For Vouchers::correct(). */
    public static function follow(Voucher $old, Voucher $new): void
    {
        if ($old->metaValue('fish_lease') === null) {
            return;
        }

        CategoryVouchers::keepMark('fish_lease', $old, $new);
        LeaseKeeper::afterReverse($new);
    }

    /** Marks of the schedule follow the books: a day that is written whole is done, else it is open. Also called when a voucher is reversed elsewhere (LeaseKeeper). */
    public static function settle(FishLease $lease, ?string $due): void
    {
        if ($due === null || $lease->schedule_id === null) {
            return;
        }

        $whole = (int) self::vouchers($lease)->filter(fn (Voucher $v) => (string) $v->metaValue('fish_lease.due') === $due)->sum('total_paisa') >= $lease->amount_paisa;
        $day = CarbonImmutable::parse($due);
        // The schedule counts whole months, so a day at the end of a month may lie a little beside it.
        $mark = ScheduleOccurrence::query()->withoutGlobalScope('business')->where('schedule_id', $lease->schedule_id)->whereBetween('due_on', [$day->subDays(4)->toDateString(), $day->addDays(4)->toDateString()])->first();

        if ($mark === null || $mark->status === ScheduleOccurrence::SKIPPED) {
            return;
        }
        if ($whole && $mark->isOpen()) {
            ScheduleEngine::markDone($mark);
        } elseif (! $whole && $mark->status === ScheduleOccurrence::DONE) {
            $mark->forceFill(['status' => ScheduleEngine::reopenStatus($mark->due_on->toDateString()), 'done_on' => null])->save();
            $lease->schedule && ScheduleEngine::refreshNextDue($lease->schedule);
        }
    }

    /**
     * The ponds go back to their owner. What was still to be paid stays on
     * the page of the lease; with $close the ponds leave the list.
     *
     * @throws PondException lease_over, day, pond_running
     */
    public static function giveBack(FishLease $lease, string $on, bool $close, ?string $userId): void
    {
        DB::transaction(function () use ($lease, $on, $close) {
            $row = self::hold($lease)->load('ponds.unit.asset');
            $row->isRunning() || throw new PondException('lease_over', [], 'on');
            ($on >= $row->from_on->toDateString() && $on <= PondSettings::today()) || throw new PondException('day', ['day' => Display::date($row->from_on)], 'on');

            if ($close) {
                foreach ($row->ponds as $p) {
                    DB::table('livestock_batches')->where('running_pond_id', $p->livestock_unit_id)->exists() && throw new PondException('pond_running', ['name' => $p->unit->asset->name], 'on');
                }
            }

            self::end($row, FishLease::RETURNED, $on);

            foreach ($row->ponds as $p) {
                Ponds::held($p->unit, null, null);
                $close && Ponds::close($p->unit, (string) __('fish_leases.closed', [], 'bn'), $on);
            }

            Audit::record('agri.fishery.lease.returned', $row, summary: self::said('returned', $row), meta: ['on' => $on], business: (string) $row->business_id);
        });
    }

    /** Written by mistake: only while no money stands on it. @throws PondException has_money, lease_over */
    public static function cancel(FishLease $lease, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($lease, $reason) {
            $row = self::hold($lease)->load('ponds.unit.asset');
            $row->isRunning() || throw new PondException('lease_over', [], 'reason');
            self::vouchers($row)->isEmpty() || throw new PondException('has_money', [], 'reason');
            self::end($row, FishLease::CANCELLED, $row->from_on->toDateString());
            $row->ponds->each(fn (FishLeasePond $p) => Ponds::held($p->unit, null, null));
            Audit::record('agri.fishery.lease.cancelled', $row, summary: self::said('cancelled', $row), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** Days money is due on, from the first one of these books to the last day of the lease. @return list<string> */
    public static function days(FishLease $lease): array
    {
        if ($lease->state === FishLease::CANCELLED) {
            return [];
        }

        $last = $lease->lastDay();

        return array_values(array_filter(LeaseTerms::periodDates($lease->from_on->toDateString(), $lease->to_on?->toDateString(), (string) $lease->freq, (string) $lease->timing), fn (string $d) => $d >= $lease->first_due_on->toDateString() && ($last === null || $d <= $last)));
    }

    /** "running", "ending" (within 30 days) or "ended" (the last day is over, not renewed yet); else its state. */
    public static function state(FishLease $lease, ?string $today = null): string
    {
        if (! $lease->isRunning() || $lease->to_on === null) {
            return $lease->state;
        }

        $today = CarbonImmutable::parse($today ?? PondSettings::today());
        $to = CarbonImmutable::parse($lease->to_on->toDateString());

        return $today->gt($to) ? 'ended' : ($today->diffInDays($to) <= (int) PondSettings::get('end_days') ? 'ending' : FishLease::RUNNING);
    }

    // ------------------------------------------------------------------ steps

    /** Hold the business, then the row. */
    private static function hold(FishLease $lease): FishLease
    {
        DB::table('businesses')->where('id', $lease->business_id)->lockForUpdate()->value('id');

        return FishLease::query()->withoutGlobalScope('business')->whereKey($lease->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function end(FishLease $lease, string $state, string $on): void
    {
        $lease->schedule !== null && LeaseTerms::close($lease->schedule, $state);
        $lease->forceFill(['state' => $state, 'ended_on' => $on])->save();
        FishLeasePond::query()->withoutGlobalScope('business')->where('fish_lease_id', $lease->getKey())->update(['running_pond_id' => null]);
    }

    /** The reminder: one schedule for the whole lease, on its first pond. */
    private static function plan(FishLease $lease): void
    {
        if (! LeaseTerms::available()) {
            return;
        }

        $to = $lease->to_on;
        $schedule = LeaseTerms::save($lease->ponds->first()->unit->asset, [
            'title' => (string) __('fish_leases.schedule', ['ponds' => $lease->pondNames()], 'bn'), 'party_id' => (string) $lease->party_id, 'more' => ['fish_lease_id' => (string) $lease->getKey()],
            'rent_amount_paisa' => (int) $lease->amount_paisa, 'rent_freq' => (string) $lease->freq, 'rent_timing' => (string) $lease->timing, 'next_due_on' => $lease->first_due_on->toDateString(), 'remind_before_days' => (int) $lease->remind_days,
            // Money in advance is due on days of the lease only, not on the day after it.
            'lease_to' => $to === null ? null : ($lease->timing === 'advance' ? $to->copy()->subDay()->toDateString() : $to->toDateString()),
        ]);
        $lease->forceFill(['schedule_id' => $schedule->getKey()])->save();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws PondException to_needed, to_before */
    private static function terms(array $data): array
    {
        $to = ($data['to_on'] ?? null) ?: null;

        if ($to === null && $data['freq'] === 'whole_term') {
            throw new PondException('to_needed', [], 'to_on');
        }
        if ($to !== null && $to < $data['from_on']) {
            throw new PondException('to_before', [], 'to_on');
        }

        return ['from_on' => $data['from_on'], 'to_on' => $to, 'freq' => $data['freq'], 'timing' => $data['timing'], 'amount_paisa' => (int) $data['amount_paisa'], 'remind_days' => (int) ($data['remind_days'] ?? PondSettings::get('remind_days')), 'note' => ($data['note'] ?? null) ?: null];
    }

    /** The first day of the lease's own days on or after the one he gave. @param array<string, mixed> $data @throws PondException first_due */
    private static function firstDue(array $data): string
    {
        self::terms($data);
        $from = ($data['first_due_on'] ?? null) ?: $data['from_on'];
        $to = ($data['to_on'] ?? null) ?: null;

        foreach (LeaseTerms::periodDates($data['from_on'], $to, $data['freq'], $data['timing']) as $day) {
            if ($day >= $from && ($to === null || $day <= $to)) {
                return $day;
            }
        }

        throw new PondException('first_due', [], 'first_due_on');
    }

    /** @param list<string> $ids @return Collection<string, LivestockUnit> by id, held @throws PondException ponds */
    private static function units(Business $business, array $ids): Collection
    {
        $all = Ponds::all($business)->toBase()->keyBy(fn (LivestockUnit $u) => (string) $u->getKey())->only($ids);

        if ($ids === [] || $all->count() !== count($ids)) {
            throw new PondException('ponds', [], 'ponds');
        }

        $all->each(fn (LivestockUnit $u) => Heads::lock($u));

        return $all;
    }

    /** The owner of the pond: chosen, or a new name with the role landlord. @param array<string, mixed> $data @throws PondException party */
    private static function party(Business $business, array $data): string
    {
        $party = filled($data['party_id'] ?? null) ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['party_id']) : null;
        $name = trim((string) ($data['party_name'] ?? ''));

        if ($party === null && $name !== '') {
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

            if ($party === null) {
                $party = new Party(['name' => $name]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: (string) __('fish_leases.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'fish_lease'], business: $business);
            }
        }
        if ($party === null) {
            throw new PondException('party', [], 'party_id');
        }

        CategoryVouchers::giveRole((string) $party->getKey(), 'landlord');

        return (string) $party->getKey();
    }

    private static function said(string $what, FishLease $lease): string
    {
        return (string) __('fish_leases.audit.'.$what, ['ponds' => $lease->loadMissing('ponds.unit.asset')->pondNames()], 'bn');
    }
}
