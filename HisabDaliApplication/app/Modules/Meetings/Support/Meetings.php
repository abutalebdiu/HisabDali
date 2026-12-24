<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\Committees\Support\Committees;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Meetings\Models\MeetingPerson;
use App\Modules\Meetings\Models\MeetingPoint;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M49.06 The only writer of meetings: planned, held (who came, chair, words
 * on each point), approved, and from there back only with a reason that
 * stands in the change log. A planned one can be cancelled with a reason and
 * called again. Used by an association, a mosque, a building and a club. The
 * change log never holds the name of who came. Added by hand (batch 31).
 */
final class Meetings
{
    // ------------------------------------------------------------ for others

    /** The number the next meeting of a kind gets. */
    public static function nextNumber(Business $business, string $kind): int
    {
        return (int) self::query($business)->where('kind', $kind)->max('number') + 1;
    }

    /** Meetings that took place, the newest first: id => "বার্ষিক সাধারণ সভা নং ৩, ২৩-১২-২০২৬"; $keep stays in it. For a picker (meetings::partials.pick). @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $rows = self::query($business)->whereIn('state', [Meeting::HELD, Meeting::APPROVED])->orderByDesc('day')->orderByDesc('number')->orderBy('id')->limit(100)->get();

        if ($keep !== null && Str::isUuid($keep) && ! $rows->contains(fn (Meeting $m) => (string) $m->getKey() === $keep) && ($old = self::query($business)->find($keep)) !== null) {
            $rows->push($old);
        }

        return $rows->mapWithKeys(fn (Meeting $m) => [(string) $m->getKey() => $m->label().', '.Display::date($m->day)])->all();
    }

    /** One that took place in this business, or null; for a form that names it. */
    public static function held(Business $business, ?string $id): ?Meeting
    {
        return $id === null || ! Str::isUuid($id) ? null : self::query($business)->whereIn('state', [Meeting::HELD, Meeting::APPROVED])->find($id);
    }

    public static function query(Business $business): Builder
    {
        return Meeting::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    // -------------------------------------------------------------- planning

    /**
     * Call a meeting, or change one that did not take place yet.
     *
     * @param  array<string, mixed>  $data  kind, kind_words, number (null = the next one), who (members, nobody, id of a committee, null = by the kind), day, hour, place, notes, agenda (list of titles); new ones also form_key
     *
     * @throws MeetingException state, committee, number, points
     */
    public static function save(Business $business, ?Meeting $meeting, array $data, string $userId): Meeting
    {
        return DB::transaction(function () use ($business, $meeting, $data, $userId) {
            People::lock($business);
            $new = $meeting === null;

            if ($new && filled($data['form_key'] ?? null) && ($done = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $done;
            }

            $row = $new ? (new Meeting)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'form_key' => $data['form_key'] ?? null]) : self::fresh($meeting);
            $row->state === Meeting::PLANNED || throw new MeetingException('state', ['name' => $row->label()]);
            $before = $new ? [] : self::facts($row);
            $was = $row->kind;
            $row->fill(array_intersect_key($data, array_flip($row->getFillable())));
            $row->kind === 'other' || $row->kind_words = null;
            // Another kind: the number that still stood in the form was one of the old kind.
            $moved = ! $new && $was !== $row->kind;
            $given = $moved && (int) ($data['number'] ?? 0) === $row->number ? null : ($data['number'] ?? null);
            $row->number = $given ?? ($new || $moved ? self::nextNumber($business, $row->kind) : $row->number);
            self::query($business)->where('kind', $row->kind)->where('number', $row->number)->when($row->exists, fn (Builder $q) => $q->whereKeyNot($row->getKey()))->exists()
                && throw new MeetingException('number', ['n' => Display::number($row->number), 'next' => Display::number(self::nextNumber($business, $row->kind))], 'number');
            self::whom($business, $row, $data['who'] ?? null);
            $row->save();
            array_key_exists('agenda', $data) && self::agenda($row, (array) $data['agenda']);
            $changes = $new ? [] : Audit::compare($before, self::facts($row));
            ($new || $changes !== []) && self::log($new ? 'called' : 'updated', $row, $changes);

            return $row;
        });
    }

    /** It will not take place. @throws MeetingException state */
    public static function cancel(Meeting $meeting, string $words): Meeting
    {
        return self::under($meeting, function (Meeting $row) use ($words) {
            $row->state === Meeting::PLANNED || throw new MeetingException('state', ['name' => $row->label()]);
            $row->forceFill(['state' => Meeting::CANCELLED, 'cancel_words' => $words])->save();
            self::log('cancelled', $row);
        });
    }

    /** Written by mistake: only one that did not take place. @throws MeetingException state */
    public static function delete(Meeting $meeting): void
    {
        self::under($meeting, function (Meeting $row) {
            $row->wasHeld() && throw new MeetingException('state', ['name' => $row->label()]);
            self::log('deleted', $row);
            $row->delete();
        });
    }

    // ------------------------------------------------------------- took place

    /**
     * It took place: who came, guests, chair and writer. Can be written again until the minutes are approved.
     *
     * @param  array<string, mixed>  $data  day, hour, place; came (list of party ids), all (everybody came); called_count, came_count when there is no list; guests, guests_words; chair_id, chair_words, writer_id, writer_words
     *
     * @throws MeetingException frozen, cancelled, came_more, year
     */
    public static function hold(Meeting $meeting, array $data): Meeting
    {
        return self::under($meeting, function (Meeting $row, Business $business) use ($data) {
            self::open($row);
            $first = $row->state === Meeting::PLANNED;
            $year = $row->day->year;
            $row->fill(array_intersect_key($data, array_flip(['day', 'hour', 'place'])));
            $year !== $row->day->year && $row->decisions()->exists() && throw new MeetingException('year', [], 'day');

            if (($listed = self::attendance($row, $data, $first)) !== null) {
                [$called, $came] = $listed;
            } else {
                [$called, $came] = [$data['called_count'] ?? null, $data['came_count'] ?? null];
                $called !== null && $came !== null && $came > $called && throw new MeetingException('came_more', [], 'came_count');
            }

            $row->forceFill(['state' => Meeting::HELD, 'called_count' => $called, 'came_count' => $came, 'quorum_least' => Quorum::least($business, $row, $called), 'guests' => $data['guests'] ?? null, 'guests_words' => $data['guests_words'] ?? null]);

            foreach (['chair', 'writer'] as $post) {
                $known = filled($data[$post.'_id'] ?? null) && self::ofBusiness($row, $data[$post.'_id']);
                $row->forceFill([$post.'_id' => $known ? $data[$post.'_id'] : null, $post.'_words' => $known ? null : ($data[$post.'_words'] ?? null)]);
            }

            $row->save();
            self::log($first ? 'held' : 'attendance', $row);
        });
    }

    /** Marked as held by mistake: planned again, the list of who came goes. @throws MeetingException frozen, has_decisions */
    public static function notYet(Meeting $meeting): Meeting
    {
        return self::under($meeting, function (Meeting $row) {
            $row->state === Meeting::HELD || throw new MeetingException($row->state === Meeting::APPROVED ? 'frozen' : 'state', ['name' => $row->label()]);
            $row->decisions()->exists() && throw new MeetingException('has_decisions');
            $row->people()->delete();
            $row->forceFill(['state' => Meeting::PLANNED, 'called_count' => null, 'came_count' => null, 'guests' => null, 'guests_words' => null, 'quorum_least' => null, 'chair_id' => null, 'chair_words' => null, 'writer_id' => null, 'writer_words' => null])->save();
            self::log('not_yet', $row);
        });
    }

    /**
     * What was said on each point; points that came up in the meeting are added at the end.
     *
     * @param  array<string, ?string>  $words  id of a point => words
     * @param  list<array{title: string, words: ?string}>  $more
     *
     * @throws MeetingException frozen, not_held, points
     */
    public static function minutes(Meeting $meeting, array $words, array $more): Meeting
    {
        return self::under($meeting, function (Meeting $row) use ($words, $more) {
            self::isHeld($row);
            $points = $row->points()->get();

            foreach ($points as $point) {
                $key = (string) $point->getKey();
                array_key_exists($key, $words) && $point->forceFill(['words' => $words[$key]])->save();
            }

            self::add($row, $more, (int) $points->max('sort'));
            self::log('minutes', $row);
        });
    }

    /** The minutes are agreed to: from now on nothing in them changes. @throws MeetingException frozen, not_held, day */
    public static function approve(Meeting $meeting, string $day, ?string $words): Meeting
    {
        return self::under($meeting, function (Meeting $row) use ($day, $words) {
            self::isHeld($row);
            $day < $row->day->toDateString() && throw new MeetingException('day', ['date' => Display::date($row->day)], 'approved_on');
            $row->forceFill(['state' => Meeting::APPROVED, 'approved_on' => $day, 'approved_words' => $words])->save();
            self::log('approved', $row);
        });
    }

    /** Approved minutes are opened again, with a reason; a cancelled meeting is planned again. @throws MeetingException state, reason */
    public static function reopen(Meeting $meeting, ?string $words): Meeting
    {
        return self::under($meeting, function (Meeting $row) use ($words) {
            if ($row->state === Meeting::CANCELLED) {
                $row->forceFill(['state' => Meeting::PLANNED, 'cancel_words' => null])->save();
                self::log('again', $row);

                return;
            }

            $row->state === Meeting::APPROVED || throw new MeetingException('state', ['name' => $row->label()]);
            blank($words) && throw new MeetingException('reason', [], 'reopen_words');
            $row->forceFill(['state' => Meeting::HELD, 'approved_on' => null, 'approved_words' => null, 'reopen_words' => $words])->save();
            self::log('reopened', $row, meta: ['reason' => $words]);
        });
    }

    // --------------------------------------------------------------- shared

    /** The row under the lock of its business, in a transaction. @param Closure(Meeting, Business): void $do */
    public static function under(Meeting $meeting, Closure $do): Meeting
    {
        return DB::transaction(function () use ($meeting, $do) {
            $business = Business::query()->findOrFail($meeting->business_id);
            People::lock($business);
            $row = self::fresh($meeting);
            $do($row, $business);

            return $row;
        });
    }

    /** Only while it was held and the minutes are not approved. @throws MeetingException frozen, not_held */
    public static function isHeld(Meeting $row): void
    {
        self::open($row);
        $row->state === Meeting::HELD || throw new MeetingException('not_held');
    }

    /** @param array<string, mixed> $changes @param array<string, mixed> $meta */
    public static function log(string $what, Meeting $row, array $changes = [], array $meta = [], ?string $number = null): void
    {
        $business = Business::query()->findOrFail($row->business_id);
        Audit::record(CommunityAccess::start($business).'.meeting.'.$what, $row, summary: __('meetings.audit.'.$what, ['name' => $row->label('bn'), 'number' => (string) $number], 'bn'), changes: $changes, meta: $meta, business: $business);
    }

    /** The owner's account is deleted and the business closed with it: who was called, who came, who led and every free word go; days and numbers stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('meeting_messages')->whereIn('business_id', clone $closed)->delete();
        DB::table('meeting_people')->whereIn('business_id', clone $closed)->delete();
        DB::table('meeting_points')->whereIn('business_id', clone $closed)->update(['words' => null]);
        DB::table('meeting_decisions')->whereIn('business_id', clone $closed)->update(['words' => '-', 'party_id' => null, 'who_words' => null, 'state_words' => null]);
        DB::table('meetings')->whereIn('business_id', clone $closed)->update(['chair_id' => null, 'chair_words' => null, 'writer_id' => null, 'writer_words' => null, 'guests_words' => null, 'cancel_words' => null, 'approved_words' => null, 'reopen_words' => null, 'notes' => null, 'place' => null]);
    }

    // ---------------------------------------------------------------- steps

    private static function fresh(Meeting $meeting): Meeting
    {
        return Meeting::query()->withoutGlobalScope('business')->whereKey($meeting->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function open(Meeting $row): void
    {
        $row->state === Meeting::APPROVED && throw new MeetingException('frozen');
        $row->state === Meeting::CANCELLED && throw new MeetingException('cancelled');
    }

    /** Nothing chosen: the managing committee for a meeting of the committee, everybody for the others. */
    private static function whom(Business $business, Meeting $row, ?string $who): void
    {
        if ($who === Meeting::MEMBERS || $who === Meeting::NOBODY || ($who === null && $row->kind !== 'committee')) {
            $row->forceFill(['invites' => $who ?? Meeting::MEMBERS, 'committee_id' => null]);

            return;
        }

        $committee = $who === null ? Committees::managing($business) : (Str::isUuid($who) ? Committees::query($business)->find($who) : null);
        $committee === null && throw new MeetingException('committee', [], 'who');
        $row->forceFill(['invites' => Meeting::COMMITTEE, 'committee_id' => $committee->getKey()]);
    }

    /** @param list<string> $titles */
    private static function agenda(Meeting $row, array $titles): void
    {
        $row->points()->delete();
        self::add($row, array_map(fn (string $t) => ['title' => $t, 'words' => null], $titles), 0);
    }

    /** @param list<array{title: string, words: ?string}> $rows */
    private static function add(Meeting $row, array $rows, int $after): void
    {
        $most = (int) MeetingSettings::get('points_max');
        $after + count($rows) > $most && throw new MeetingException('points', ['n' => Display::number($most)], 'agenda');

        foreach ($rows as $one) {
            (new MeetingPoint)->forceFill(['business_id' => $row->business_id, 'meeting_id' => $row->getKey(), 'sort' => ++$after, 'title' => $one['title'], 'words' => $one['words']])->save();
        }
    }

    /** Writes who came of the list; null when there is none (nobody is called by name, or too many). @param array<string, mixed> $data @return array{0: int, 1: int}|null */
    private static function attendance(Meeting $row, array $data, bool $first): ?array
    {
        if ($first) {
            $row->people()->delete();
            $called = Invited::rows($row);

            if ($called->isEmpty() || $called->count() > (int) MeetingSettings::get('list_max')) {
                return null;
            }

            $now = now();
            MeetingPerson::query()->withoutGlobalScope('business')->toBase()->insert($called->map(fn (object $p, int $i) => ['id' => (string) Str::uuid7(), 'business_id' => $row->business_id, 'meeting_id' => $row->getKey(), 'party_id' => (string) $p->party->getKey(), 'post' => $p->post, 'sort' => $i, 'came' => false, 'created_at' => $now, 'updated_at' => $now])->values()->all());
        } elseif (! $row->people()->exists()) {
            return null;
        }

        $all = (bool) ($data['all'] ?? false);
        $ids = array_values(array_filter(array_map(strval(...), (array) ($data['came'] ?? [])), Str::isUuid(...)));
        $row->people()->reorder()->update(['came' => $all]);
        $all || $row->people()->reorder()->whereIn('party_id', $ids)->update(['came' => true]);

        return [$row->people()->count(), $row->people()->where('came', true)->count()];
    }

    private static function ofBusiness(Meeting $row, mixed $id): bool
    {
        return is_string($id) && Str::isUuid($id) && DB::table('parties')->where('business_id', $row->business_id)->where('id', $id)->exists();
    }

    /** @return array<string, mixed> */
    private static function facts(Meeting $row): array
    {
        return ['kind' => $row->kind, 'number' => $row->number, 'day' => $row->day->toDateString(), 'hour' => $row->hour, 'place' => $row->place];
    }
}
