<?php

namespace App\Modules\Committees\Support;

use App\Models\Business;
use App\Modules\Committees\Models\Committee;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M48.01 The only writer of committees. One managing committee at a time: a
 * new one ends the old one on the day it begins, with a yes; one of long ago
 * is written with its last day and may not lie over another. Nothing here
 * knows a mosque: M49 to M51 can use it. Added by hand (batch 29).
 */
final class Committees
{
    /**
     * @param  array<string, mixed>  $data  name, kind, kind_words, from_on, until_on, ended_on, approved_by, notes; end_old (yes, end the present one); new ones also form_key, copy (id of an old committee), seats (which of its seats go along)
     *
     * @throws CommunityException end_old, open_first, overlap, until_first, seat_before, seat_after
     */
    public static function save(Business $business, ?Committee $committee, array $data, string $userId): Committee
    {
        return DB::transaction(function () use ($business, $committee, $data, $userId) {
            People::lock($business);
            $new = $committee === null;

            if ($new && filled($data['form_key'] ?? null) && ($done = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            $row = $new ? (new Committee)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $data['form_key'] ?? null]) : self::fresh($committee);
            $was = $new ? null : $row->from_on->toDateString();
            $before = $new ? [] : self::facts($row);
            $row->fill(array_intersect_key($data, array_flip($row->getFillable())));
            $row->kind === 'other' || $row->kind_words = null;
            array_key_exists('ended_on', $data) && $row->ended_on = $data['ended_on'];
            self::days($row);
            self::fits($business, $row, (bool) ($data['end_old'] ?? false));
            $new || self::moveSeats($row, (string) $was);
            $row->save();

            if ($new && filled($data['copy'] ?? null)) {
                $old = self::query($business)->whereKey($data['copy'])->first() ?? throw self::no('copy', [], 'copy');
                Seats::copy($old, $row, array_map(strval(...), (array) ($data['seats'] ?? [])));
            }

            $changes = $new ? [] : Audit::compare($before, self::facts($row));
            ($new || $changes !== []) && self::log($new ? 'created' : 'updated', $row, $changes);

            return $row;
        });
    }

    /** Its work is over. @throws CommunityException not_open, until_first, seat_after */
    public static function end(Committee $committee, string $day, ?string $words): Committee
    {
        return self::under($committee, function (Committee $row) use ($day, $words) {
            $row->isOpen() || throw self::no('not_open', ['name' => $row->name]);
            $row->forceFill(['ended_on' => $day, 'end_words' => $words]);
            self::days($row, 'day');
            $row->seats()->where('from_on', '>', $day)->exists() && throw self::no('seat_after', [], 'day');
            $row->save();
            self::log('ended', $row);
        });
    }

    /** Ended by mistake. @throws CommunityException open, there_is_one */
    public static function reopen(Committee $committee): Committee
    {
        return self::under($committee, function (Committee $row) {
            $row->isOpen() && throw self::no('open', ['name' => $row->name]);

            if ($row->kind === Committee::MANAGING) {
                $later = self::others($row)->orderByDesc('from_on')->first();
                $later !== null && ($later->isOpen() || $later->ended_on->gt($row->from_on)) && throw self::no('there_is_one', ['name' => $later->name]);
            }

            $row->forceFill(['ended_on' => null, 'end_words' => null])->save();
            self::log('reopened', $row);
        });
    }

    /** Written by mistake: only while nobody is in it. @throws CommunityException has_people */
    public static function delete(Committee $committee): void
    {
        self::under($committee, function (Committee $row) {
            $row->seats()->exists() && throw self::no('has_people', ['name' => $row->name]);
            self::log('deleted', $row);
            $row->delete();
        });
    }

    /** The managing committee of now, or null. */
    public static function managing(Business $business): ?Committee
    {
        return self::query($business)->where('kind', Committee::MANAGING)->whereNull('ended_on')->first();
    }

    /** Words that are only right for a mosque. */
    public static function mosque(Business $business): bool
    {
        return CommunityAccess::start($business) === CommunityAccess::MODULES['M48'];
    }

    /** Section 18 of the cooperative law: how many years a managing committee has, only for a registered cooperative; a proposal and a hint, never a check (M49.06). */
    public static function years(Business $business, string $kind): ?int
    {
        return $kind === Committee::MANAGING && in_array('M49', $business->enabledModules(), true) && CoopSettings::registered($business) ? (int) config('hisabdali.meetings.committee_years', 3) : null;
    }

    public static function query(Business $business): Builder
    {
        return Committee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** The row under the lock of its business; the caller is in a transaction. */
    public static function fresh(Committee $committee): Committee
    {
        return Committee::query()->withoutGlobalScope('business')->whereKey($committee->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, string|int> $values */
    public static function no(string $reason, array $values = [], string $field = 'committee'): CommunityException
    {
        return new CommunityException($reason, $values, $field, 'committees');
    }

    /** @param array<string, mixed> $changes */
    public static function log(string $what, Committee $row, array $changes = []): void
    {
        Audit::record(CommunityAccess::start(Business::query()->findOrFail($row->business_id)).'.committee.'.$what, $row, summary: __('committees.audit.'.$what, ['name' => $row->name], 'bn'), changes: $changes, business: (string) $row->business_id);
    }

    // ------------------------------------------------------------------ steps

    private static function days(Committee $row, string $field = 'ended_on'): void
    {
        $from = $row->from_on->toDateString();
        $row->until_on !== null && $row->until_on->toDateString() < $from && throw self::no('until_first', ['date' => Display::date($row->from_on)], 'until_on');
        $row->ended_on !== null && $row->ended_on->toDateString() < $from && throw self::no('until_first', ['date' => Display::date($row->from_on)], $field);
    }

    /** One managing committee at a time, today and in the history. */
    private static function fits(Business $business, Committee $row, bool $yes): void
    {
        if ($row->kind !== Committee::MANAGING) {
            return;
        }

        $from = $row->from_on->toDateString();
        $open = self::others($row)->whereNull('ended_on')->lockForUpdate()->first();

        if ($row->isOpen() && $open !== null) {
            $say = ['name' => $open->name, 'date' => Display::date($open->from_on)];
            $from <= $open->from_on->toDateString() && throw self::no('open_first', $say, 'from_on');
            $yes || throw self::no('end_old', $say, 'end_old');
            $open->seats()->where('from_on', '>', $from)->exists() && throw self::no('seat_after', [], 'from_on');
            $open->forceFill(['ended_on' => $from, 'end_words' => null])->save();
            self::log('ended', $open);
        }

        $other = self::others($row)->where(fn (Builder $q) => $q->whereNull('ended_on')->orWhere('ended_on', '>', $from))
            ->when(! $row->isOpen(), fn (Builder $q) => $q->where('from_on', '<', $row->ended_on->toDateString()))->first();
        $other !== null && throw self::no('overlap', ['name' => $other->name, 'from' => Display::date($other->from_on), 'until' => $other->isOpen() ? __('committees.till_now') : Display::date($other->ended_on)], 'from_on');
    }

    /** Another first day: who began with the committee begins with it still. */
    private static function moveSeats(Committee $row, string $was): void
    {
        $from = $row->from_on->toDateString();
        $row->ended_on !== null && $row->seats()->where('from_on', '>', $row->ended_on->toDateString())->exists() && throw self::no('seat_after', [], 'ended_on');

        if ($from !== $was) {
            $row->seats()->where('until_on', '<', $from)->exists() && throw self::no('seat_before', [], 'from_on');
            $row->seats()->reorder()->where(fn (Builder $q) => $q->where('from_on', $was)->orWhere('from_on', '<', $from))->update(['from_on' => $from]);
        }
    }

    /** Other managing committees of the business. */
    private static function others(Committee $row): Builder
    {
        return Committee::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('kind', Committee::MANAGING)->when($row->exists, fn (Builder $q) => $q->whereKeyNot($row->getKey()));
    }

    /** @return array<string, mixed> */
    private static function facts(Committee $row): array
    {
        return ['name' => $row->name, 'kind' => $row->kind, 'from_on' => $row->from_on->toDateString(), 'until_on' => $row->until_on?->toDateString(), 'ended_on' => $row->ended_on?->toDateString(), 'approved_by' => $row->approved_by];
    }

    /** @param \Closure(Committee): void $do */
    private static function under(Committee $committee, \Closure $do): Committee
    {
        return DB::transaction(function () use ($committee, $do) {
            People::lock(Business::query()->findOrFail($committee->business_id));
            $row = self::fresh($committee);
            $do($row);

            return $row;
        });
    }
}
