<?php

namespace App\Modules\TravelCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\TravelCosts\Models\TravelCost;
use App\Modules\TravelCosts\Models\TravelCostBack;
use App\Modules\TravelCosts\Models\TravelCostDone;
use App\Modules\TravelCosts\Models\TravelCostPlan;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M44.05 The costs of a group; the only writer of travel_costs,
 * travel_cost_backs, travel_cost_plans and travel_cost_dones.
 *
 *   add      travel_cost       Dr 1160 while the group has not left, 5961 to 5963 after it, 5964 once it is cancelled / Cr money, Cr 2010 the supplier
 *   back     travel_cost_back  Dr money or 2010 what comes back, Dr 5964 what is lost / Cr where the cost stands
 *   settle   travel_cost_done  Dr 5961 to 5963 / Cr 1160, dated the day of departure like the income of the journey
 *
 * The voucher carries the operation of the group. There is at most one
 * travel_cost_done for a group: settle() writes it anew when a cost from
 * before the journey is taken back later, and takes it back when the group
 * is set back. The row of the group is always locked first. [Accounts and
 * the day: to confirm with the accountant, G4.] Added by hand (batch 28).
 */
final class Costs
{
    public const TYPES = ['travel_cost', 'travel_cost_back', 'travel_cost_done'];

    /** Paid ahead for journeys, the costs by kind, lost on cancelled packages, owed to suppliers. */
    public const AHEAD = '1160';

    public const ACCOUNTS = ['tickets' => '5961', 'stay' => '5962', 'other' => '5963'];

    public const LOST = '5964';

    public const PAYABLE = '2010';

    /** @throws CostException form */
    public static function key(mixed $key): string
    {
        return is_string($key) && Str::isUuid($key) ? strtolower($key) : throw new CostException('form');
    }

    // --------------------------------------------------------------- writing

    /**
     * One cost of a group. The same form sent twice writes it once.
     *
     * @param  array<string, mixed>  $data  kind, party_id or supplier_name and supplier_mobile, what, people, each_paisa, total_paisa, paid_paisa (null = all of it without a supplier, nothing with one),
     *                                      account_id, day, note, form_key
     *
     * @throws CostException|VoucherException
     */
    public static function add(TravelGroup $group, array $data, string $userId): TravelCost
    {
        $key = self::key($data['form_key'] ?? null);

        return DB::transaction(function () use ($group, $data, $userId, $key) {
            $row = Groups::lock($group);
            $before = TravelCost::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $key)->first();

            if ($before !== null) {
                return $before;
            }

            $kind = in_array($data['kind'] ?? null, TravelCost::KINDS, true) ? $data['kind'] : throw new CostException('kind', [], 'kind');
            $people = (int) ($data['people'] ?? 0) ?: null;
            $each = (int) ($data['each_paisa'] ?? 0) ?: null;
            $total = (int) ($data['total_paisa'] ?? 0) ?: (int) $people * (int) $each;

            if ($total <= 0) {
                throw new CostException('sum', [], 'total');
            }
            if ($people !== null && $each !== null && $people * $each !== $total) {
                throw new CostException('sum_differs', ['amount' => Money::show($people * $each)], 'total');
            }

            $business = Business::query()->findOrFail($row->business_id);
            $party = self::supplier($business, $data);
            $paid = isset($data['paid_paisa']) ? (int) $data['paid_paisa'] : ($party === null ? $total : 0);

            if ($paid < 0 || $paid > $total) {
                throw new CostException('paid_more', ['amount' => Money::show($total)], 'paid');
            }
            if ($party === null && $paid < $total) {
                throw new CostException('supplier', [], 'party_id');
            }
            if ($paid > 0 && blank($data['account_id'] ?? null)) {
                throw new CostException('account', [], 'account_id');
            }

            $what = self::text($data['what'] ?? null, 150) ?? throw new CostException('what', [], 'what');
            $code = match (true) {
                $row->state === TravelGroup::CANCELLED => self::LOST, self::left($row) => self::ACCOUNTS[$kind], default => self::AHEAD
            };
            $lines = [self::line($business, $code, 'debit', $total, $what)];
            $paid > 0 && $lines[] = self::payment((string) $data['account_id'], $paid);
            $voucher = Vouchers::create($business, 'travel_cost', self::header($row, $data['day'] ?? TravelSettings::today(), $party?->getKey(), $what, $key), $lines, $userId);
            $cost = (new TravelCost)->forceFill([
                'business_id' => $row->business_id, 'group_id' => $row->getKey(), 'kind' => $kind, 'party_id' => $party?->getKey(), 'what' => $what, 'people' => $people, 'each_paisa' => $each, 'total_paisa' => $total,
                'spent_on' => $voucher->voucher_date->toDateString(), 'note' => self::text($data['note'] ?? null, 300), 'account' => $code, 'voucher_id' => $voucher->getKey(), 'form_key' => $key, 'created_by' => $userId,
            ]);
            $cost->save();

            return $cost->setRelation('group', $row)->setRelation('party', $party)->setRelation('voucher', $voucher);
        });
    }

    /**
     * What a supplier gives back of a cost, and what of it is lost. Without
     * an account the money goes to the account of the supplier. Once nothing
     * of the cost is left, what still comes back is taken off what was lost.
     *
     * @throws CostException|VoucherException
     */
    public static function back(TravelCost $cost, int $back, int $lost, ?string $accountId, string $day, ?string $reason, string $key, string $userId): TravelCostBack
    {
        $key = self::key($key);

        return DB::transaction(function () use ($cost, $back, $lost, $accountId, $day, $reason, $key, $userId) {
            $group = Groups::lock($cost->group()->firstOrFail());
            $before = TravelCostBack::query()->withoutGlobalScope('business')->where('business_id', $group->business_id)->where('form_key', $key)->first();

            if ($before !== null) {
                return (string) $before->cost_id === (string) $cost->getKey() ? $before : throw new CostException('form');
            }

            $row = TravelCost::query()->withoutGlobalScope('business')->whereKey($cost->getKey())->lockForUpdate()->firstOrFail()->load(['voucher', 'backs.voucher', 'party']);

            if (! $row->stands()) {
                throw new CostException('gone');
            }

            $sums = $row->sums();
            $fromLost = $sums['open'] <= 0;

            if ($back < 0 || $lost < 0 || $back + $lost <= 0) {
                throw new CostException('sum', [], 'back');
            }
            if ($fromLost && $lost > 0) {
                throw new CostException('nothing_open', [], 'lost');
            }
            if ($back + $lost > ($most = $fromLost ? $sums['lost'] : $sums['open'])) {
                throw new CostException('back_more', ['amount' => Money::show(max(0, $most))], $lost > $most ? 'lost' : 'back');
            }

            $accountId = blank($accountId) ? null : (string) $accountId;

            if ($back > 0 && $accountId === null && $row->party_id === null) {
                throw new CostException('back_account', [], 'account_id');
            }

            $business = Business::query()->findOrFail($group->business_id);
            $code = match (true) {
                $fromLost => self::LOST, self::left($group) => self::ACCOUNTS[$row->kind], default => self::AHEAD
            };
            $lines = [self::line($business, $code, 'credit', $back + $lost, $row->what)];
            $back > 0 && $accountId !== null && $lines[] = self::payment($accountId, $back);
            $lost > 0 && SystemAccounts::ensure($business, self::LOST);
            $reason = self::text($reason, 200);
            $voucher = Vouchers::create($business, 'travel_cost_back', ['ref_voucher_id' => (string) $row->voucher_id, 'meta' => ['lost_paisa' => $lost]] + self::header($group, $day, $row->party_id, trim($row->what.($reason === null ? '' : ', '.$reason)), $key), $lines, $userId);
            $made = (new TravelCostBack)->forceFill([
                'business_id' => $group->business_id, 'cost_id' => $row->getKey(), 'back_paisa' => $back, 'due_paisa' => $accountId === null ? $back : 0, 'lost_paisa' => $lost, 'day' => $voucher->voucher_date->toDateString(),
                'reason' => $reason, 'account' => $code, 'voucher_id' => $voucher->getKey(), 'form_key' => $key, 'created_by' => $userId,
            ]);
            $made->save();

            return $made;
        });
    }

    /** What the group is thought to cost. @param array<string, array{each_paisa: int, fixed_paisa: int}> $plan by kind */
    public static function plan(TravelGroup $group, array $plan): void
    {
        DB::transaction(function () use ($group, $plan) {
            $row = Groups::lock($group)->load('operation');
            $have = self::planOf($row);
            [$was, $now] = [[], []];

            foreach (TravelCost::KINDS as $kind) {
                $new = ['each_paisa' => max(0, (int) ($plan[$kind]['each_paisa'] ?? 0)), 'fixed_paisa' => max(0, (int) ($plan[$kind]['fixed_paisa'] ?? 0))];
                TravelCostPlan::query()->withoutGlobalScope('business')->where('group_id', $row->getKey())->where('kind', $kind)->first()?->forceFill($new)->save()
                    ?? (new TravelCostPlan)->forceFill($new + ['business_id' => $row->business_id, 'group_id' => $row->getKey(), 'kind' => $kind])->save();

                foreach ($new as $part => $paisa) {
                    [$was[$kind.'.'.$part], $now[$kind.'.'.$part]] = [Money::toTaka($have[$kind][$part]), Money::toTaka($paisa)];
                }
            }

            if (($changes = Audit::compare($was, $now)) !== []) {
                Audit::record('service.travel.cost.planned', $row, summary: __('travel_costs.audit.planned', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: (string) $row->business_id);
            }
        });
    }

    /** @return array<string, array{each_paisa: int, fixed_paisa: int}> by kind */
    public static function planOf(TravelGroup $group): array
    {
        $rows = TravelCostPlan::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->get()->keyBy('kind');

        return collect(TravelCost::KINDS)->mapWithKeys(fn (string $k) => [$k => ['each_paisa' => (int) $rows->get($k)?->each_paisa, 'fixed_paisa' => (int) $rows->get($k)?->fixed_paisa]])->all();
    }

    // ----------------------------------------------------- the group moves on

    /**
     * Called by Groups::move after the bookings, in the same transaction and
     * with the group locked: when it leaves its costs are taken in, set back
     * they stand ahead again. A group is only cancelled when nothing is left
     * in 1160 for it.
     *
     * @throws TravelException|VoucherException
     */
    public static function groupMoved(TravelGroup $group, string $from, string $to, string $userId): void
    {
        if ($to === TravelGroup::CANCELLED && ($open = self::openAhead($group)) > 0) {
            throw new TravelException('costs_stand', ['amount' => Money::show($open)]);
        }

        if ($from === TravelGroup::ACTIVE && $to === TravelGroup::TRAVELLING) {
            self::settle($group, $userId);
        } elseif ($from === TravelGroup::TRAVELLING && $to === TravelGroup::ACTIVE) {
            if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner() && TravelCostDone::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->exists()) {
                throw new VoucherException('owner_must_reverse', (string) __('vouchers.owner_must_reverse'));
            }

            self::settle($group, $userId);
        }
    }

    /**
     * Brings 1160 and the cost accounts of a group to where they belong: a
     * group that left has nothing ahead, one that has not left has nothing
     * among the costs. Nothing is written when it is so already. The group
     * must be locked.
     */
    public static function settle(TravelGroup $group, string $userId): void
    {
        $left = self::left($group);
        $move = array_filter(array_map(fn (array $s) => $left ? $s['ahead'] : -$s['direct'], self::raw($group)), fn (int $n) => $n !== 0);
        $done = TravelCostDone::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->lockForUpdate()->first();

        if (($done === null && $move === []) || ($done !== null && self::same($done->sums, $move))) {
            return;
        }

        if ($done !== null) {
            $voucher = $done->voucher;
            // The row first: the keeper refuses to take back a voucher that still stands for the group.
            $done->delete();
            $voucher?->isPosted() && Vouchers::reverse($voucher, (string) __('travel_costs.settled_anew', [], 'bn'), $userId);
        }
        if ($move === []) {
            return;
        }

        $business = Business::query()->findOrFail($group->business_id);
        $lines = [];

        foreach ($move as $kind => $paisa) {
            $lines[] = self::line($business, self::ACCOUNTS[$kind], $paisa > 0 ? 'debit' : 'credit', abs($paisa));
        }

        $net = array_sum($move);
        $net !== 0 && $lines[] = self::line($business, self::AHEAD, $net > 0 ? 'credit' : 'debit', abs($net));
        // The day of departure, as its income; books that are closed up to that day: today.
        $today = TravelSettings::today();
        $day = min($today, $group->departs_on->toDateString());
        $day = filled($closed = $business->getAttribute('lock_date')) && $day <= CarbonImmutable::parse($closed)->toDateString() ? $today : $day;
        $voucher = Vouchers::create($business, 'travel_cost_done', self::header($group, $day, null, null, null), $lines, $userId);
        (new TravelCostDone)->forceFill(['business_id' => $group->business_id, 'group_id' => $group->getKey(), 'voucher_id' => $voucher->getKey(), 'sums' => $move])->save();
    }

    /** What stands ahead for a group that has not left, and has to be settled before it can be cancelled. */
    public static function openAhead(TravelGroup $group): int
    {
        return (int) array_sum(array_column(self::raw($group), 'ahead'));
    }

    // --------------------------------------------------------------- reading

    /**
     * Costs of groups with a few queries for a whole page, in paisa: by kind
     * (ahead or taken in, whichever it is now), lost, the sum of both, what
     * is still owed to suppliers for it, and how many costs stand.
     *
     * @param  iterable<TravelGroup>  $groups  of one business
     * @return array<string, array{kinds: array{tickets: int, stay: int, other: int}, cost: int, lost: int, total: int, owed: int, count: int}> by group id
     */
    public static function figures(iterable $groups): array
    {
        $groups = collect($groups);
        $ids = $groups->map(fn (TravelGroup $g) => (string) $g->getKey())->all();
        $out = array_fill_keys($ids, ['kinds' => array_fill_keys(TravelCost::KINDS, 0), 'cost' => 0, 'lost' => 0, 'total' => 0, 'owed' => 0, 'count' => 0]);

        if ($ids === []) {
            return [];
        }

        foreach (self::costsOf($ids)->groupBy('c.group_id', 'c.kind')->selectRaw('c.group_id, c.kind, count(*) as n, coalesce(sum(c.total_paisa) filter (where c.account <> ?), 0) as cost, coalesce(sum(c.total_paisa) filter (where c.account = ?), 0) as lost', [self::LOST, self::LOST])->get() as $r) {
            $out[$r->group_id]['kinds'][$r->kind] += (int) $r->cost;
            $out[$r->group_id]['lost'] += (int) $r->lost;
            $out[$r->group_id]['count'] += (int) $r->n;
        }

        foreach (self::backsOf($ids)->groupBy('c.group_id', 'c.kind')->selectRaw('c.group_id, c.kind, coalesce(sum(b.back_paisa + b.lost_paisa) filter (where b.account <> ?), 0) as off, coalesce(sum(b.lost_paisa), 0) - coalesce(sum(b.back_paisa) filter (where b.account = ?), 0) as lost', [self::LOST, self::LOST])->get() as $r) {
            $out[$r->group_id]['kinds'][$r->kind] -= (int) $r->off;
            $out[$r->group_id]['lost'] += (int) $r->lost;
        }

        foreach (self::owed((string) $groups->first()->business_id, $ids) as $id => $paisa) {
            $out[$id]['owed'] = $paisa;
        }

        return array_map(fn (array $f) => ['cost' => $cost = (int) array_sum($f['kinds']), 'total' => $cost + $f['lost']] + $f, $out);
    }

    /**
     * What is still owed to suppliers for the costs of each group. Money given
     * to a supplier settles the oldest first, whatever it was given for; what
     * the supplier gives back of a cost comes off that cost.
     *
     * @param  list<string>  $groupIds
     * @return array<string, int> by group id
     */
    public static function owed(string $businessId, array $groupIds): array
    {
        $today = TravelSettings::today();
        $parties = self::costsOf($groupIds)->whereNotNull('c.party_id')->distinct()->pluck('c.party_id')->all();

        if ($parties === []) {
            return [];
        }

        $given = DB::table('travel_cost_backs as b')->join('vouchers as v', 'v.id', '=', 'b.voucher_id')->join('travel_costs as c', 'c.id', '=', 'b.cost_id')->where('b.business_id', $businessId)->where('v.status', Voucher::POSTED)->groupBy('c.voucher_id')->selectRaw('c.voucher_id, sum(b.due_paisa) as due');
        // A reversed entry and its reversal are both left out.
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoinSub($given, 'g', 'g.voucher_id', '=', 'e.voucher_id')
            ->where('l.business_id', $businessId)->where('a.code', self::PAYABLE)->whereIn('l.party_id', $parties)->where('l.entry_date', '<=', $today)->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->selectRaw('e.voucher_id, l.credit - least(l.credit, coalesce(g.due, 0)) as owes, sum(l.debit - least(l.credit, coalesce(g.due, 0))) over (partition by l.party_id) as paid, sum(l.credit - least(l.credit, coalesce(g.due, 0))) over (partition by l.party_id order by l.entry_date, e.posted_at, l.line_no, l.id) as upto');

        return DB::query()->fromSub($lines, 'x')->join('travel_costs as c', 'c.voucher_id', '=', 'x.voucher_id')->whereIn('c.group_id', $groupIds)->whereRaw('x.owes > 0 and x.upto > x.paid')
            ->groupBy('c.group_id')->selectRaw('c.group_id, sum(least(x.owes, x.upto - x.paid)) as owed')->pluck('owed', 'group_id')->map(fn ($n) => (int) $n)->all();
    }

    /** The owner deletes the account: words and notes of the closed agencies go, the sums stay in the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('travel_costs')->whereIn('business_id', $closed)->update(['what' => '-', 'note' => null, 'updated_at' => now()]);
        DB::table('travel_cost_backs')->whereIn('business_id', $closed)->whereNotNull('reason')->update(['reason' => null, 'updated_at' => now()]);
    }

    /** Has the journey begun (or is it over)? */
    public static function left(TravelGroup $group): bool
    {
        return in_array($group->state, [TravelGroup::TRAVELLING, TravelGroup::COMPLETED], true);
    }

    // ------------------------------------------------------------------ steps

    /** What the vouchers of costs put into 1160 and straight into the cost accounts, less what was taken out of each. @return array<string, array{ahead: int, direct: int}> by kind */
    private static function raw(TravelGroup $group): array
    {
        $out = array_fill_keys(TravelCost::KINDS, ['ahead' => 0, 'direct' => 0]);
        $ids = [(string) $group->getKey()];
        $rows = self::costsOf($ids)->where('c.account', '<>', self::LOST)->groupBy('c.kind', 'c.account')->selectRaw('c.kind, c.account, sum(c.total_paisa) as n')->get()
            ->concat(self::backsOf($ids)->where('b.account', '<>', self::LOST)->groupBy('c.kind', 'b.account')->selectRaw('c.kind, b.account, -sum(b.back_paisa + b.lost_paisa) as n')->get());

        foreach ($rows as $r) {
            $out[$r->kind][$r->account === self::AHEAD ? 'ahead' : 'direct'] += (int) $r->n;
        }

        return $out;
    }

    /** @param list<string> $groupIds */
    private static function costsOf(array $groupIds): Builder
    {
        return DB::table('travel_costs as c')->join('vouchers as v', 'v.id', '=', 'c.voucher_id')->whereIn('c.group_id', $groupIds)->where('v.status', Voucher::POSTED);
    }

    /** @param list<string> $groupIds */
    private static function backsOf(array $groupIds): Builder
    {
        return DB::table('travel_cost_backs as b')->join('vouchers as v', 'v.id', '=', 'b.voucher_id')->join('travel_costs as c', 'c.id', '=', 'b.cost_id')->whereIn('c.group_id', $groupIds)->where('v.status', Voucher::POSTED);
    }

    /** @param array<string, mixed> $a @param array<string, int> $b */
    private static function same(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return array_map('intval', $a) === $b;
    }

    /** One picked, one with the same name, or a new one; null when it was paid at once. @param array<string, mixed> $data */
    private static function supplier(Business $business, array $data): ?Party
    {
        if (filled($data['party_id'] ?? null)) {
            $party = Str::isUuid($data['party_id']) ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->find($data['party_id']) : null;
            $party ?? throw new CostException('supplier_gone', [], 'party_id');
            Suppliers::ensureRole($party);

            return $party;
        }

        $name = trim((string) ($data['supplier_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['travel.supplier:'.$business->getKey()]);

        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->first()
            ?? Suppliers::quickAdd($business, mb_substr($name, 0, 100), $data['supplier_mobile'] ?? null);
    }

    /** @return array<string, mixed> */
    private static function header(TravelGroup $group, string $day, ?string $partyId, ?string $words, ?string $key): array
    {
        return ['voucher_date' => $day, 'party_id' => $partyId, 'operation_id' => (string) $group->operation_id, 'client_uuid' => $key, 'notes' => mb_substr(implode(', ', array_filter([$group->name, $words])), 0, 200)];
    }

    /** @return array<string, mixed> */
    private static function line(Business $business, string $code, string $side, int $paisa, ?string $words = null): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'side' => $side, 'amount_paisa' => $paisa, 'description' => $words];
    }

    /** @return array<string, mixed> */
    private static function payment(string $accountId, int $paisa): array
    {
        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paisa];
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
