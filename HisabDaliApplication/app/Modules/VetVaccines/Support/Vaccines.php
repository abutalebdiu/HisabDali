<?php

namespace App\Modules\VetVaccines\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Models\Lot;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Models\VetVaccineKind;
use App\Modules\VetVisits\Models\VetVisit;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M78.03 Vaccines of a vet clinic: the only writer of vet_vaccines (what is
 * sold: Sells).
 *
 *  - give(): one vaccine to an animal, or to several of one owner. A day that
 *    waited for it is answered by the same row; the next day is typed, or
 *    comes from the clinic's own list (vet_vaccine_kinds). Without either no
 *    next day is made: we propose none.
 *  - A next day is a schedule of type vet_vaccine with one date (M41.03), the
 *    way of CarePlans\Support\CareTasks: closed when it is given or called
 *    off, resting while the animal is dead, sold or gone (animalMoved()).
 *  - undo(): written by mistake; the day waits again and the next one that
 *    came of it goes. Not while a sale or a bill holds it.
 *  - Lock order: animals (by id), then their rows, then goods and money.
 *
 * Added by hand (batch 45).
 */
final class Vaccines
{
    public const TYPE = 'vet_vaccine';

    /** @return Builder<VetVaccine> */
    public static function query(Business $business): Builder
    {
        return VetVaccine::query()->withoutGlobalScope('business')->where('vet_vaccines.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, mixed $id): VetVaccine
    {
        return (is_string($id) && Str::isUuid($id) ? self::query($business)->with(['animal.party', 'item.baseUnit', 'lot'])->find($id) : null) ?? abort(404);
    }

    /**
     * It was given.
     *
     * $data: form_key, animals (ids, all of one owner), name or stock ("lot:<id>" or "item:<id>" of a vaccine of the clinic), lot_word, given_on,
     * by_name, visit_id, next_on, no_next, note, planned (the day that is answered).
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, VetVaccine>
     *
     * @throws VetException animals, one_owner, gone, name, stock, expired, next_on, visit, not_open
     */
    public static function give(Business $business, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $animals = self::animals($business, (array) $data['animals']);
            $before = self::query($business)->where('form_key', $data['form_key'])->orderBy('line_no')->get();

            if ($before->isNotEmpty()) {
                return $before->toBase();
            }

            [$item, $lot] = self::stock($business, $data['stock'] ?? null, (string) $data['given_on']);
            $name = trim((string) ($data['name'] ?? '')) ?: mb_substr((string) $item?->name, 0, 80);
            $name !== '' || throw self::no('name', 'name');
            $visit = filled($data['visit_id'] ?? null) ? VetVisit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['visit_id']) : null;

            if (filled($data['visit_id'] ?? null) && ($visit === null || (string) $visit->party_id !== (string) $animals->first()->party_id || $visit->state === VetVisit::CANCELLED)) {
                throw self::no('visit', 'visit_id');
            }
            if (filled($data['next_on'] ?? null) && $data['next_on'] <= $data['given_on']) {
                throw self::no('next_on', 'next_on');
            }

            $open = self::query($business)->whereIn('animal_id', $animals->map(fn (VetAnimal $a) => (string) $a->getKey())->all())->where('state', VetVaccine::PLANNED)->orderBy('due_on')->orderBy('id')->lockForUpdate()->get()->groupBy('animal_id');

            if (filled($data['planned'] ?? null) && ! $open->flatten()->contains(fn (VetVaccine $v) => (string) $v->getKey() === (string) $data['planned'])) {
                throw self::no('not_open', 'animals');
            }

            // Written down long afterwards: a day that came of a later one is not answered by it.
            $from = self::query($business)->whereIn('id', $open->flatten()->pluck('after_id')->filter()->all())->pluck('given_on', 'id');
            $fits = fn (VetVaccine $v) => CareWords::key($v->name) === CareWords::key($name) && (($from[$v->after_id] ?? null)?->toDateString() ?? '') <= $data['given_on'];
            $out = collect();

            foreach ($animals->values() as $i => $animal) {
                $mine = $open->get((string) $animal->getKey(), collect());
                // The day he pressed on, or the first that waits for a vaccine of this name.
                $row = $mine->first(fn (VetVaccine $v) => (string) $v->getKey() === (string) ($data['planned'] ?? '')) ?? $mine->first($fits) ?? new VetVaccine;
                $row->forceFill([
                    'business_id' => $business->getKey(), 'animal_id' => $animal->getKey(), 'visit_id' => $visit?->getKey(), 'name' => $name, 'item_id' => $item?->getKey(), 'lot_id' => $lot?->getKey(),
                    'lot_word' => $lot === null ? (($data['lot_word'] ?? null) ?: null) : null, 'count' => $animal->count, 'state' => VetVaccine::GIVEN, 'given_on' => $data['given_on'], 'by_name' => ($data['by_name'] ?? null) ?: null,
                    'note' => ($data['note'] ?? null) ?: null, 'form_key' => $data['form_key'], 'line_no' => $i, 'created_by' => $row->created_by ?? $userId,
                ])->setRelation('animal', $animal)->save();
                self::plan($row);
                $next = empty($data['no_next']) ? (($data['next_on'] ?? null) ?: (self::givenSince($row) ? null : self::listed($business, $name, $animal->species, (string) $data['given_on']))) : null;
                $next === null || self::next($row, $next, $userId);
                Audit::record('health.vet.vaccine.given', $row, summary: (string) __('vet_vaccines.audit.given', ['animal' => $animal->label('bn')], 'bn'), business: $business);
                $out->push($row);
            }

            return $out;
        });
    }

    /** Written by mistake. @throws VetException sold, not_given */
    public static function undo(VetVaccine $row): void
    {
        DB::transaction(function () use ($row) {
            $row = self::lock($row);
            $row->isGiven() || throw self::no('not_given');
            Sells::sold([(string) $row->getKey()]) === [] || throw self::no('sold');
            self::dropNext($row);
            Audit::record('health.vet.vaccine.undone', $row, summary: (string) __('vet_vaccines.audit.undone', ['animal' => $row->animal->label('bn')], 'bn'), business: (string) $row->business_id);

            if ($row->due_on === null) {
                $row->delete();

                return;
            }

            $row->forceFill(['state' => VetVaccine::PLANNED, 'given_on' => null, 'visit_id' => null, 'item_id' => null, 'lot_id' => null, 'lot_word' => null, 'by_name' => null, 'voucher_id' => null, 'form_key' => null, 'line_no' => 0])->save();
            self::plan($row);
        });
    }

    /** Another day. @throws VetException not_open, past */
    public static function move(VetVaccine $row, string $day): void
    {
        DB::transaction(function () use ($row, $day) {
            $row = self::lock($row);
            $row->state === VetVaccine::PLANNED || throw self::no('not_open');
            $day >= self::today() || throw self::no('past', 'due_on');
            $row->forceFill(['due_on' => $day])->save();
            self::plan($row);
        });
    }

    /** Not coming any more. @throws VetException not_open */
    public static function drop(VetVaccine $row): void
    {
        DB::transaction(function () use ($row) {
            $row = self::lock($row);
            $row->state === VetVaccine::PLANNED || throw self::no('not_open');
            $row->forceFill(['state' => VetVaccine::DROPPED])->save();
            self::plan($row);
        });
    }

    /** Called off by mistake: the day waits again. */
    public static function restore(VetVaccine $row): void
    {
        DB::transaction(function () use ($row) {
            $row = self::lock($row);
            $row->state === VetVaccine::DROPPED || throw self::no('not_open');
            $row->forceFill(['state' => VetVaccine::PLANNED])->save();
            self::plan($row);
        });
    }

    /** The animal died, was sold or is here again (VetAnimals\Support\Animals::move, inside its transaction): its days rest or come back. */
    public static function animalMoved(VetAnimal $animal): void
    {
        foreach (VetVaccine::query()->withoutGlobalScope('business')->where('animal_id', $animal->getKey())->where('state', VetVaccine::PLANNED)->orderBy('id')->lockForUpdate()->get() as $row) {
            self::plan($row->setRelation('animal', $animal));
        }
    }

    // --------------------------------------------------------------- reading

    /** Days that wait, up to one, the oldest first. @return Collection<int, VetVaccine> */
    public static function due(Business $business, string $until): Collection
    {
        return self::query($business)->waiting()->where('due_on', '<=', $until)->with(['animal.party'])->orderBy('due_on')->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /** @return array{over: int, today: int, week: int} days that wait; week = today and the six days after it */
    public static function counts(Business $business, ?string $today = null): array
    {
        $today ??= self::today();
        $row = self::query($business)->waiting()->selectRaw('count(*) filter (where due_on < ?) as over, count(*) filter (where due_on = ?) as today, count(*) filter (where due_on between ? and ?) as week', [$today, $today, $today, CareWords::after($today, 6, 'day')])->toBase()->first();

        return ['over' => (int) $row->over, 'today' => (int) $row->today, 'week' => (int) $row->week];
    }

    /** All of an animal: what waits, then what was given, the latest first. @return Collection<int, VetVaccine> */
    public static function ofAnimal(VetAnimal $animal): Collection
    {
        return VetVaccine::query()->withoutGlobalScope('business')->where('animal_id', $animal->getKey())->where('state', '!=', VetVaccine::DROPPED)->with(['lot', 'item'])->orderByRaw("state = 'given'")->orderBy('due_on')->get()
            ->sort(fn (VetVaccine $a, VetVaccine $b) => [$a->isGiven(), $a->isGiven() ? -strtotime($a->given_on->toDateString()) : strtotime($a->due_on->toDateString())] <=> [$b->isGiven(), $b->isGiven() ? -strtotime($b->given_on->toDateString()) : strtotime($b->due_on->toDateString())])->values()->toBase();
    }

    /** Given in this visit. @return Collection<int, VetVaccine> */
    public static function ofVisit(VetVisit $visit): Collection
    {
        return VetVaccine::query()->withoutGlobalScope('business')->where('business_id', $visit->business_id)->where('visit_id', $visit->getKey())->where('state', VetVaccine::GIVEN)->with(['animal', 'item.baseUnit', 'lot'])->orderBy('created_at')->orderBy('line_no')->get()->toBase();
    }

    /** Vaccines of the clinic's goods for the form: "lot:<id>" => name, lot and last day; out of date ones are left out. @return array<string, string> */
    public static function stockOptions(Business $business): array
    {
        $today = self::today();
        $goods = FeedGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', 'vaccine')->whereHas('item', fn ($q) => $q->withoutGlobalScope('business')->where('status', Item::ACTIVE))->with(['item.baseUnit', 'item.stockCost'])->get()->sortBy(fn (FeedGood $g) => mb_strtolower($g->item->name));
        $lots = Lot::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('item_id', $goods->pluck('item_id')->all())->where('status', '!=', Lot::VOID)->where('qty_balance', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', $today))->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('lot_no')->get()->groupBy('item_id');
        $out = [];

        foreach ($goods as $good) {
            $mine = $lots->get($good->item_id, collect());

            foreach ($mine as $lot) {
                $out['lot:'.$lot->getKey()] = $good->item->name.' · '.__('vet_vaccines.lot', ['no' => $lot->lot_no]).($lot->expires_on === null ? '' : ' · '.__('vet_vaccines.until', ['day' => Display::date($lot->expires_on)]));
            }
            // Goods without a lot; none in the store is no reason to leave it out.
            if ($mine->isEmpty()) {
                $out['item:'.$good->item_id] = $good->item->name;
            }
        }

        return $out;
    }

    /** Names to choose from: the clinic's list, then what was given before. @return list<string> */
    public static function names(Business $business): array
    {
        return VetVaccineKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('name')->pluck('name')
            ->concat(self::query($business)->select('name')->distinct()->orderBy('name')->limit(50)->pluck('name'))->unique(fn ($n) => CareWords::key((string) $n))->values()->all();
    }

    /** The next day by the clinic's own list: a line for this animal before one for all; null when there is none. */
    public static function listed(Business $business, string $name, string $species, string $from): ?string
    {
        $kind = VetVaccineKind::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where(fn ($q) => $q->where('species', $species)->orWhereNull('species'))->orderByRaw('species is null')->get()
            ->first(fn (VetVaccineKind $k) => CareWords::key($k->name) === CareWords::key($name));

        return $kind === null ? null : ($kind->again_unit === 'year' ? CareWords::after($from, 12 * $kind->again_n, 'month') : CareWords::after($from, $kind->again_n, $kind->again_unit));
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function no(string $reason, string $field = 'form', array $values = []): VetException
    {
        return new VetException($reason, $values, $field, 'vet_vaccines');
    }

    // ----------------------------------------------------------------- steps

    /** @param list<mixed> $ids @return Collection<int, VetAnimal> locked, in the order of their ids */
    private static function animals(Business $business, array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && Str::isUuid($id))));
        $rows = VetAnimal::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        ($rows->isNotEmpty() && $rows->count() === count($ids)) || throw self::no('animals', 'animals');
        $rows->pluck('party_id')->unique()->count() === 1 || throw self::no('one_owner', 'animals');
        $rows->every(fn (VetAnimal $a) => $a->isHere()) || throw self::no('gone', 'animals');

        return $rows->toBase();
    }

    /** @return array{0: ?Item, 1: ?Lot} */
    private static function stock(Business $business, ?string $pick, string $day): array
    {
        if (blank($pick)) {
            return [null, null];
        }

        [$what, $id] = explode(':', $pick, 2) + [1 => ''];
        Str::isUuid($id) || throw self::no('stock', 'stock');
        $lot = $what === 'lot' ? Lot::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', '!=', Lot::VOID)->find($id) : null;
        $itemId = $what === 'lot' ? $lot?->item_id : $id;
        $good = $itemId === null ? null : FeedGood::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('item_id', $itemId)->where('kind', 'vaccine')->with('item')->first();
        $good !== null || throw self::no('stock', 'stock');
        $lot !== null && $lot->isExpired($day) && throw self::no('expired', 'stock', ['name' => $good->item->name, 'lot' => $lot->lot_no]);

        return [$good->item, $lot];
    }

    private static function lock(VetVaccine $row): VetVaccine
    {
        $animal = VetAnimal::query()->withoutGlobalScope('business')->whereKey($row->animal_id)->lockForUpdate()->firstOrFail();

        return VetVaccine::query()->withoutGlobalScope('business')->whereKey($row->getKey())->lockForUpdate()->firstOrFail()->setRelation('animal', $animal);
    }

    private static function next(VetVaccine $row, string $day, ?string $userId): void
    {
        $next = new VetVaccine;
        $next->forceFill(['business_id' => $row->business_id, 'animal_id' => $row->animal_id, 'name' => $row->name, 'count' => $row->count, 'state' => VetVaccine::PLANNED, 'due_on' => $day, 'after_id' => $row->getKey(), 'created_by' => $userId])->setRelation('animal', $row->animal)->save();
        self::plan($next);
    }

    /** Was the same one given to it on a later day? Then the next day came of that. */
    private static function givenSince(VetVaccine $row): bool
    {
        return VetVaccine::query()->withoutGlobalScope('business')->where('animal_id', $row->animal_id)->where('state', VetVaccine::GIVEN)->where('given_on', '>', $row->given_on->toDateString())->pluck('name')->contains(fn (string $n) => CareWords::key($n) === CareWords::key($row->name));
    }

    /** The next day that came of this one, while it waits. One that was given stands by itself from now on: this one may get a next day again. */
    private static function dropNext(VetVaccine $row): void
    {
        $next = VetVaccine::query()->withoutGlobalScope('business')->where('after_id', $row->getKey())->lockForUpdate()->first();

        if ($next !== null && ! $next->isGiven()) {
            $next->setRelation('animal', $row->animal)->forceFill(['state' => VetVaccine::DROPPED]);
            self::plan($next);
            $next->delete();
        }
        if ($next?->isGiven()) {
            $next->forceFill(['after_id' => null])->save();
        }
    }

    /** The schedule in line with the row, whatever happened. No name of a vaccine in it: others see the calendar too. */
    private static function plan(VetVaccine $row): void
    {
        $wanted = $row->state === VetVaccine::PLANNED && $row->animal->isHere();
        $schedule = $row->schedule_id === null ? null : Schedule::query()->withoutGlobalScope('business')->find($row->schedule_id);

        if ($schedule === null && ! $wanted) {
            return;
        }

        $day = ($row->due_on ?? $row->given_on)->toDateString();
        $schedule ??= new Schedule;
        $schedule->forceFill([
            'business_id' => $row->business_id, 'schedule_type' => self::TYPE, 'title' => mb_substr((string) __('vet_vaccines.schedule', ['animal' => $row->animal->label('bn')], 'bn'), 0, 120), 'rule' => ['freq' => 'once'], 'starts_on' => $day,
            'remind_before_days' => 0, 'attributes' => ['vet_vaccine_id' => (string) $row->getKey(), 'generate_from' => $day], 'status' => $wanted ? Schedule::ACTIVE : ($row->isGiven() ? Schedule::COMPLETED : Schedule::CANCELLED),
        ]);
        $schedule->exists || $schedule->created_by = $row->created_by;
        $schedule->save();
        $row->schedule_id === null && $row->forceFill(['schedule_id' => $schedule->getKey()])->save();
        $dates = fn () => DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey());
        $open = [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED];

        if ($wanted) {
            $dates()->where('due_on', '!=', $day)->delete();
            $dates()->where('due_on', $day)->whereNotIn('status', $open)->update(['status' => ScheduleEngine::reopenStatus($day), 'done_on' => null, 'updated_at' => now()]);
            ScheduleEngine::generate($schedule);

            return;
        }

        $row->isGiven()
            ? $dates()->whereIn('status', $open)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $row->given_on->toDateString(), 'updated_at' => now()])
            : $dates()->whereIn('status', $open)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
