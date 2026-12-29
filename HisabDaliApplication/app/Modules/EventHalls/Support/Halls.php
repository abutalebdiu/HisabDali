<?php

namespace App\Modules\EventHalls\Support;

use App\Models\Business;
use App\Modules\EventHalls\Models\EventHall;
use App\Modules\EventHalls\Models\EventHallRent;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.01 The halls of a business and what each costs in a shift. The only
 * writer of event_halls and event_hall_rents. A hall is never deleted, only
 * switched off, so an old booking keeps its place. Added by hand (batch 40).
 */
final class Halls
{
    /** "গ্রাহকের জায়গায়": the built-in choice for an event outside; no row, so it can never be taken twice. */
    public const OUTSIDE = 'outside';

    /** Halls in use (or all of them) in the order of the business, with their rents. @return Collection<int, EventHall> */
    public static function all(Business $b, bool $open = true): Collection
    {
        return self::query($b)->when($open, fn ($q) => $q->where('is_active', true))->with('rents')->orderBy('sort')->orderBy('name')->get();
    }

    /** One hall of this business, switched off or not; null when there is none (also for "outside"). */
    public static function find(Business $b, ?string $id): ?EventHall
    {
        return $id === null || ! Str::isUuid($id) ? null : self::query($b)->with('rents')->find($id);
    }

    /** @param array{name: string, guests_fit: ?int, note: ?string, sort: int, is_active: bool, rents: array<string, ?int>} $data rents: shift id => paisa, null = not typed */
    public static function save(Business $b, ?EventHall $hall, array $data, ?string $userId): EventHall
    {
        return DB::transaction(function () use ($b, $hall, $data, $userId) {
            // One at a time for a business: the name must stay free until it is written.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $row = $hall === null ? new EventHall : self::query($b)->findOrFail($hall->getKey());

            if (self::query($b)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw new HallException('name_taken', ['name' => $data['name']], 'name');
            }

            $new = ! $row->exists;
            $row->forceFill(array_intersect_key($data, array_flip(['name', 'guests_fit', 'note', 'sort', 'is_active'])));
            $new && $row->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $changed = $new ? [] : Audit::diff($row);
            $row->save();
            $rents = self::rents($b, $row, $data['rents'] ?? []);

            if ($new || $changed !== [] || $rents !== []) {
                Audit::record('service.events.hall.'.($new ? 'created' : 'updated'), $row, summary: (string) __('event_halls.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changed + $rents, business: $b);
            }

            return $row->load('rents');
        });
    }

    /** @param array<string, ?int> $rents @return array<string, array{0: ?int, 1: ?int}> what changed */
    private static function rents(Business $b, EventHall $hall, array $rents): array
    {
        $was = EventHallRent::query()->withoutGlobalScope('business')->where('hall_id', $hall->getKey())->get()->keyBy('shift_id');
        $changed = [];

        foreach (Shifts::all($b, false) as $shift) {
            $id = (string) $shift->getKey();

            if (! array_key_exists($id, $rents) || $rents[$id] === $was->get($id)?->rent_paisa) {
                continue;
            }

            $changed['rent: '.$shift->name] = [$was->get($id)?->rent_paisa, $rents[$id]];

            if ($rents[$id] === null) {
                $was->get($id)?->delete();
            } else {
                ($was->get($id) ?? (new EventHallRent)->forceFill(['business_id' => $b->getKey(), 'hall_id' => $hall->getKey(), 'shift_id' => $id]))->forceFill(['rent_paisa' => $rents[$id]])->save();
            }
        }

        return $changed;
    }

    private static function query(Business $b)
    {
        return EventHall::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }
}
