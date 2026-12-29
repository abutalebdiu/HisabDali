<?php

namespace App\Modules\VetVisits\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVisits\Models\VetVisit as V;
use App\Modules\VetVisits\Models\VetVisitMedicine;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M78.02 Visits of a vet clinic: the only writer of vet_visits,
 * vet_visit_animals and vet_visit_medicines.
 *
 *  - One visit is for one owner, with one animal or several.
 *  - What was found, the treatment and the medicines are the vet's own words;
 *    the software proposes no medicine and no dose. None of these words goes
 *    into a notice, an SMS or the change log.
 *  - booked -> here -> done; a visit with a bill is not taken back.
 *  - Locks: the business (advisory, for the running number), then the visit,
 *    then its bill (VisitBills).
 *
 * Added by hand (batch 45).
 */
final class Visits
{
    /** @return Builder<V> */
    public static function query(Business $business): Builder
    {
        return V::query()->withoutGlobalScope('business')->where('vet_visits.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, mixed $id): V
    {
        return (is_string($id) && Str::isUuid($id) ? self::query($business)->with(['party', 'animals', 'medicines.item'])->find($id) : null) ?? abort(404);
    }

    /** The list of a day: who is here in the order of coming, who is booked, then the rest. @return Collection<int, V> */
    public static function ofDay(Business $business, string $day): Collection
    {
        return self::query($business)->where('day', $day)->with(['party:id,name,village', 'animals', 'bill.voucher'])
            ->orderByRaw("array_position(array['here','booked','done','cancelled']::varchar[], state)")->orderByRaw('arrived_at nulls last')->orderBy('serial')->get()->toBase();
    }

    /**
     * A new visit ($visit null) or one that is changed. The same form sent twice gives the first one back.
     *
     * $data: form_key (new), day, place, booked (true: not here yet), animals (ids of one owner), weights and temperatures (animal id => value), vet_name, vet_reg, says,
     * found, treatment, medicines (rows of name, item_id, how_much, how_often, days), milk_days, meat_days, egg_days, come_on, km, done (true: finished at once).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VetException animals, one_owner, day, come_on, state, billed
     */
    public static function save(Business $business, ?V $visit, array $data, string $userId): V
    {
        return DB::transaction(function () use ($business, $visit, $data, $userId) {
            $new = $visit === null;
            $today = Animals::today();

            if ($new) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['vet.visit:'.$business->getKey()]);
                $key = is_string($data['form_key'] ?? null) && Str::isUuid($data['form_key']) ? strtolower($data['form_key']) : (string) Str::uuid();

                if (($before = self::query($business)->where('form_key', $key)->first()) !== null) {
                    return $before;
                }

                $row = (new V)->forceFill(['business_id' => $business->getKey(), 'serial' => 1 + (int) self::query($business)->max('serial'), 'form_key' => $key, 'created_by' => $userId]);
            } else {
                $row = self::lock($visit);
                $row->state === V::CANCELLED && throw self::no('state', ['state' => __('vet_visits.states.'.$row->state)]);
            }

            $day = (string) ($data['day'] ?? $today);
            $at = CarbonImmutable::parse($today);

            if ($day > $at->addDays((int) VetSettings::get('ahead_days'))->toDateString() || ($day < $at->subDays((int) VetSettings::get('back_days'))->toDateString() && ($new || $day !== $row->day->toDateString()))) {
                throw self::no('day', ['back' => Animals::num((int) VetSettings::get('back_days'))], 'day');
            }

            $animals = self::animals($business, (array) ($data['animals'] ?? []), $new ? null : $row);
            $facts = ['day' => $day, 'place' => ($data['place'] ?? V::CLINIC) === V::FARM ? V::FARM : V::CLINIC, 'party_id' => (string) $animals->first()->party_id];

            // What the bill was reckoned from stays while it stands.
            if (! $new && VisitBills::of($row) !== null && ($facts['day'] !== $row->day->toDateString() || $facts['place'] !== $row->place || $animals->map(fn (VetAnimal $a) => (string) $a->getKey())->sort()->values()->all() !== $row->animals()->pluck('vet_animals.id')->map(strval(...))->sort()->values()->all())) {
                throw self::no('billed');
            }
            // Not finished before its day has come.
            if (! $new && $row->state !== V::BOOKED && $day > $today) {
                throw self::no('later', [], 'day');
            }
            if (filled($data['come_on'] ?? null) && $data['come_on'] <= $day) {
                throw self::no('come_on', [], 'come_on');
            }

            $words = fn (string $k) => filled($data[$k] ?? null) ? trim((string) $data[$k]) : null;
            $count = fn (string $k) => filled($data[$k] ?? null) ? (int) $data[$k] : null;
            $row->forceFill($facts + [
                'vet_name' => $words('vet_name'), 'vet_reg' => $words('vet_reg'), 'says' => $words('says'), 'found' => $words('found'), 'treatment' => $words('treatment'), 'milk_days' => $count('milk_days'), 'meat_days' => $count('meat_days'), 'egg_days' => $count('egg_days'),
                'come_on' => $words('come_on'), 'km' => $facts['place'] === V::FARM && (float) ($data['km'] ?? 0) > 0 ? (string) $data['km'] : null,
            ]);

            if ($new) {
                $state = match (true) {
                    $day > $today, ! empty($data['booked']) && $day >= $today => V::BOOKED,
                    $day < $today, ! empty($data['done']) => V::DONE,
                    default => V::HERE,
                };
                $row->forceFill(['state' => $state, 'arrived_at' => $state === V::BOOKED ? null : now(), 'done_at' => $state === V::DONE ? now() : null]);
            }

            // Booked, and written afterwards with another day that is over: that day holds, not the one on which "done" is pressed.
            if (! $new && $row->state === V::BOOKED && ! empty($data['done']) && $day < $today && $row->isDirty('day')) {
                $row->forceFill(['state' => V::HERE, 'arrived_at' => now()]);
            }

            $row->save();
            self::put($business, $row, $animals, $data);
            // Only that it was written: no word of what was found.
            Audit::record('health.vet.visit.'.($new ? 'created' : 'updated'), $row, summary: __('vet_visits.audit.'.($new ? 'created' : 'updated'), ['visit' => $row->label('bn')], 'bn'), business: $business);

            return ! $new && ! empty($data['done']) && $row->isOpen() ? self::step($row, V::DONE) : $row->unsetRelations();
        });
    }

    /** booked -> here -> done, and one step back while there is no bill. @throws VetException state, billed, later */
    public static function step(V $visit, string $to): V
    {
        return DB::transaction(function () use ($visit, $to) {
            $row = self::lock($visit);

            if ($row->state === $to && ! $row->free) {
                return $row;
            }

            $today = Animals::today();
            $ok = match ($to) {
                V::HERE => in_array($row->state, [V::BOOKED, V::DONE], true),
                V::DONE => $row->isOpen(),
                default => false,
            };
            $ok || throw self::no('state', ['state' => __('vet_visits.states.'.$row->state)]);
            $to === V::HERE && $row->state === V::DONE && VisitBills::of($row) !== null && throw self::no('billed');

            // Came on another day than was booked: the visit is of the day it happened.
            $day = $row->state === V::BOOKED ? $today : $row->day->toDateString();
            $row->forceFill(['state' => $to, 'free' => false, 'day' => $day, 'arrived_at' => $row->arrived_at ?? now(), 'done_at' => $to === V::DONE ? now() : null])->save();
            Audit::record('health.vet.visit.'.$to, $row, summary: __('vet_visits.audit.'.$to, ['visit' => $row->label('bn')], 'bn'), business: (string) $row->business_id);

            return $row;
        });
    }

    /** Nothing is taken for it: closed without a bill. @throws VetException state, billed */
    public static function free(V $visit): V
    {
        return DB::transaction(function () use ($visit) {
            $row = self::lock($visit);
            $row->state === V::CANCELLED && throw self::no('state', ['state' => __('vet_visits.states.'.$row->state)]);
            $row->day->toDateString() > Animals::today() && throw self::no('later');
            VisitBills::of($row) !== null && throw self::no('billed');
            $row->forceFill(['state' => V::DONE, 'free' => true, 'arrived_at' => $row->arrived_at ?? now(), 'done_at' => $row->done_at ?? now()])->save();
            Audit::record('health.vet.visit.free', $row, summary: __('vet_visits.audit.free', ['visit' => $row->label('bn')], 'bn'), business: (string) $row->business_id);

            return $row;
        });
    }

    /** Not coming, or written by mistake. @throws VetException state, billed */
    public static function cancel(V $visit, ?string $why = null): V
    {
        return DB::transaction(function () use ($visit, $why) {
            $row = self::lock($visit);

            if ($row->state === V::CANCELLED) {
                return $row;
            }

            VisitBills::of($row) !== null && throw self::no('billed');
            $row->forceFill(['state' => V::CANCELLED, 'free' => false, 'cancel_why' => filled($why) ? mb_substr(trim((string) $why), 0, 200) : null])->save();
            Audit::record('health.vet.visit.cancelled', $row, summary: __('vet_visits.audit.cancelled', ['visit' => $row->label('bn')], 'bn'), business: (string) $row->business_id);

            return $row;
        });
    }

    public static function lock(V $visit): V
    {
        return V::query()->withoutGlobalScope('business')->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Was each of these animals seen within so many days before this visit? */
    public static function seenWithin(V $visit, int $days): bool
    {
        $ids = $visit->animals->modelKeys();
        $day = CarbonImmutable::parse($visit->day->toDateString());
        $seen = DB::table('vet_visit_animals as a')->join('vet_visits as v', 'v.id', '=', 'a.visit_id')->whereIn('a.animal_id', $ids)->where('v.state', V::DONE)->where('v.id', '!=', $visit->getKey())
            ->where('v.day', '>=', $day->subDays($days)->toDateString())->where(fn ($q) => $q->where('v.day', '<', $day->toDateString())->orWhere(fn ($w) => $w->where('v.day', $day->toDateString())->where('v.serial', '<', $visit->serial)))->distinct()->count('a.animal_id');

        return $ids !== [] && $seen === count($ids);
    }

    /** Who was asked to come again up to a day and has not been here since (with one of these animals). @return Collection<int, V> */
    public static function comingAgain(Business $business, string $from, string $to): Collection
    {
        return self::query($business)->where('state', V::DONE)->whereBetween('come_on', [$from, $to])->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vet_visits as n')->join('vet_visit_animals as na', 'na.visit_id', '=', 'n.id')->join('vet_visit_animals as a', 'a.animal_id', '=', 'na.animal_id')->whereColumn('a.visit_id', 'vet_visits.id')->where('n.state', '!=', V::CANCELLED)->whereColumn('n.serial', '>', 'vet_visits.serial'))
            ->with(['party:id,name,village', 'animals'])->orderBy('come_on')->orderBy('serial')->limit(50)->get()->toBase();
    }

    /** @param array<string, string|int> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): VetException
    {
        return new VetException($reason, $values, $field, 'vet_visits');
    }

    /** The owner deletes the account: words about animals and their treatment in the closed clinics go; days and bills stay with the books. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('vet_visits')->whereIn('business_id', $closed)->update(['vet_name' => null, 'vet_reg' => null, 'says' => null, 'found' => null, 'treatment' => null, 'cancel_why' => null]);
        DB::table('vet_visit_medicines')->whereIn('business_id', $closed)->delete();
        DB::table('vet_visit_animals')->whereIn('business_id', $closed)->update(['weight_kg' => null, 'temperature' => null]);
        DB::table('vet_animals')->whereIn('business_id', $closed)->update(['name' => null, 'tag' => null, 'species_word' => null, 'breed' => null, 'colour' => null, 'note' => null, 'born_on' => null, 'born_about' => false]);
    }

    // -------------------------------------------------------------- inside

    /** @param array<int, mixed> $ids @return Collection<int, VetAnimal> in the order they were given */
    private static function animals(Business $business, array $ids, ?V $visit): Collection
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && Str::isUuid($id))));
        $ids === [] && throw self::no('animals', [], 'animals');
        count($ids) > (int) VetSettings::get('animals_max') && throw self::no('animals_max', ['max' => Animals::num((int) VetSettings::get('animals_max'))], 'animals');
        $rows = Animals::query($business)->whereIn('id', $ids)->get()->keyBy(fn (VetAnimal $a) => (string) $a->getKey());
        $had = $visit?->animals()->pluck('vet_animals.id')->map(strval(...))->all() ?? [];
        $out = collect($ids)->map(fn (string $id) => $rows->get($id) ?? throw self::no('animals', [], 'animals'));
        $out->contains(fn (VetAnimal $a) => ! $a->isHere() && ! in_array((string) $a->getKey(), $had, true)) && throw self::no('animal_gone', [], 'animals');
        $out->pluck('party_id')->unique()->count() > 1 && throw self::no('one_owner', [], 'animals');

        return $out;
    }

    /** @param Collection<int, VetAnimal> $animals @param array<string, mixed> $data */
    private static function put(Business $business, V $row, Collection $animals, array $data): void
    {
        $num = fn (string $k, VetAnimal $a) => filled(((array) ($data[$k] ?? []))[(string) $a->getKey()] ?? null) ? (string) $data[$k][(string) $a->getKey()] : null;
        DB::table('vet_visit_animals')->where('visit_id', $row->getKey())->delete();
        DB::table('vet_visit_animals')->insert($animals->values()->map(fn (VetAnimal $a, int $i) => ['id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'visit_id' => $row->getKey(), 'animal_id' => $a->getKey(), 'weight_kg' => $num('weights', $a), 'temperature' => $num('temperatures', $a), 'sort' => $i, 'created_at' => now(), 'updated_at' => now()])->all());

        VetVisitMedicine::query()->withoutGlobalScope('business')->where('visit_id', $row->getKey())->delete();
        $rows = array_slice(array_values(array_filter((array) ($data['medicines'] ?? []), fn ($m) => is_array($m) && (filled($m['name'] ?? null) || filled($m['item_id'] ?? null)))), 0, (int) VetSettings::get('medicines_max'));
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_filter(array_column($rows, 'item_id'), fn ($id) => is_string($id) && Str::isUuid($id)))->get(['id', 'name'])->keyBy(fn ($i) => (string) $i->getKey());

        foreach ($rows as $i => $m) {
            $item = $items->get((string) ($m['item_id'] ?? ''));

            if ($item === null && blank($m['name'] ?? null)) {
                continue;
            }

            (new VetVisitMedicine)->forceFill(['business_id' => $business->getKey(), 'visit_id' => $row->getKey(), 'item_id' => $item?->getKey(), 'name' => mb_substr(filled($m['name'] ?? null) ? (string) $m['name'] : (string) $item->name, 0, 120), 'how_much' => ($m['how_much'] ?? null) ?: null, 'how_often' => ($m['how_often'] ?? null) ?: null, 'days' => filled($m['days'] ?? null) ? (int) $m['days'] : null, 'sort' => $i])->save();
        }
    }
}
