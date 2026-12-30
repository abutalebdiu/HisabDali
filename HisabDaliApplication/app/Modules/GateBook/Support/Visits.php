<?php

namespace App\Modules\GateBook\Support;

use App\Models\Business;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\GateBook\Models\GateVisit;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Privacy\Retention;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * M50.06 The only writer of gate_visits.
 *
 *  - Whoever wrote a line mends it the same day; later, and lines of others,
 *    only who has community.building.visit.update, with a reason.
 *  - Taking a line away empties name and number; that somebody came stays.
 *  - A line without a time out counts as out after so many hours: state() and
 *    inside() read that from the time in, so no job has to close it.
 *  - purge() deletes for good what is older than the days of the building,
 *    every night, also while the book or the module is off.
 *  - The change log never has a name or a number, nor whose number it was.
 *
 * Added by hand (batch 51).
 */
final class Visits
{
    // -------------------------------------------------------------- writing

    /**
     * Somebody came. Two presses of one form: once.
     *
     * @param  array{flat: string, kind: string, name: string, mobile?: ?string, people: int, time?: ?string, form_key: string}  $data
     *
     * @throws FlatException off, flat, time
     */
    public static function add(Business $business, array $data, string $userId): void
    {
        DB::transaction(function () use ($business, $data, $userId) {
            GateBook::holdOpen($business);
            $row = new GateVisit;
            $row->forceFill(['id' => $row->newUniqueId(), 'business_id' => $business->getKey(), 'asset_id' => self::flat($business, $data['flat']), 'form_key' => $data['form_key'], 'created_by' => $userId]);
            self::fill($row, $data, self::at($data['time'] ?? null, CarbonImmutable::now()));
            $row->mobile = $data['mobile'] ?? null;
            $row->updateTimestamps();
            // The unique index on form_key takes the second press, also at the same moment.
            DB::table('gate_visits')->insertOrIgnore($row->getAttributes());
        });
    }

    /** They left, now. @throws FlatException off, removed, not_written */
    public static function out(Business $business, GateVisit $visit, string $userId): GateVisit
    {
        return DB::transaction(function () use ($business, $visit, $userId) {
            GateBook::holdOpen($business);
            $row = self::locked($business, $visit);

            if ($row->state() === GateVisit::OUT) {
                return $row;
            }

            $row->state() === GateVisit::INSIDE || throw self::no($row->state());
            $row->forceFill(['out_at' => now(), 'out_by' => $userId])->save();

            return $row;
        });
    }

    /** "Out" was pressed by mistake: they are still inside. Whoever pressed it, the same day, or who may mend the line. @throws FlatException */
    public static function back(Business $business, GateVisit $visit, string $userId): GateVisit
    {
        return DB::transaction(function () use ($business, $visit, $userId) {
            GateBook::holdOpen($business);
            $row = self::locked($business, $visit);
            $row->removed_at === null || throw self::no('removed');

            if ($row->out_at === null) {
                return $row;
            }

            self::mayBack($row, $userId) || throw self::no('not_yours');
            $row->forceFill(['out_at' => null, 'out_by' => null])->save();

            return $row;
        });
    }

    /**
     * What was written is put right. An empty mobile leaves the one that is kept (the form does not show it); no_mobile takes it away.
     *
     * @param  array<string, mixed>  $data  as add(), and no_mobile, reason
     *
     * @throws FlatException off, removed, not_yours, reason, flat, time, after_out
     */
    public static function change(Business $business, GateVisit $visit, array $data, string $userId): GateVisit
    {
        return DB::transaction(function () use ($business, $visit, $data, $userId) {
            GateBook::holdOpen($business);
            $row = self::locked($business, $visit);
            $reason = self::reason($row, $data['reason'] ?? null, $userId);
            $was = [$row->name, $row->mobile];
            (string) $row->asset_id === (string) $data['flat'] || $row->asset_id = self::flat($business, $data['flat']);
            // The form shows hour and minute only: the same ones are no change.
            $same = in_array($data['time'] ?? null, [null, $row->in_at->setTimezone('Asia/Dhaka')->format('H:i')], true);
            $at = $same ? $row->in_at : self::at($data['time'], CarbonImmutable::instance($row->created_at));
            $row->out_at === null || $at <= $row->out_at || throw self::no('after_out', 'time');
            $plain = $row->only(['asset_id', 'kind', 'people']);
            self::fill($row, $data, $at);

            if (! empty($data['no_mobile']) || filled($data['mobile'] ?? null)) {
                $row->mobile = empty($data['no_mobile']) ? $data['mobile'] : null;
            }

            $fields = array_keys(array_filter(['flat' => $row->isDirty('asset_id'), 'kind' => $plain['kind'] !== $row->kind, 'people' => $plain['people'] !== $row->people, 'time' => ! $same, 'name' => $was[0] !== $row->name, 'mobile' => $was[1] !== $row->mobile]));

            if ($fields === []) {
                return $visit;
            }

            $row->forceFill(['changed_by' => $userId]);
            $reason === null || $row->reason = $reason;
            $row->save();
            self::log('changed', $row, ['fields' => $fields, 'with_reason' => $reason !== null]);

            return $row;
        });
    }

    /** Written by mistake: name and number go, the line stays as "taken away". @throws FlatException off, removed, not_yours, reason */
    public static function remove(Business $business, GateVisit $visit, ?string $reason, string $userId): void
    {
        DB::transaction(function () use ($business, $visit, $reason, $userId) {
            GateBook::holdOpen($business);
            $row = self::locked($business, $visit);
            $why = self::reason($row, $reason, $userId);
            [$row->name, $row->mobile, $row->reason] = [null, null, $why];
            $row->forceFill(['removed_at' => now(), 'changed_by' => $userId])->save();
            self::log('removed', $row, ['with_reason' => $why !== null]);
        });
    }

    /** The whole mobile of one line, written in the change log, only so many in an hour. @throws FlatException off, removed, no_mobile, many */
    public static function number(Business $business, GateVisit $visit, string $userId): string
    {
        GateBook::isOn($business) || throw self::no('off');
        $visit->removed_at === null || throw self::no('removed');
        $mobile = $visit->mobile ?? throw self::no('no_mobile');
        $key = 'gate-number:'.$business->getKey().':'.$userId;
        RateLimiter::tooManyAttempts($key, GateBook::get('numbers_per_hour')) && throw self::no('many', 'form', ['minutes' => Display::number((int) ceil(RateLimiter::availableIn($key) / 60))]);
        RateLimiter::hit($key, 3600);
        self::log('number_seen', $visit);

        return $mobile;
    }

    // -------------------------------------------------------------- the end

    /** Every night: lines older than the days of their building go for good. What a super admin put on hold stays. @return int lines */
    public static function purge(): int
    {
        $gone = 0;

        Retention::free(Business::query(), 'mobile_numbers', 'id')->whereIn('id', DB::table('gate_visits')->select('business_id'))->eachById(function (Business $business) use (&$gone) {
            // One that fails does not hold up the others.
            try {
                $gone += DB::table('gate_visits')->where('business_id', $business->getKey())->where('day', '<', GateBook::firstDay($business))->delete();
            } catch (Throwable $e) {
                report($e);
            }
        });

        return $gone;
    }

    /** The owner deletes the account: the gate books of the closed buildings go. */
    public static function forget(string $userId): void
    {
        DB::table('gate_visits')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->delete();
    }

    // -------------------------------------------------------------- reading

    /** Lines that are kept: nothing older than the days of the building, also before the job of the night. @return Builder<GateVisit> */
    public static function query(Business $business): Builder
    {
        return GateVisit::query()->withoutGlobalScope('business')->where('gate_visits.business_id', $business->getKey())->where('day', '>=', GateBook::firstDay($business));
    }

    /** Who is inside now. @return Builder<GateVisit> */
    public static function inside(Business $business): Builder
    {
        return self::query($business)->whereNull('removed_at')->whereNull('out_at')->where('in_at', '>', GateBook::openSince());
    }

    /** People inside now, who came today and who left today. @return array{inside: int, in: int, out: int} */
    public static function figures(Business $business): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $lines = fn () => self::query($business)->whereNull('removed_at');

        return ['inside' => (int) self::inside($business)->sum('people'), 'in' => (int) $lines()->where('day', $today->toDateString())->sum('people'), 'out' => (int) $lines()->where('out_at', '>=', $today->utc())->sum('people')];
    }

    /** 'own': the writer, the same day; 'reason': with a reason; null: not at all. */
    public static function right(GateVisit $visit, string $userId): ?string
    {
        return match (true) {
            $visit->removed_at !== null => null,
            (string) $visit->created_by === $userId && self::isToday($visit->created_at) && Access::allows('community.building.visit.create') => 'own',
            Access::allows('community.building.visit.update') => 'reason',
            default => null,
        };
    }

    public static function mayBack(GateVisit $visit, string $userId): bool
    {
        return $visit->removed_at === null && $visit->out_at !== null && (((string) $visit->out_by === $userId && self::isToday($visit->out_at)) || self::right($visit, $userId) !== null);
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $data */
    private static function fill(GateVisit $row, array $data, CarbonImmutable $at): void
    {
        $row->forceFill(['kind' => $data['kind'], 'people' => (int) $data['people'], 'in_at' => $at, 'day' => $at->setTimezone('Asia/Dhaka')->toDateString()]);
        $row->name = $data['name'];
    }

    /**
     * "21:30" as the last time a clock showed that before $by: at half past
     * midnight it is yesterday evening. A clock that runs a little ahead is now.
     *
     * @throws FlatException time
     */
    private static function at(?string $clock, CarbonImmutable $by): CarbonImmutable
    {
        if (blank($clock)) {
            return $by->utc();
        }

        $at = $by->setTimezone('Asia/Dhaka')->setTimeFromTimeString($clock);

        if ($at > $by) {
            $at = $at <= $by->addMinutes(5) ? $by : $at->subDay();
        }

        $at < $by->subHours(GateBook::get('back_hours')) && throw self::no('time', 'time', ['n' => Display::number(GateBook::get('back_hours'))]);

        return $at->utc();
    }

    /** Id of a flat in use, null for the office. @throws FlatException flat */
    private static function flat(Business $business, string $id): ?string
    {
        if ($id === GateVisit::OFFICE) {
            return null;
        }

        return Flat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereKey($id)->exists() ? $id : throw self::no('flat', 'flat');
    }

    /** What is written beside a late change; null for the writer of today. @throws FlatException removed, not_yours, reason */
    private static function reason(GateVisit $row, ?string $reason, string $userId): ?string
    {
        $row->removed_at === null || throw self::no('removed');
        $right = self::right($row, $userId) ?? throw self::no('not_yours');
        $reason = trim((string) $reason);

        if ($right === 'own') {
            return $reason === '' ? null : $reason;
        }

        return mb_strlen($reason) >= 3 ? $reason : throw self::no('reason', 'reason');
    }

    private static function isToday(mixed $at): bool
    {
        return $at !== null && CarbonImmutable::parse($at)->setTimezone('Asia/Dhaka')->toDateString() === GateBook::today();
    }

    private static function locked(Business $business, GateVisit $visit): GateVisit
    {
        return self::query($business)->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, string> $values */
    private static function no(string $why, string $field = 'form', array $values = []): FlatException
    {
        return new FlatException($why, $values, $field, 'gate_book');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, GateVisit $visit, array $meta = []): void
    {
        Audit::record('community.building.visit.'.$what, $visit, summary: __('gate_book.audit.'.$what, [], 'bn'), meta: $meta, business: (string) $visit->business_id);
    }
}
