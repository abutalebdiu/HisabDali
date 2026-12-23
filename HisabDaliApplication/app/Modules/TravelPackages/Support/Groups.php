<?php

namespace App\Modules\TravelPackages\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.01 The only writer of travel_groups and travel_prices.
 *
 *  - seats taken come from the bookings (T2: Bookings::taken()), counted
 *    under lock() when it matters; never fewer seats than are taken;
 *  - a price row is never deleted, only not offered any more; bookings keep
 *    their own price;
 *  - the state is the state of the operation (type travel_group). move() calls
 *    TravelBookings\Support\Bookings::groupMoved(TravelGroup $group, string
 *    $from, string $to, string $userId) in the same transaction, after the
 *    state is written, when that method exists: there the journey becomes
 *    income (or is taken back), and an exception stops the whole step.
 *
 * Added by hand (batch 27).
 */
final class Groups
{
    /** The row anew and locked until the transaction ends. Call it before counting or giving seats. */
    public static function lock(TravelGroup $group): TravelGroup
    {
        return TravelGroup::query()->withoutGlobalScope('business')->whereKey($group->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Seats held by bookings that stand (waiting ones hold none). */
    public static function seatsTaken(TravelGroup $group): int
    {
        return self::taken([(string) $group->getKey()])[(string) $group->getKey()] ?? 0;
    }

    public static function seatsLeft(TravelGroup $group): int
    {
        return max(0, (int) $group->seats - self::seatsTaken($group));
    }

    /**
     * For lists, in one query: seats taken and people waiting.
     *
     * @param  iterable<TravelGroup>  $groups
     * @return array<string, array{seats: int, taken: int, left: int, waiting: int}>
     */
    public static function counts(iterable $groups): array
    {
        $groups = collect($groups);
        $ids = $groups->map(fn (TravelGroup $g) => (string) $g->getKey())->all();
        [$taken, $waiting] = [self::taken($ids), self::taken($ids, 'waiting')];

        return $groups->mapWithKeys(fn (TravelGroup $g) => [(string) $g->getKey() => [
            'seats' => (int) $g->seats, 'taken' => $n = $taken[(string) $g->getKey()] ?? 0, 'left' => max(0, (int) $g->seats - $n), 'waiting' => $waiting[(string) $g->getKey()] ?? 0,
        ]])->all();
    }

    /** Groups bookings can be taken for today, the next departure first; with package and offered prices. @return Collection<int, TravelGroup> */
    public static function open(Business $business): Collection
    {
        $today = TravelSettings::today();

        return TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->inState(TravelGroup::ACTIVE)->where('booking_open', true)
            ->where('departs_on', '>=', $today)->where(fn ($q) => $q->whereNull('book_until')->orWhere('book_until', '>=', $today))
            ->with(['package', 'operation', 'prices' => fn ($q) => $q->where('active', true)])->orderBy('departs_on')->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $data  name, departs_on, returns_on, seats, book_until, booking_open, notes, gather_at (UTC), gather_place, form_key, prices: list<{name, for_whom, takes_seat, price_paisa}>
     *
     * @throws TravelException
     */
    public static function create(TravelPackage $package, array $data, string $userId): TravelGroup
    {
        return DB::transaction(function () use ($package, $data, $userId) {
            $business = Business::query()->whereKey($package->business_id)->lockForUpdate()->firstOrFail();

            // The same form sent twice makes one group.
            if (filled($data['form_key'] ?? null) && ($old = TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            if (! $package->active) {
                throw new TravelException('package_off', [], 'package');
            }

            self::checkDays($data);
            $operation = Operations::create($business, Operation::TRAVEL_GROUP, ['title' => $data['name'], 'planned_start_on' => $data['departs_on'], 'planned_end_on' => $data['returns_on']], $userId);
            $group = (new TravelGroup)->forceFill(self::columns($data) + ['business_id' => $business->getKey(), 'operation_id' => $operation->getKey(), 'package_id' => $package->getKey(), 'state' => TravelGroup::PLANNED, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            $group->save();
            $group->setRelation('operation', $operation)->setRelation('package', $package);
            self::writePrices($group, (array) ($data['prices'] ?? []));
            Audit::record('service.travel.group.created', $group, summary: __('travel_packages.audit.group_created', ['name' => $group->auditLabel()], 'bn'), business: $business);

            return $group->load('prices');
        });
    }

    /**
     * As create(). Prices are a whole list: a row with the same id stays that row, one left out is not offered any more.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws TravelException seats_taken, over, days
     */
    public static function update(TravelGroup $group, array $data, string $userId): TravelGroup
    {
        return DB::transaction(function () use ($group, $data) {
            $row = self::lock($group)->load(['operation', 'prices']);

            if ($row->isOver()) {
                throw new TravelException('over', ['state' => $row->stateLabel()]);
            }

            self::checkDays($data);

            if ($row->state === TravelGroup::TRAVELLING && $row->departs_on->toDateString() !== $data['departs_on']) {
                throw new TravelException('left_already', [], 'departs_on');
            }

            if ((int) $data['seats'] < ($taken = self::seatsTaken($row))) {
                throw new TravelException('seats_taken', ['n' => Display::number($taken)], 'seats');
            }

            $before = self::facts($row);
            $row->forceFill(self::columns($data))->save();

            if ($row->operation->planned_start_on?->toDateString() !== $data['departs_on']) {
                Operations::movePlannedStart($row->operation, $data['departs_on']);
            }

            $row->operation->forceFill(['title' => $data['name'], 'planned_end_on' => $data['returns_on']])->save();

            if (array_key_exists('prices', $data)) {
                self::writePrices($row, (array) $data['prices']);
            }

            $row->load('prices');
            $changes = Audit::compare($before, self::facts($row));

            if ($changes !== []) {
                Audit::record('service.travel.group.updated', $row, summary: __('travel_packages.audit.group_updated', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /** The same group on another day: seats and offered prices, no bookings. The days in between stay as many. @throws TravelException */
    public static function copy(TravelGroup $group, string $departsOn, string $name, string $userId, ?string $formKey = null): TravelGroup
    {
        $group->loadMissing(['package', 'prices']);
        $length = (int) $group->departs_on->diffInDays($group->returns_on);
        $gap = $group->book_until === null ? null : (int) $group->book_until->diffInDays($group->departs_on);
        $day = CarbonImmutable::parse($departsOn);

        return self::create($group->package, [
            'name' => $name, 'departs_on' => $day->toDateString(), 'returns_on' => $day->addDays($length)->toDateString(), 'seats' => $group->seats,
            'book_until' => $gap === null ? null : $day->subDays($gap)->toDateString(), 'booking_open' => true, 'notes' => $group->notes, 'form_key' => $formKey,
            // M44.06 (batch 28): the same hour and place, as many days before.
            'gather_at' => $group->gather_at?->addDays((int) $group->departs_on->diffInDays($day)), 'gather_place' => $group->gather_place,
            'prices' => $group->prices->where('active', true)->map(fn (TravelPrice $p) => $p->only(['name', 'for_whom', 'takes_seat', 'price_paisa']))->values()->all(),
        ], $userId);
    }

    /**
     * One step on, or back. Cancelling needs a reason and that no booking stands.
     *
     * @throws TravelException step, bookings_stand, no_price, not_left, reason
     */
    public static function move(TravelGroup $group, string $to, string $userId, ?string $reason = null): TravelGroup
    {
        return DB::transaction(function () use ($group, $to, $userId, $reason) {
            $row = self::lock($group)->load(['operation', 'prices']);
            $from = (string) $row->state;

            if ($from === $to) {
                return $row;
            }

            if (! StatusFlow::for('operation', Operation::TRAVEL_GROUP)->allows($from, $to)) {
                throw new TravelException('step', ['from' => $row->stateLabel(), 'to' => __('travel_packages.states.'.$to)]);
            }

            $today = TravelSettings::today();

            if ($to === TravelGroup::ACTIVE && $from === TravelGroup::PLANNED && $row->prices->where('active', true)->isEmpty()) {
                throw new TravelException('no_price', [], 'prices');
            }

            if ($to === TravelGroup::TRAVELLING && $from === TravelGroup::ACTIVE && $row->departs_on->toDateString() > $today) {
                throw new TravelException('not_left', ['date' => Display::date($row->departs_on)]);
            }

            if (in_array($to, [TravelGroup::CANCELLED, TravelGroup::PLANNED], true) && ($n = self::standing($row)) > 0) {
                throw new TravelException('bookings_stand', ['n' => Display::number($n)]);
            }

            if ($to === TravelGroup::CANCELLED && mb_strlen(trim((string) $reason)) < 3) {
                throw new TravelException('reason', [], 'reason');
            }

            $on = match ($to) {
                TravelGroup::TRAVELLING => min($row->departs_on->toDateString(), $today),
                TravelGroup::COMPLETED => max(min($row->returns_on->toDateString(), $today), (string) $row->operation->starts_on?->toDateString()),
                default => $today,
            };
            Operations::transition($row->operation, $to, $on, $reason, true);
            $row->forceFill(['state' => $to])->save();
            $bookings = 'App\\Modules\\TravelBookings\\Support\\Bookings';

            if (method_exists($bookings, 'groupMoved')) {
                $bookings::groupMoved($row, $from, $to, $userId);
            }

            // Batch 28 (M44.05): its costs are taken in on the day the journey begins, or stand ahead again.
            Costs::groupMoved($row, $from, $to, $userId);

            return $row;
        });
    }

    /** Batch 28 (M44.05): no new booking for a group that is being cancelled. The group must be locked. */
    public static function closeBookings(TravelGroup $group): void
    {
        $group->booking_open && $group->forceFill(['booking_open' => false])->save();
    }

    /** Bookings that are neither cancelled nor travelled, waiting ones too. */
    public static function standing(TravelGroup $group): int
    {
        return self::bookingsReady() ? DB::table('travel_bookings')->where('group_id', $group->getKey())->whereIn('state', ['waiting', 'active'])->count() : 0;
    }

    /**
     * People with a seat in bookings of a state, by group: lines that are "in" and take a seat.
     *
     * @param  list<string>  $groupIds
     * @return array<string, int>
     */
    private static function taken(array $groupIds, string $state = 'held'): array
    {
        if ($groupIds === [] || ! self::bookingsReady()) {
            return [];
        }

        return DB::table('travel_booking_lines as l')->join('travel_bookings as b', 'b.id', '=', 'l.booking_id')
            ->whereIn('b.group_id', $groupIds)->whereIn('b.state', $state === 'waiting' ? ['waiting'] : ['active', 'completed'])->where('l.state', 'in')->where('l.takes_seat', true)
            ->groupBy('b.group_id')->selectRaw('b.group_id as id, count(*) as n')->pluck('n', 'id')->map(fn ($n) => (int) $n)->all();
    }

    private static function bookingsReady(): bool
    {
        static $ready = false;

        return $ready = $ready || (Schema::hasTable('travel_bookings') && Schema::hasTable('travel_booking_lines'));
    }

    /** @param array<string, mixed> $data @throws TravelException */
    private static function checkDays(array $data): void
    {
        if ($data['returns_on'] < $data['departs_on']) {
            throw new TravelException('days', [], 'returns_on');
        }

        if (filled($data['book_until'] ?? null) && $data['book_until'] > $data['departs_on']) {
            throw new TravelException('book_until', [], 'book_until');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(array $data): array
    {
        return ['name' => $data['name'], 'departs_on' => $data['departs_on'], 'returns_on' => $data['returns_on'], 'seats' => (int) $data['seats'], 'book_until' => $data['book_until'] ?? null,
            'booking_open' => (bool) ($data['booking_open'] ?? true), 'notes' => $data['notes'] ?? null, 'gather_at' => $data['gather_at'] ?? null, 'gather_place' => $data['gather_place'] ?? null];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function writePrices(TravelGroup $group, array $rows): void
    {
        $have = TravelPrice::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->get()->keyBy(fn (TravelPrice $p) => (string) $p->getKey());
        $kept = [];

        foreach (array_values($rows) as $i => $row) {
            $price = $have->get((string) ($row['id'] ?? '')) ?? (new TravelPrice)->forceFill(['business_id' => $group->business_id, 'group_id' => $group->getKey()]);
            $price->forceFill(['name' => $row['name'] ?? null, 'for_whom' => $row['for_whom'] ?? 'adult', 'takes_seat' => (bool) ($row['takes_seat'] ?? true), 'price_paisa' => (int) $row['price_paisa'], 'active' => true, 'sort' => $i])->save();
            $kept[] = (string) $price->getKey();
        }

        TravelPrice::query()->withoutGlobalScope('business')->where('group_id', $group->getKey())->whereNotIn('id', $kept)->where('active', true)->update(['active' => false, 'updated_at' => now()]);
    }

    /** What the change log compares. @return array<string, mixed> */
    private static function facts(TravelGroup $row): array
    {
        return ['name' => $row->name, 'departs_on' => $row->departs_on->toDateString(), 'returns_on' => $row->returns_on->toDateString(), 'seats' => $row->seats, 'book_until' => $row->book_until?->toDateString(), 'booking_open' => $row->booking_open, 'notes' => $row->notes, 'gather_at' => $row->gather_at?->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'), 'gather_place' => $row->gather_place,
            'prices' => $row->prices->where('active', true)->map(fn (TravelPrice $p) => $p->label('bn').': '.number_format($p->price_paisa / 100, 2, '.', ''))->implode('; ')];
    }
}
