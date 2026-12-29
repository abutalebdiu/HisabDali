<?php

namespace App\Modules\EventHalls\Support;

use App\Models\Business;
use App\Modules\EventHalls\Models\EventShift;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.01 The shifts of a day. The only writer of event_shifts. A shift is
 * never deleted, only switched off. Hours are what the business typed: none
 * are proposed. Added by hand (batch 40).
 */
final class Shifts
{
    /** The usual names, made at one press without hours; the last one takes the whole day. */
    public const USUAL = ['noon' => false, 'night' => false, 'whole' => true];

    /** Shifts in use (or all of them) in the order of the business. @return Collection<int, EventShift> */
    public static function all(Business $b, bool $open = true): Collection
    {
        return self::query($b)->when($open, fn ($q) => $q->where('is_active', true))->orderBy('sort')->orderBy('name')->get();
    }

    /** One shift of this business, switched off or not. */
    public static function find(Business $b, ?string $id): ?EventShift
    {
        return $id === null || ! Str::isUuid($id) ? null : self::query($b)->find($id);
    }

    /**
     * Whether two shifts of the same day cannot both be given in one hall: the
     * same shift, one of them takes the whole day, or their typed hours
     * overlap (an end at or before the start is on the next day). Without
     * hours two different shifts do not clash.
     */
    public static function clash(EventShift $a, EventShift $b): bool
    {
        if ((string) $a->getKey() === (string) $b->getKey() || $a->whole_day || $b->whole_day) {
            return true;
        }

        if ($a->from_time === null || $b->from_time === null) {
            return false;
        }

        [$aFrom, $aTo] = self::minutes($a);
        [$bFrom, $bTo] = self::minutes($b);

        return $aFrom < $bTo && $bFrom < $aTo;
    }

    /**
     * Whether a shift of one day runs on into a shift of the day after: only by typed hours ("রাত", 18:00 to 02:00, and
     * a morning from 01:00). A whole day without hours says nothing about midnight, so it does not clash with the night before.
     */
    public static function runsInto(EventShift $before, EventShift $after): bool
    {
        return $before->from_time !== null && $after->from_time !== null && self::minutes($before)[1] - 1440 > self::minutes($after)[0];
    }

    /** @param array{name: string, from_time: ?string, to_time: ?string, whole_day: bool, sort: int, is_active: bool} $data */
    public static function save(Business $b, ?EventShift $shift, array $data, ?string $userId): EventShift
    {
        return DB::transaction(function () use ($b, $shift, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $row = $shift === null ? new EventShift : self::query($b)->findOrFail($shift->getKey());

            if (self::taken($b, $data['name'], $row)) {
                throw new HallException('shift_taken', ['name' => $data['name']], 'name');
            }

            $new = ! $row->exists;
            $row->forceFill(array_intersect_key($data, array_flip(['name', 'from_time', 'to_time', 'whole_day', 'sort', 'is_active'])));
            $new && $row->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $changed = $new ? [] : Audit::diff($row);
            $row->save();

            if ($new || $changed !== []) {
                Audit::record('service.events.shift.'.($new ? 'created' : 'updated'), $row, summary: (string) __('event_shifts.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changed, business: $b);
            }

            return $row;
        });
    }

    /** The usual names that are not there yet. How many were made. */
    public static function usual(Business $b, ?string $userId): int
    {
        return DB::transaction(function () use ($b, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $made = 0;
            $sort = (int) self::query($b)->max('sort');

            foreach (self::USUAL as $key => $whole) {
                $name = (string) __('event_shifts.usual.'.$key);

                if (! self::taken($b, $name)) {
                    self::save($b, null, ['name' => $name, 'from_time' => null, 'to_time' => null, 'whole_day' => $whole, 'sort' => ++$sort, 'is_active' => true], $userId);
                    $made++;
                }
            }

            return $made;
        });
    }

    /** @return array{0: int, 1: int} minutes from midnight of the day the shift starts */
    private static function minutes(EventShift $s): array
    {
        [$from, $to] = array_map(fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2), [$s->from_time, $s->to_time]);

        return [$from, $to <= $from ? $to + 1440 : $to];
    }

    private static function taken(Business $b, string $name, ?EventShift $but = null): bool
    {
        return self::query($b)->when($but?->exists, fn ($q) => $q->whereKeyNot($but->getKey()))->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists();
    }

    private static function query(Business $b)
    {
        return EventShift::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }
}
