<?php

namespace App\Modules\RentAdvances\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentCharges\Support\ChargeBook;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M55.05 The last account of a tenant who leaves: what is not billed yet, what
 * is owed, the advance held, and who gets how much. One press writes it: the
 * rent that is owed goes off the advance first, then the rest is given back or
 * taken, as much as was really paid now; what is left stays open and on the
 * list. Nothing is kept here: the entries carry the mark "settle". Added by
 * hand (batch 34).
 */
final class Settlement
{
    /**
     * How it stands now. use = goes off the advance; back = the tenant gets;
     * more = the tenant still pays. All in paisa.
     *
     * @return array{day: string, missing: list<string>, longer: list<array{bill: RentBill, month: string, days: int, whole: int, part: int}>, open: list<array<string, mixed>>, repairs: list<array<string, mixed>>, due: int, held: int, use: int, back: int, more: int}
     */
    public static function of(RentTenancy $tenancy): array
    {
        $day = $tenancy->until_on?->toDateString() ?? RentSettings::today();
        [$due, $held] = [RentBooks::due($tenancy), RentBooks::advance($tenancy)];
        $use = max(0, min($due, $held));

        return ['day' => $day, 'missing' => class_exists(RentBills::class) ? RentBills::missing($tenancy, $day) : [], 'longer' => class_exists(RentBills::class) ? self::longer($tenancy) : [], 'open' => class_exists(RentBills::class) ? RentBills::open($tenancy) : [], 'repairs' => class_exists(Repairs::class) ? Repairs::forTenant($tenancy) : [],
            'due' => $due, 'held' => $held, 'use' => $use, 'back' => max(0, $held - $use) + max(0, -$due), 'more' => max(0, $due - $use)];
    }

    /**
     * Bills that ask for more days than he was here: made before somebody left within the month (days above 0), or for a
     * month after that (days 0). Only named; the landlord changes them or leaves them as they are.
     *
     * @return list<array{bill: RentBill, month: string, days: int, whole: int, part: int}> whole = the rent on the bill, part = the rent of his days
     */
    private static function longer(RentTenancy $tenancy): array
    {
        if ($tenancy->until_on === null) {
            return [];
        }

        return RentBills::of($tenancy)->where('kind', RentBill::MONTH)->where('month', '>=', $tenancy->until_on->format('Y-m'))->sortBy('month')->map(function (RentBill $bill) use ($tenancy) {
            [$from, , $days, $of] = Proposal::span($tenancy, $bill->month);
            $rent = (int) collect($bill->content()['lines'])->where('kind', 'rent')->sum('paisa');

            return ['bill' => $bill, 'month' => $bill->month, 'days' => $days, 'whole' => $rent, 'part' => $days === 0 ? 0 : ChargeBook::part(Agreements::rentOn($tenancy, $from) ?? $rent, $days, $of), 'all' => $days === $of];
        })->filter(fn (array $l) => $l['days'] === 0 || (! $l['all'] && $l['whole'] > $l['part']))->map(fn (array $l) => array_diff_key($l, ['all' => 1]))->values()->all();
    }

    /**
     * Writes it in one step.
     *
     * @param  array<string, mixed>  $data  due, held (as the page showed them, paisa), now (paisa given back or taken now, null = all), account_id, day, words, form_key
     * @return Collection<int, Voucher> what was written
     *
     * @throws RentException changed, nothing, too_much, account
     */
    public static function settle(RentTenancy $tenancy, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($tenancy, $data, $userId) {
            $business = Business::query()->findOrFail($tenancy->business_id);
            RentSettings::lock($business);
            $key = fn (string $step) => (string) Uuid::uuid5(strtolower((string) $data['form_key']), $step);
            $keys = array_map($key, ['use', 'back', 'ahead', 'more']);
            $done = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('client_uuid', $keys)->get();

            // The form sent twice.
            if ($done->isNotEmpty()) {
                return $done;
            }

            $s = self::of($tenancy);
            [$s['due'], $s['held']] === [(int) $data['due'], (int) $data['held']] || throw self::no('changed');
            $s['due'] === 0 && $s['held'] === 0 && throw self::no('nothing');
            $all = $s['back'] + $s['more'];
            $now = $data['now'] ?? $all;
            $now > $all && throw self::no('too_much', [], 'now');
            $now > 0 && blank($data['account_id'] ?? null) && throw self::no('account', [], 'account_id');
            $with = fn (string $step) => ['day' => $data['day'], 'words' => $data['words'] ?? null, 'account_id' => $data['account_id'] ?? null, 'form_key' => $key($step), 'meta' => ['settle' => true]];
            $made = collect();
            $s['use'] > 0 && $made->push(RentEntries::setOff($tenancy, $s['use'], $with('use'), $userId));

            if ($s['more'] > 0) {
                $now > 0 && $made->push(RentEntries::take($tenancy, $now, $with('more'), $userId));
            } else {
                $rest = min($now, $s['held'] - $s['use']);
                $rest > 0 && $made->push(RentEntries::advanceBack($tenancy, $rest, $with('back'), $userId));
                // What was paid ahead is the tenant's as well.
                $now - $rest > 0 && $made->push(RentEntries::back($tenancy, $now - $rest, $with('ahead'), $userId));
            }

            $made->isEmpty() && throw self::no('nothing', [], 'now');
            Audit::record('home.rent.settled', $tenancy, summary: __('rent_advances.audit.settled', ['unit' => $tenancy->unit->fullLabel()], 'bn'), meta: ['entries' => $made->count(), 'open' => $now < $all], business: $business);

            return $made;
        });
    }

    /**
     * What was settled, for the page and the paper; null while nothing was.
     *
     * @return array{held: int, due: int, used: int, back: int, taken: int, held_after: int, due_after: int, day: string, numbers: list<string>}|null
     */
    public static function done(RentTenancy $tenancy): ?array
    {
        $ids = Voucher::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->where('party_id', $tenancy->party_id)->where('asset_id', $tenancy->unit_id)->where('status', Voucher::POSTED)
            ->where('meta->settle', true)->where('meta->tenancy_id', (string) $tenancy->getKey())->pluck('id')->map(strval(...))->flip();

        if ($ids->isEmpty()) {
            return null;
        }

        $moves = collect(RentBooks::moves($tenancy));
        $ours = $moves->filter(fn (array $m) => $ids->has((string) $m['voucher_id']))->values();
        $sum = fn (string $type, string $side) => abs((int) $ours->where('type', $type)->sum($side));
        [$held, $due] = [RentBooks::advance($tenancy), RentBooks::due($tenancy)];

        // Before = as it stands now without the entries of the settlement; a bill written after it counts in.
        return ['held' => $held - (int) $ours->sum('advance'), 'due' => $due - (int) $ours->sum('due'), 'used' => $sum('rent_set_off', 'advance'), 'back' => $sum('rent_advance_back', 'advance') + $sum('rent_back', 'due'), 'taken' => $sum('rent_take', 'due'),
            'held_after' => $held, 'due_after' => $due, 'day' => (string) $ours->max('day'), 'numbers' => $ours->pluck('number')->filter()->map(strval(...))->values()->all()];
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_advances');
    }
}
