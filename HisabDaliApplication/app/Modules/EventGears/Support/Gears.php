<?php

namespace App\Modules\EventGears\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventBookings\Support\EventException;
use App\Modules\EventGears\Models\EventGear;
use App\Modules\EventGears\Models\EventGearCount;
use App\Modules\GearHires\Models\GearHire;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.05 The things of a decorator: the only writer of event_gears and
 * event_gear_counts.
 *
 *  - How many there are is the sum of the log, never typed over.
 *  - Each thing (the whole lot) is an asset of M33 (event_gear, own). What it
 *    was bought for is information of the asset register: nothing is posted,
 *    and it never stands in the stock of goods.
 *  - Free on a day = there are, less what own events take that day, less what
 *    is lent: from the day it goes to the day it comes back, and as long as it
 *    is late for every day to come.
 *  - Locks: the rows of the things in the order of their id (lock()), then the
 *    business, then whatever is written.
 *
 * Added by hand (batch 41).
 */
final class Gears
{
    // -------------------------------------------------------------- writing

    /**
     * @param  array<string, mixed>  $data  name, kind, unit, day_paisa, event_paisa, worth_paisa, sort; a new one: have (how many at the start)
     *
     * @throws EventException name_taken, too_many
     */
    public static function save(Business $business, ?EventGear $gear, array $data, ?string $userId): EventGear
    {
        return DB::transaction(function () use ($business, $gear, $data, $userId) {
            $row = $gear === null ? new EventGear : self::lock($business, [(string) $gear->getKey()])->firstOrFail();
            // One at a time for a business: the name must stay free until it is written.
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $new = ! $row->exists;
            $most = (int) GearSettings::get('gears_max');
            $row->isActive() && self::nameFree($business, (string) $data['name'], $row);
            $new && self::query($business)->where('state', 'active')->count() >= $most && throw new EventException('event_gears.too_many', ['n' => Display::number($most)], 'name');
            $row->forceFill(array_intersect_key($data, array_flip(['name', 'kind', 'unit', 'day_paisa', 'event_paisa', 'worth_paisa', 'sort'])));

            if ($new) {
                $asset = AssetRegister::create(EventGear::ASSET, ['name' => $row->name, 'ownership' => 'own'], [], $business);
                $row->forceFill(['business_id' => $business->getKey(), 'asset_id' => (string) $asset->getKey(), 'created_by' => $userId]);
            }

            $changed = $new ? [] : Audit::diff($row);
            $row->save();
            $new || $row->asset->name === $row->name || AssetRegister::update($row->asset, ['name' => $row->name], $row->asset->typeAttributes(), $business);
            $new && (int) ($data['have'] ?? 0) > 0 && self::log($row, (int) $data['have'], 'start', GearSettings::today(), $userId);

            if ($new || $changed !== []) {
                Audit::record('service.events.gear.'.($new ? 'created' : 'updated'), $row, summary: (string) __('event_gears.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changed, business: $business);
            }

            return $row;
        });
    }

    /**
     * More or fewer of a thing. The same form sent twice counts once.
     *
     * @param  int  $n  above zero; the reason says whether it is more or fewer
     *
     * @throws EventException amount, reason, day, fewer, away
     */
    public static function count(EventGear $gear, int $n, string $reason, string $day, ?string $words, string $formKey, ?string $userId): EventGearCount
    {
        return DB::transaction(function () use ($gear, $n, $reason, $day, $words, $formKey, $userId) {
            $business = Business::query()->findOrFail($gear->business_id);
            $row = self::lock($business, [(string) $gear->getKey()])->firstOrFail();
            Str::isUuid($formKey) || throw new EventException('event_bookings.form');

            if (($before = EventGearCount::query()->withoutGlobalScope('business')->where('gear_id', $row->getKey())->where('form_key', strtolower($formKey))->first()) !== null) {
                return $before;
            }

            $row->isActive() || throw new EventException('event_gears.away', ['name' => $row->name]);
            in_array($reason, [...EventGearCount::MORE, ...EventGearCount::FEWER], true) || throw new EventException('event_gears.reason', [], 'reason');
            $n > 0 && $n <= (int) GearSettings::get('qty_max') || throw new EventException('event_gears.amount', [], 'n');
            $day <= GearSettings::today() && $day >= '2000-01-01' || throw new EventException('event_gears.day', [], 'day');
            $change = in_array($reason, EventGearCount::MORE, true) ? $n : -$n;
            $entry = self::log($row, $change, $reason, $day, $userId, $words, ['form_key' => strtolower($formKey)]);
            Audit::record('service.events.gear.counted', $row, summary: (string) __('event_gears.audit.counted', ['name' => $row->name], 'bn'), meta: ['change' => $change, 'reason' => $reason], business: $business);

            return $entry;
        });
    }

    /**
     * An entry of the log, for a thing whose row is locked. Broken and missing ones of a hire or an event come through here too.
     *
     * @param  array<string, mixed>  $more  hire_id, booking_id, form_key
     *
     * @throws EventException fewer
     */
    public static function log(EventGear $gear, int $change, string $reason, string $day, ?string $userId, ?string $words = null, array $more = []): EventGearCount
    {
        if ($change < 0 && ($have = self::have($gear)) + $change < 0) {
            throw new EventException('event_gears.fewer', ['name' => $gear->name, 'n' => Display::number($have)], 'n');
        }

        $entry = new EventGearCount;
        $entry->forceFill($more + ['gear_id' => $gear->getKey(), 'business_id' => $gear->business_id, 'day' => $day, 'change' => $change, 'reason' => $reason, 'words' => blank($words) ? null : mb_substr(trim((string) $words), 0, 200), 'created_by' => $userId])->save();

        return $entry;
    }

    /** Not used any more, or written by mistake: out of the lists, its old hires keep it. @throws EventException in_use, away */
    public static function putAway(EventGear $gear): void
    {
        DB::transaction(function () use ($gear) {
            $business = Business::query()->findOrFail($gear->business_id);
            $row = self::lock($business, [(string) $gear->getKey()])->firstOrFail();

            if (! $row->isActive()) {
                return;
            }

            self::inUse($row) && throw new EventException('event_gears.in_use', ['name' => $row->name]);
            $row->forceFill(['state' => 'away'])->save();
            $row->asset->isActive() && AssetRegister::changeStatus($row->asset, Asset::ARCHIVED, null, GearSettings::today());
            Audit::record('service.events.gear.put_away', $row, summary: (string) __('event_gears.audit.put_away', ['name' => $row->name], 'bn'), business: $business);
        });
    }

    /** @throws EventException name_taken */
    public static function back(EventGear $gear): void
    {
        DB::transaction(function () use ($gear) {
            $business = Business::query()->findOrFail($gear->business_id);
            $row = self::lock($business, [(string) $gear->getKey()])->firstOrFail();

            if ($row->isActive()) {
                return;
            }

            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            self::nameFree($business, (string) $row->name, $row);
            $row->forceFill(['state' => 'active'])->save();
            AssetRegister::restore($row->asset);
            Audit::record('service.events.gear.back', $row, summary: (string) __('event_gears.audit.back', ['name' => $row->name], 'bn'), business: $business);
        });
    }

    /** These things for nobody else until the transaction ends; always in the order of their id. @param list<string> $ids @return Collection<string, EventGear> by id */
    public static function lock(Business $business, array $ids): Collection
    {
        return self::query($business)->whereIn('id', array_values(array_filter($ids, Str::isUuid(...))))->orderBy('id')->lockForUpdate()->get()->keyBy(fn (EventGear $g) => (string) $g->getKey());
    }

    /** The owner deletes the account: words in the closed books go, numbers stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('event_gear_counts')->whereIn('business_id', clone $closed)->update(['words' => null]);
        DB::table('event_gear_uses')->whereIn('business_id', clone $closed)->update(['note' => null, 'short_words' => null]);
    }

    // -------------------------------------------------------------- reading

    /** @return Builder<EventGear> */
    public static function query(Business $business): Builder
    {
        return EventGear::query()->withoutGlobalScope('business')->where('event_gears.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): EventGear
    {
        return (Str::isUuid($id) ? self::query($business)->find($id) : null) ?? abort(404);
    }

    /** Things in use, by kind. @return Collection<int, EventGear> */
    public static function all(Business $business, string $state = 'active'): Collection
    {
        $order = array_flip(EventGear::KINDS);

        return self::query($business)->where('state', $state)->orderBy('sort')->orderBy('name')->get()->sortBy(fn (EventGear $g) => $order[$g->kind] ?? 99)->values();
    }

    /** How many there are now. */
    public static function have(EventGear $gear): int
    {
        return (int) EventGearCount::query()->withoutGlobalScope('business')->where('gear_id', $gear->getKey())->sum('change');
    }

    /** @return array<string, int> gear id => how many there are */
    public static function haves(Business $business): array
    {
        return EventGearCount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->groupBy('gear_id')->selectRaw('gear_id, sum(change) as n')->pluck('n', 'gear_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The fewest that are free on any of these days, both included; below zero = more is promised than there are.
     *
     * @param  string|null  $butHire  a hire that is being changed: what it takes is not counted
     * @param  string|null  $butBooking  the same for an own event
     * @return array<string, int> id of each thing in use => how many
     */
    public static function free(Business $business, string $from, string $to, ?string $butHire = null, ?string $butBooking = null): array
    {
        return array_map(min(...), self::days($business, $from, $to, $butHire, $butBooking));
    }

    /** Free day by day. @return array<string, array<string, int>> id of each thing in use => day => how many */
    public static function days(Business $business, string $from, string $to, ?string $butHire = null, ?string $butBooking = null): array
    {
        $days = [];

        for ($d = CarbonImmutable::parse($from), $n = 0; ($day = $d->toDateString()) <= max($from, $to) && $n < 1200; $d = $d->addDay(), $n++) {
            $days[] = $day;
        }

        $have = self::haves($business);
        $out = self::query($business)->where('state', 'active')->pluck('id')->mapWithKeys(fn ($id) => [(string) $id => array_fill_keys($days, $have[(string) $id] ?? 0)])->all();

        foreach (self::taken($business, $from, max($from, $to), $butHire, $butBooking) as [$gear, $first, $last, $qty]) {
            foreach (isset($out[$gear]) ? $days : [] as $day) {
                $day >= $first && ($last === null || $day <= $last) && $out[$gear][$day] -= $qty;
            }
        }

        return $out;
    }

    /** Something running has it: promised or lent, or it goes along to an event that is still to come. */
    public static function inUse(EventGear $gear): bool
    {
        return DB::table('gear_hire_lines as l')->join('gear_hires as h', 'h.id', '=', 'l.hire_id')->where('l.gear_id', $gear->getKey())->whereIn('h.state', [GearHire::PROMISED, GearHire::OUT])->exists()
            || self::uses($gear->business_id, GearSettings::today(), null)->where('u.gear_id', $gear->getKey())->exists()
            || DB::table('event_gear_uses')->where('gear_id', $gear->getKey())->whereNotNull('out_at')->whereNull('back_at')->exists();
    }

    /** M33: an asset that stands for a thing in use is closed on the page of things. @return list<string> */
    public static function holding(Asset $asset): array
    {
        return $asset->asset_type === EventGear::ASSET && EventGear::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->where('state', 'active')->exists() ? [(string) __('event_gears.title')] : [];
    }

    // --------------------------------------------------------------- inside

    /**
     * What takes things on these days.
     *
     * @return list<array{0: string, 1: string, 2: ?string, 3: int}> gear, first day, last day (null = until it is back), how many
     */
    private static function taken(Business $business, string $from, string $to, ?string $butHire, ?string $butBooking): array
    {
        $today = GearSettings::today();
        $out = [];

        foreach (self::uses((string) $business->getKey(), $from, $to)->when($butBooking, fn ($q) => $q->where('u.booking_id', '!=', $butBooking))->get(['u.gear_id', 'b.event_on', 'u.qty']) as $use) {
            $out[] = [(string) $use->gear_id, (string) $use->event_on, (string) $use->event_on, (int) $use->qty];
        }

        $lines = DB::table('gear_hire_lines as l')->join('gear_hires as h', 'h.id', '=', 'l.hire_id')->where('h.business_id', $business->getKey())->when($butHire, fn ($q) => $q->where('h.id', '!=', $butHire))
            ->whereRaw('least(h.out_on, coalesce(h.gone_on, h.out_on)) <= ?', [$to])
            ->where(fn ($q) => $q->where(fn ($p) => $p->where('h.state', GearHire::PROMISED)->where('h.back_on', '>=', $from))->orWhere(fn ($o) => $o->where('h.state', GearHire::OUT)->where(fn ($w) => $w->where('h.back_on', '>=', $from)->orWhere('h.back_on', '<', $today))))
            ->get(['l.gear_id', 'h.state', 'h.out_on', 'h.gone_on', 'h.back_on', 'l.qty', 'l.out_qty', 'l.whole', 'l.broken', 'l.missing']);

        foreach ($lines as $l) {
            $gone = $l->state === GearHire::OUT;
            // Broken and missing ones are not there any more: they are out of the number already.
            $qty = $gone ? (int) $l->out_qty - (int) $l->whole - (int) $l->broken - (int) $l->missing : (int) $l->qty;
            $qty > 0 && $out[] = [(string) $l->gear_id, min((string) $l->out_on, (string) ($l->gone_on ?? $l->out_on)), $gone && $l->back_on < $today ? null : (string) $l->back_on, $qty];
        }

        return $out;
    }

    /** What goes along to own events that stand (held or booked) and did not come back yet. */
    private static function uses(string $businessId, string $from, ?string $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('event_gear_uses as u')->join('event_bookings as b', 'b.id', '=', 'u.booking_id')->where('b.business_id', $businessId)->whereNull('u.back_at')->where('b.event_on', '>=', $from)->when($to, fn ($q) => $q->where('b.event_on', '<=', $to))
            ->whereIn('b.id', EventBooking::query()->withoutGlobalScope('business')->where('business_id', $businessId)->standing()->select('id')->toBase());
    }

    /** @throws EventException name_taken */
    private static function nameFree(Business $business, string $name, EventGear $row): void
    {
        self::query($business)->where('state', 'active')->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists() && throw new EventException('event_gears.name_taken', ['name' => $name], 'name');
    }
}
