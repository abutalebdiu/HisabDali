<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\RegularDues\Support\DuePlans;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M50.02 A single due for all, some or one flat: a repair of the lift, water,
 * the community hall. Each flat has its own agreement of DuePlans; those of
 * one levy carry its id in their notes ("levy:<id>"), and nothing else is
 * kept. What came for it is worked out from the ledger. Added by hand
 * (batch 31).
 */
final class Levies
{
    /** @param iterable<Flat> $flats @param array<string, int> $paisaByFlat @throws FlatException see Charges::extra() */
    public static function make(Business $business, iterable $flats, array $paisaByFlat, string $day, string $title, ?string $fundId, string $userId, ?string $key = null): string
    {
        return DB::transaction(function () use ($business, $flats, $paisaByFlat, $day, $title, $fundId, $userId, $key) {
            Flats::lock($business);
            $id = strtolower($key ?? (string) Str::uuid());

            if (self::plans($business, $id)->isNotEmpty()) {
                return $id;
            }

            $title = trim($title);
            $title === '' && throw Charges::no('title', [], 'title');

            if ($fundId !== null && ! (Funds::on($business) && Str::isUuid($fundId) && Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->whereKey($fundId)->exists())) {
                throw Charges::no('fund', [], 'fund_id');
            }

            $n = 0;

            foreach (collect($flats)->sortBy(fn (Flat $f) => (string) $f->getKey()) as $flat) {
                $sum = (int) ($paisaByFlat[(string) $flat->getKey()] ?? 0);

                if ($sum === 0) {
                    continue;
                }

                ($flat->isActive() && (string) $flat->business_id === (string) $business->getKey()) || throw Charges::no('not_flat', [], 'pick');
                Rates::most($flat, $sum);
                DuePlans::once($business, DuePlans::EXTRA, $flat->asset, $sum, $day, $title, $userId, ['series' => $fundId ?? Charges::MAIN, 'notes' => 'levy:'.$id]);
                $n++;
            }

            $n === 0 && throw Charges::no('nobody', [], 'pick');
            Audit::record('community.building.charge.levy', $business, summary: __('flat_charges.audit.levy', ['title' => $title, 'n' => Display::number($n)], 'bn'), meta: ['levy' => $id, 'flats' => $n, 'day' => $day], business: $business);

            return $id;
        });
    }

    /**
     * All levies, the newest first, with what was asked for and what came.
     *
     * @return Collection<int, object{id: string, title: string, day: string, fund_id: ?string, flats: int, asked: int, came: int, left: int, open: int, rows: Collection}>
     *                                                                                                                                                       open = flats that have not paid all; rows: flat_id, plan, amount, left (still to pay), off
     */
    public static function all(Business $business): Collection
    {
        return self::sum($business, DuePlans::of($business, DuePlans::EXTRA)->filter(fn (Schedule $s) => self::idOf($s) !== null || str_starts_with((string) $s->notes, 'part:')));
    }

    /** One levy, or null. */
    public static function find(Business $business, string $id): ?object
    {
        return self::all($business)->first(fn (object $l) => $l->id === strtolower($id));
    }

    /**
     * Written by mistake: for one flat, or for all of them. Only while no
     * money of a flat was laid on it: else undo the payment, or let it off.
     *
     * @throws FlatException no_day, levy_paid
     */
    public static function cancel(Business $business, string $id, ?string $flatId, string $reason): int
    {
        return DB::transaction(function () use ($business, $id, $flatId, $reason) {
            Flats::lock($business);
            $levy = self::find($business, $id) ?? throw Charges::no('no_day');
            $rows = $levy->rows->when($flatId !== null, fn (Collection $c) => $c->where('flat_id', $flatId));
            $rows->isEmpty() && throw Charges::no('no_day');
            $paid = $rows->filter(fn (object $r) => $r->came > 0 || $r->off !== null);

            if ($paid->isNotEmpty()) {
                $names = Flat::query()->withoutGlobalScope('business')->whereIn('asset_id', $paid->pluck('flat_id'))->get();
                throw Charges::no('levy_paid', ['flats' => Flats::sorted($names)->map(fn (Flat $f) => $f->label())->implode(', ')], 'reason');
            }

            $plans = self::plans($business, $id)->keyBy(fn (Schedule $s) => (string) $s->getKey());
            $rows->each(fn (object $r) => DuePlans::cancel($plans[$r->plan]));
            Audit::record('community.building.charge.levy_cancelled', $business, summary: __('flat_charges.audit.levy_cancelled', ['title' => $levy->title, 'n' => Display::number($rows->count())], 'bn'), meta: ['levy' => $levy->id, 'flats' => $rows->count(), 'reason' => $reason], business: $business);

            return $rows->count();
        });
    }

    public static function idOf(Schedule $plan): ?string
    {
        return str_starts_with((string) $plan->notes, 'levy:') ? substr((string) $plan->notes, 5) : null;
    }

    // ------------------------------------------------------------------ steps

    /** @return Collection<int, Schedule> */
    private static function plans(Business $business, string $id): Collection
    {
        return DuePlans::of($business, DuePlans::EXTRA)->filter(fn (Schedule $s) => self::idOf($s) === $id)->values();
    }

    /** @param Collection<int, Schedule> $plans */
    private static function sum(Business $business, Collection $plans): Collection
    {
        if ($plans->isEmpty()) {
            return collect();
        }

        // Up to the last day of any of them, so that a due of next month is open and not left out.
        $states = Charges::states($business, $plans->map(fn (Schedule $s) => (string) $s->asset_id)->unique()->values()->all(), (string) $plans->max(fn (Schedule $s) => $s->starts_on->toDateString()));
        $left = [];

        foreach ($states as $state) {
            foreach ($state['unpaid'] as $u) {
                $left[$u['plan']] = ($left[$u['plan']] ?? 0) + $u['left'];
            }
        }

        $parts = $plans->filter(fn (Schedule $s) => self::idOf($s) === null)->keyBy(fn (Schedule $s) => explode(':', (string) $s->notes)[1]);

        return $plans->filter(fn (Schedule $s) => self::idOf($s) !== null)->groupBy(fn (Schedule $s) => (string) self::idOf($s))->map(function (Collection $own, string $id) use ($left, $parts) {
            $rows = $own->map(function (Schedule $s) use ($left, $parts) {
                $off = ((array) (((array) $s->getAttribute('attributes'))['let_off'] ?? []))[$s->starts_on->toDateString()] ?? null;
                $part = $parts->get((string) $s->getKey());
                $amount = $off === null ? (int) $s->amount_paisa : (int) $part?->amount_paisa;
                $open = $left[(string) ($off === null ? $s->getKey() : $part?->getKey())] ?? 0;

                return (object) ['flat_id' => (string) $s->asset_id, 'plan' => (string) $s->getKey(), 'amount' => $amount, 'left' => $open, 'came' => $amount - $open, 'off' => $off];
            })->values()->toBase();
            $first = $own->first();
            $series = DuePlans::series($first);

            return (object) ['id' => $id, 'title' => (string) $first->title, 'day' => $first->starts_on->toDateString(), 'fund_id' => $series === Charges::MAIN ? null : $series, 'flats' => $rows->count(),
                'asked' => (int) $rows->sum('amount'), 'came' => (int) $rows->sum('came'), 'left' => (int) $rows->sum('left'), 'open' => $rows->where('left', '>', 0)->count(), 'rows' => $rows];
        })->sortByDesc('day')->values()->toBase();
    }
}
