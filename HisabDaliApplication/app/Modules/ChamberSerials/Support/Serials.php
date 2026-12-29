<?php

namespace App\Modules\ChamberSerials\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPatients\Support\ChamberException;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberMessage;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M76.01 The only writer of chamber_serials: a number is given, somebody came,
 * is called, was seen, did not come, moves to another day or is cancelled.
 * One writer at a time for a chamber (ChamberSettings::lock), so two people
 * who press together get two numbers; a number is never given twice, also not
 * after it was cancelled. Numbers run by day, sitting and chamber (M76.04). SMS go after everything is written (SerialSms). The
 * change log holds serial and day, nothing else. Added by hand (batch 44).
 */
final class Serials
{
    /** From which state to which: everything else is refused. */
    private const WAYS = [
        ChamberSerial::BOOKED => [ChamberSerial::WAITING, ChamberSerial::IN, ChamberSerial::DONE, ChamberSerial::ABSENT],
        ChamberSerial::WAITING => [ChamberSerial::IN, ChamberSerial::DONE, ChamberSerial::ABSENT],
        ChamberSerial::IN => [ChamberSerial::DONE, ChamberSerial::WAITING],
        ChamberSerial::DONE => [ChamberSerial::IN],
        ChamberSerial::ABSENT => [ChamberSerial::WAITING],
        ChamberSerial::CANCELLED => [],
    ];

    // --------------------------------------------------------------- reading

    /** @return Builder<ChamberSerial> */
    public static function query(Business $b): Builder
    {
        return ChamberSerial::query()->withoutGlobalScope('business')->where('chamber_serials.business_id', $b->getKey());
    }

    public static function find(Business $b, ?string $id): ?ChamberSerial
    {
        return $id !== null && Str::isUuid($id) ? self::query($b)->find($id) : null;
    }

    /**
     * A day by sitting: its hours (null on a day without them) and its serials
     * by number. Sittings without serials are there too, and serials whose
     * sitting is no more have a row of their own.
     *
     * @return Collection<int, object{from: string, until: ?string, schedule: ?Schedule, max: ?int, minutes: ?int, off: bool, why: ?string, moved: bool, serials: Collection<int, ChamberSerial>, taken: int, in: Collection<int, ChamberSerial>, waiting: Collection<int, ChamberSerial>, booked: Collection<int, ChamberSerial>, done: int, next: ?ChamberSerial, place: ?string}>
     */
    public static function day(Business $b, string $day, ?string $place = null): Collection
    {
        return self::sittings(Hours::on($b, $day, $place), self::query($b)->where('day', $day)->when($place, fn (Builder $q) => $q->where('place_id', $place))->with('patient')->orderBy('from_time')->orderBy('number')->get());
    }

    /** How many have a serial, by day and sitting ("2027-01-02 17:00" => 12). @return array<string, int> */
    public static function taken(Business $b, string $from, string $to, ?string $place = null): array
    {
        return self::query($b)->when($place, fn (Builder $q) => $q->where('place_id', $place))->whereBetween('day', [$from, $to])->where('state', '!=', ChamberSerial::CANCELLED)->groupBy('day', 'from_time')->selectRaw('day, from_time, count(*) as n')->toBase()->get()
            ->mapWithKeys(fn (object $r) => [substr((string) $r->day, 0, 10).' '.$r->from_time => (int) $r->n])->all();
    }

    /** "আনুমানিক" time of a serial, only where the chamber wrote minutes for one patient. */
    public static function about(ChamberSerial $serial, ?int $minutes): ?string
    {
        if ($minutes === null || $serial->from_time === '') {
            return null;
        }

        $at = CarbonImmutable::parse('2027-01-01 '.$serial->from_time)->addMinutes($minutes * ($serial->number - 1));

        return $at->toDateString() === '2027-01-01' ? $at->format('H:i') : null;
    }

    /** The minutes the sitting of this serial has for one patient. */
    public static function minutes(ChamberSerial $serial): ?int
    {
        $minutes = $serial->schedule === null ? null : (Hours::more($serial->schedule)['minutes'] ?? null);

        return $minutes === null ? null : (int) $minutes;
    }

    // --------------------------------------------------------------- writing

    /**
     * The next number of a day. A form sent twice (form_key) gives one.
     *
     * @param  array{day: string, sitting?: ?string, kind: string, patient?: ?string, follows?: ?string, by_phone?: bool, sure?: bool, form_key?: ?string, place?: ?string}  $data  sitting: id of the schedule; empty = the only one of the day, or the one of now; place: the chamber (M76.04), a sitting decides over it
     *
     * @throws ChamberException which, shut (chamber), kind, far, old, off, sitting, shut, patient, follow; past, full, patient_there (ask: sure)
     */
    public static function give(Business $given, array $data, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($given, $data, $userId) {
            $b = self::lock((string) $given->getKey());
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            $patient = Patients::forSerial($b, $data['patient'] ?? null);
            $before = blank($data['follows'] ?? null) ? null : (self::find($b, (string) $data['follows']) ?? throw self::no('follow', [], 'follows'));
            $before !== null && ($before->day->toDateString() >= (string) $data['day'] || $before->state !== ChamberSerial::DONE) && throw self::no('follow', [], 'day');

            // The one who comes again is the same patient, as long as his name is kept.
            if ($before !== null && $patient === null && $before->patient_id !== null && ! $before->patient?->isWiped() && PatientGate::open($b)) {
                $patient = $before->patient;
            }

            $serial = self::write($b, ['place' => $data['place'] ?? $before?->place_id] + $data + ['patient_id' => $patient?->getKey(), 'follows_id' => $before?->getKey()], $userId);
            self::log('given', $serial);

            return $serial;
        });
    }

    /**
     * To another day: a new number there, the old one is cancelled.
     *
     * @param  array{sitting?: ?string, sure?: bool, form_key?: ?string, place?: ?string}  $data  place: empty = the same chamber
     *
     * @throws ChamberException as give(), move, same_day, has_fee
     */
    public static function move(ChamberSerial $given, string $day, array $data, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($given, $day, $data, $userId) {
            [$b, $old] = self::fresh($given);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::query($b)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            in_array($old->state, [ChamberSerial::BOOKED, ChamberSerial::WAITING, ChamberSerial::ABSENT], true) || throw self::no('move');
            self::noFee($old);
            $new = self::write($b, ['day' => $day, 'kind' => $old->kind, 'by_phone' => true, 'patient_id' => $old->patient_id, 'follows_id' => $old->follows_id] + array_filter($data, fn ($v) => $v !== null) + ['place' => $old->place_id], $userId, $old);
            // "before" stays empty: this cancelling is not taken back alone.
            $old->forceFill(['state' => ChamberSerial::CANCELLED, 'before' => null, 'why' => null, 'ended_at' => now()])->save();
            self::log('moved', $new, ['from' => $old->day->toDateString(), 'number' => $old->number]);

            return $new;
        });
    }

    /** @throws ChamberException way, ahead, has_fee, shut (chamber) */
    public static function step(ChamberSerial $given, string $to, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($given, $to) {
            [$b, $serial] = self::fresh($given);

            // The same press twice.
            if ($serial->state === $to) {
                return $serial;
            }

            in_array($to, self::WAYS[$serial->state], true) || throw self::no('way', ['serial' => $serial->label()]);
            $serial->day->toDateString() > ChamberSettings::today() && throw self::no('ahead');
            $to === ChamberSerial::ABSENT && self::noFee($serial);
            self::mayOpen($b, $serial, $to);

            return self::to($b, $serial, $to);
        });
    }

    /**
     * "পরের জন": who is in was seen, and the next one who waits comes in.
     *
     * @param  ?string  $seen  id of the serial the page showed as being in ('' = nobody): a second press, or one of somebody else meanwhile, does nothing; null = not asked
     * @param  ?string  $place  the chamber; null = the one of the sitting at that time
     */
    public static function next(Business $given, string $day, string $from, string $userId, ?string $seen = null, ?string $place = null): ?ChamberSerial
    {
        return DB::transaction(function () use ($given, $day, $from, $seen, $place) {
            $b = self::lock((string) $given->getKey());
            $day > ChamberSettings::today() && throw self::no('ahead');
            $place ??= Places::on($b) ? (Hours::on($b, $day)->firstWhere('from', $from)?->place ?? self::query($b)->where('day', $day)->where('from_time', $from)->whereIn('state', [ChamberSerial::IN, ChamberSerial::WAITING])->orderBy('state')->value('place_id')) : null;
            $rows = self::query($b)->where('day', $day)->where('from_time', $from)->when($place, fn (Builder $q) => $q->where('place_id', $place))->whereIn('state', [ChamberSerial::IN, ChamberSerial::WAITING])->orderBy('number')->lockForUpdate()->get();
            $in = $rows->where('state', ChamberSerial::IN);

            if ($seen !== null && $seen !== (string) $in->first()?->getKey()) {
                return $in->first();
            }

            $in->each(fn (ChamberSerial $s) => self::to($b, $s, ChamberSerial::DONE));
            $next = $rows->firstWhere('state', ChamberSerial::WAITING);

            return $next === null ? null : self::to($b, $next, ChamberSerial::IN);
        });
    }

    /** The last step is taken back, once. @throws ChamberException nothing, has_fee, shut (chamber) */
    public static function undo(ChamberSerial $given, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($given) {
            [$b, $serial] = self::fresh($given);
            $serial->before === null && throw self::no('nothing');
            $to = $serial->before;
            self::mayOpen($b, $serial, $to);
            $clear = ['why' => null, 'ended_at' => null] + match ($to) {
                ChamberSerial::BOOKED => ['came_at' => null, 'in_at' => null, 'done_at' => null],
                ChamberSerial::WAITING => ['in_at' => null, 'done_at' => null],
                ChamberSerial::IN => ['done_at' => null],
                default => [],
            };
            $to === ChamberSerial::ABSENT && $clear['ended_at'] = $serial->ended_at ?? now();
            $serial->forceFill(['state' => $to, 'before' => null] + $clear)->save();
            self::log('undone', $serial, ['state' => $to]);

            return $serial;
        });
    }

    /** @throws ChamberException why, way, has_fee */
    public static function cancel(ChamberSerial $given, string $why, string $userId): ChamberSerial
    {
        return DB::transaction(function () use ($given, $why) {
            [, $serial] = self::fresh($given);

            if ($serial->state === ChamberSerial::CANCELLED) {
                return $serial;
            }

            in_array($why, ChamberSerial::WHY, true) || throw self::no('why', [], 'why');
            self::noFee($serial);
            $serial->forceFill(['before' => $serial->state, 'state' => ChamberSerial::CANCELLED, 'why' => $why, 'ended_at' => now()])->save();
            self::log('cancelled', $serial, ['why' => $why]);

            return $serial;
        });
    }

    // ------------------------------------------------------ called by Hours

    /** Days from $from on with a serial that still stands at this sitting. @return list<string> */
    public static function daysOf(Business $b, string $scheduleId, string $from): array
    {
        return self::query($b)->where('schedule_id', $scheduleId)->where('day', '>=', $from)->distinct()->orderBy('day')->toBase()->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    /** How many are still to be seen on these days. @param list<string> $days */
    public static function openOn(Business $b, array $days, ?string $scheduleId = null, ?string $place = null): int
    {
        return $days === [] ? 0 : self::query($b)->whereIn('day', $days)->when($place, fn (Builder $q) => $q->where('place_id', $place))->when($scheduleId, fn (Builder $q) => $q->where('schedule_id', $scheduleId))->whereIn('state', ChamberSerial::OPEN)->count();
    }

    /** The serials of a sitting on one day go along with its new time. @throws ChamberException taken */
    public static function toSitting(Business $b, Schedule $old, Schedule $new, string $day, string $from): void
    {
        $rows = fn () => self::query($b)->where('day', $day)->where('schedule_id', $old->getKey());

        if ($rows()->exists()) {
            self::query($b)->where('day', $day)->where('from_time', $from)->where(fn (Builder $q) => $q->whereRaw('place_id is not distinct from ?::uuid', [Hours::place($new)]))->where(fn (Builder $q) => $q->whereNull('schedule_id')->orWhere('schedule_id', '!=', $old->getKey()))->exists() && throw new ChamberException('taken', ['when' => Hours::dayText($day)], 'from', 'chamber_hours');
            $rows()->update(['schedule_id' => $new->getKey(), 'from_time' => $from, 'updated_at' => now()]);
        }
    }

    /** M01.05: the owner's account is deleted and the chamber closed with it: who had which serial goes. */
    public static function forget(string $userId): void
    {
        DB::transaction(function () use ($userId) {
            $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->pluck('id')->all();
            SerialSms::forget($closed);
            DB::table('chamber_serials')->whereIn('business_id', $closed)->update(['patient_id' => null]);
            Patients::forget($userId);
            Places::forget($closed);
        });
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $data day, sitting, kind, by_phone, sure, form_key, patient_id, follows_id, place @param ?ChamberSerial $instead the one that moves */
    private static function write(Business $b, array $data, string $userId, ?ChamberSerial $instead = null): ChamberSerial
    {
        in_array($data['kind'] ?? null, ChamberSerial::KINDS, true) || throw self::no('kind', [], 'kind');
        [$day, $today, $sure] = [(string) $data['day'], ChamberSettings::today(), (bool) ($data['sure'] ?? false)];
        $day > CarbonImmutable::parse($today)->addDays($n = (int) ChamberSettings::get('ahead_days'))->toDateString() && throw self::no('far', ['n' => Display::number($n)], 'day');
        $day < CarbonImmutable::parse($today)->subDays($n = (int) ChamberSettings::get('back_days'))->toDateString() && throw self::no('old', ['n' => Display::number($n)], 'day');
        $sitting = self::sitting($b, $day, $data['sitting'] ?? null, Places::on($b) ? ($data['place'] ?? null) : null);
        $from = $sitting->from ?? '';
        $place = Places::open($b, $sitting === null ? ($data['place'] ?? null) : $sitting->place);
        $instead !== null && $instead->day->toDateString() === $day && $instead->from_time === $from && $instead->place_id === $place && throw self::no('same_day', [], 'day');
        $sure || ! ($day < $today || ($day === $today && $sitting !== null && $sitting->until < ChamberSettings::clock())) || throw self::no('past', [], 'sure', true);
        $there = self::query($b)->where('day', $day)->where('from_time', $from)->when($place, fn (Builder $q) => $q->where('place_id', $place));
        $taken = (clone $there)->where('state', '!=', ChamberSerial::CANCELLED)->count();
        $taken >= ($most = (int) ChamberSettings::get('day_max')) && throw self::no('too_many', ['n' => Display::number($most)], 'day');
        $sure || ($sitting->max ?? null) === null || $taken < $sitting->max || throw self::no('full', ['n' => Display::number($taken)], 'sure', true);
        $patient = $data['patient_id'] ?? null;
        $sure || $patient === null || ! (clone $there)->where('patient_id', $patient)->whereIn('state', ChamberSerial::OPEN)->exists() || throw self::no('patient_there', [], 'sure', true);
        $phone = (bool) ($data['by_phone'] ?? false);
        // Who stands at the desk today is here; everybody else is expected.
        $here = ! $phone && $day <= $today;
        $serial = new ChamberSerial;
        $serial->forceFill([
            'business_id' => $b->getKey(), 'place_id' => $place, 'day' => $day, 'schedule_id' => $sitting?->schedule->getKey(), 'from_time' => $from, 'number' => 1 + (int) (clone $there)->max('number'), 'kind' => $data['kind'], 'state' => $here ? ChamberSerial::WAITING : ChamberSerial::BOOKED,
            'patient_id' => $patient, 'follows_id' => $data['follows_id'] ?? null, 'by_phone' => $phone, 'came_at' => $here ? now() : null, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
        ])->save();
        SerialSms::later($serial, ChamberMessage::GIVEN);

        return $serial;
    }

    /** The sitting a serial belongs to, or null on a day without hours. A sitting that is named decides over the chamber. @throws ChamberException off, sitting */
    private static function sitting(Business $b, string $day, ?string $id, ?string $place): ?object
    {
        $all = Hours::on($b, $day, filled($id) ? null : $place);

        if (filled($id)) {
            $one = $all->first(fn (object $s) => (string) $s->schedule->getKey() === strtolower((string) $id)) ?? throw self::no('sitting', [], 'sitting');

            return $one->off ? throw self::no('off', ['why' => (string) $one->why], 'day') : $one;
        }

        if ($all->isEmpty()) {
            return null;
        }

        $open = $all->reject(fn (object $s) => $s->off)->values();
        $open->isEmpty() && throw self::no('off', ['why' => (string) $all->first()->why], 'day');

        if ($open->count() === 1) {
            return $open->first();
        }

        // Today the one of now or the next one; on another day somebody has to say which.
        return $day === ChamberSettings::today() ? ($open->first(fn (object $s) => $s->until >= ChamberSettings::clock()) ?? $open->last()) : throw self::no('sitting', [], 'sitting');
    }

    /** One step, with its time. */
    private static function to(Business $b, ChamberSerial $serial, string $to): ChamberSerial
    {
        $now = now();
        $times = match ($to) {
            ChamberSerial::WAITING => ['came_at' => $serial->came_at ?? $now, 'in_at' => null, 'ended_at' => null],
            ChamberSerial::IN => ['came_at' => $serial->came_at ?? $now, 'in_at' => $serial->in_at ?? $now, 'done_at' => null],
            ChamberSerial::DONE => ['came_at' => $serial->came_at ?? $now, 'in_at' => $serial->in_at ?? $now, 'done_at' => $now],
            default => ['ended_at' => $now],
        };
        $serial->forceFill(['before' => $serial->state, 'state' => $to] + $times)->save();
        $to === ChamberSerial::DONE && $serial->patient_id !== null && Patients::visited((string) $serial->patient_id, $serial->day->toDateString());
        in_array($to, [ChamberSerial::IN, ChamberSerial::DONE], true) && SerialSms::nearLater($b, $serial->day->toDateString(), $serial->from_time, $serial->place_id);
        self::log('step', $serial, ['state' => $to]);

        return $serial;
    }

    /**
     * @param  Collection<int, object>  $hours
     * @param  Collection<int, ChamberSerial>  $serials
     * @return Collection<int, object>
     */
    private static function sittings(Collection $hours, Collection $serials): Collection
    {
        $groups = $serials->groupBy(fn (ChamberSerial $s) => $s->from_time.'|'.$s->place_id);
        $rows = $hours->sortBy('off')->values()->map(fn (object $h) => self::board($h->from, $h, $groups->pull($h->from.'|'.$h->place, collect())));

        // What is left stands at a time that is no sitting of this day.
        return $rows->concat($groups->map(fn (Collection $list) => self::board((string) $list->first()->from_time, null, $list))->values())->sortBy('from')->values();
    }

    /** @param Collection<int, ChamberSerial> $serials */
    private static function board(string $from, ?object $h, Collection $serials): object
    {
        $of = fn (string $state) => $serials->where('state', $state)->values();
        $waiting = $of(ChamberSerial::WAITING);

        return (object) ['from' => $from, 'until' => $h?->until, 'schedule' => $h?->schedule, 'max' => $h?->max, 'minutes' => $h?->minutes, 'off' => $h !== null && $h->off, 'why' => $h?->why, 'moved' => $h !== null && $h->moved,
            'serials' => $serials->values(), 'taken' => $serials->where('state', '!=', ChamberSerial::CANCELLED)->count(), 'in' => $of(ChamberSerial::IN), 'waiting' => $waiting, 'booked' => $of(ChamberSerial::BOOKED), 'done' => $of(ChamberSerial::DONE)->count(), 'next' => $waiting->first(), 'place' => $h === null ? $serials->first()?->place_id : $h->place];
    }

    private static function lock(string $id): Business
    {
        ChamberSettings::lock($id);

        return Business::query()->findOrFail($id);
    }

    /** @return array{0: Business, 1: ChamberSerial} */
    private static function fresh(ChamberSerial $given): array
    {
        return [self::lock((string) $given->business_id), ChamberSerial::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** Nobody comes back into the queue of a chamber that was closed meanwhile (M76.04). @throws ChamberException shut (chamber) */
    private static function mayOpen(Business $b, ChamberSerial $serial, string $to): void
    {
        $serial->place_id === null || $serial->isOpen() || ! in_array($to, ChamberSerial::OPEN, true) || Places::open($b, $serial->place_id);
    }

    /** Money was taken for this visit: first it goes back (M76.02). @throws ChamberException has_fee */
    private static function noFee(ChamberSerial $serial): void
    {
        class_exists(VisitFees::class) && VisitFees::of($serial) !== null && throw self::no('has_fee', ['serial' => $serial->label()]);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, ChamberSerial $serial, array $meta = []): void
    {
        Audit::record('health.chamber.serial.'.$what, $serial, summary: __('chamber_serials.audit.'.$what, ['serial' => $serial->plain('bn'), 'state' => __('chamber_serials.states.'.$serial->state, [], 'bn')], 'bn'), meta: $meta, business: (string) $serial->business_id);
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form', bool $asks = false): ChamberException
    {
        return new ChamberException($reason, $values, $field, 'chamber_serials', $asks);
    }
}
