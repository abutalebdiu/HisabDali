<?php

namespace App\Modules\Committees\Support;

use App\Models\Business;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M48.01 The only writer of who sits in a committee: party, post, place in
 * the list, from, until and why. One person has one open seat in a
 * committee; a second president is a question, not a refusal. A post gives
 * no rights in the software. Added by hand (batch 29).
 */
final class Seats
{
    /**
     * @param  array<string, mixed>  $data  party_id, or name (mobile, same, again) of somebody new, who becomes a member; post, post_words, from_on, sort, two (yes, two of them)
     *
     * @throws CommunityException party, post, seated, two, full, from_first, from_late
     */
    public static function add(Committee $committee, array $data, string $userId): CommitteePerson
    {
        return self::under($committee, function (Committee $row, Business $business) use ($data, $userId) {
            $post = self::post($data);
            $party = blank($data['party_id'] ?? null)
                ? self::somebodyNew($business, $data, $userId)
                : (Str::isUuid($data['party_id']) ? Party::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->where('status', Party::ACTIVE)->whereNotIn('id', CommunityPerson::query()->withoutGlobalScope('business')->where('nameless', true)->select('party_id'))->find($data['party_id']) : null) ?? throw Committees::no('party', [], 'party_id');

            $row->seats()->where('party_id', $party->getKey())->whereNull('until_on')->exists() && throw Committees::no('seated', ['name' => $party->name], 'party_id');
            $row->seats()->count() >= (int) CommunitySettings::get('seats_max') && throw Committees::no('full', ['n' => Display::number(CommunitySettings::get('seats_max'))]);
            self::two($row, $post, null, $data);
            $seat = (new CommitteePerson)->forceFill(['business_id' => $row->business_id, 'committee_id' => $row->getKey(), 'party_id' => $party->getKey(), 'post' => $post, 'sort' => $data['sort'] ?? Posts::place($post), 'from_on' => $data['from_on'] ?? $row->from_on->toDateString()]);
            self::days($row, $seat);
            $seat->save();
            self::log('seat_added', $row, $seat->setRelation('party', $party));

            return $seat;
        });
    }

    /** Written wrongly, or another place in the list. @param array<string, mixed> $data post, post_words, from_on, sort, two @throws CommunityException post, two, from_first, from_late */
    public static function change(CommitteePerson $seat, array $data): CommitteePerson
    {
        return self::under($seat->committee, function (Committee $row) use ($seat, $data) {
            $seat = self::fresh($row, $seat);
            $post = self::post($data);
            $seat->until_on === null && $post !== $seat->post && self::two($row, $post, $seat, $data);
            $seat->forceFill(['sort' => $data['sort'] ?? ($post === $seat->post ? $seat->sort : Posts::place($post)), 'post' => $post, 'from_on' => $data['from_on'] ?? $seat->from_on->toDateString()]);
            self::days($row, $seat);
            $changed = $seat->isDirty(['post', 'from_on']);
            $seat->save();
            $changed && self::log('seat_changed', $row, $seat);

            return $seat;
        });
    }

    /** Left the committee, or this post. @throws CommunityException left, from_first, from_late */
    public static function leave(CommitteePerson $seat, string $day, ?string $reason): CommitteePerson
    {
        return self::under($seat->committee, function (Committee $row) use ($seat, $day, $reason) {
            $seat = self::fresh($row, $seat);
            $seat->until_on === null || throw Committees::no('left', ['name' => $seat->name()]);
            $day < $seat->from_on->toDateString() && throw Committees::no('until_first', ['date' => Display::date($seat->from_on)], 'day');
            $row->ended_on !== null && $day > $row->ended_on->toDateString() && throw Committees::no('from_late', ['date' => Display::date($row->ended_on)], 'day');
            $seat->forceFill(['until_on' => $day, 'left_reason' => $reason])->save();
            self::log('seat_left', $row, $seat);

            return $seat;
        });
    }

    /** Written by mistake: out of the history too. */
    public static function remove(CommitteePerson $seat): void
    {
        self::under($seat->committee, function (Committee $row) use ($seat) {
            $seat = self::fresh($row, $seat);
            self::log('seat_removed', $row, $seat);
            $seat->delete();
        });
    }

    /** People of an old committee as the start of a new one; inside the caller's transaction. @param list<string> $ids seats of the old one */
    public static function copy(Committee $old, Committee $new, array $ids): void
    {
        $there = [];

        foreach (self::now($old)->whereIn('id', $ids) as $seat) {
            if ($seat->party === null || $seat->party->status !== Party::ACTIVE || isset($there[$seat->party_id])) {
                continue;
            }

            $there[$seat->party_id] = true;
            (new CommitteePerson)->forceFill(['business_id' => $new->business_id, 'committee_id' => $new->getKey(), 'party_id' => $seat->party_id, 'post' => $seat->post, 'sort' => $seat->sort, 'from_on' => $new->from_on->toDateString()])->save();
        }
    }

    /** Who sits in it, or sat in it on its last day. @return Collection<int, CommitteePerson> */
    public static function now(Committee $committee): Collection
    {
        return $committee->loadMissing('seats.party')->seats->filter(fn (CommitteePerson $s) => $s->until_on === null)->values();
    }

    /** Who left before the end. @return Collection<int, CommitteePerson> */
    public static function left(Committee $committee): Collection
    {
        return $committee->loadMissing('seats.party')->seats->filter(fn (CommitteePerson $s) => $s->until_on !== null)->sortByDesc('until_on')->values();
    }

    /** Posts of one person, the newest first, with their committees. @return Collection<int, CommitteePerson> */
    public static function of(Party $party): Collection
    {
        return CommitteePerson::query()->withoutGlobalScope('business')->with('committee')->where('business_id', $party->business_id)->where('party_id', $party->getKey())->orderByDesc('from_on')->orderBy('id')->get();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function post(array $data): string
    {
        $post = Posts::keep($data['post'] ?? null, $data['post_words'] ?? null);

        return $post === '' ? throw Committees::no('post', [], 'post') : $post;
    }

    /** Somebody not on any list yet becomes a member. @param array<string, mixed> $data */
    private static function somebodyNew(Business $business, array $data, string $userId): Party
    {
        blank($data['name'] ?? null) && throw Committees::no('party', [], 'party_id');

        try {
            return People::add($business, People::MEMBER, ['name' => $data['name'], 'mobile' => $data['mobile'] ?? null, 'same' => $data['same'] ?? false, 'again' => $data['again'] ?? false], $userId);
        } catch (CommunityException $e) {
            // A member with this very mobile: that is the person.
            $known = $e->reason === 'there.member' && filled($data['mobile'] ?? null) ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->where('mobile', $data['mobile'])->first() : null;

            return $known ?? throw $e;
        }
    }

    /** Two presidents: a question. @param array<string, mixed> $data */
    private static function two(Committee $row, string $post, ?CommitteePerson $but, array $data): void
    {
        if (! Posts::single($post) || ($data['two'] ?? false)) {
            return;
        }

        $other = $row->seats()->with('party')->where('post', $post)->whereNull('until_on')->when($but !== null, fn ($q) => $q->whereKeyNot($but->getKey()))->first();
        $other !== null && throw Committees::no('two', ['name' => $other->name(), 'post' => Posts::label($post)], 'two');
    }

    private static function days(Committee $row, CommitteePerson $seat): void
    {
        $from = $seat->from_on->toDateString();
        $from < $row->from_on->toDateString() && throw Committees::no('from_first', ['date' => Display::date($row->from_on)], 'from_on');
        $last = min(array_filter([$row->ended_on?->toDateString(), $seat->until_on?->toDateString(), '9999-12-31']));
        $from > $last && throw Committees::no('from_late', ['date' => Display::date($seat->until_on ?? $row->ended_on)], 'from_on');
    }

    private static function fresh(Committee $row, CommitteePerson $seat): CommitteePerson
    {
        return $row->seats()->with('party')->whereKey($seat->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function log(string $what, Committee $row, CommitteePerson $seat): void
    {
        Audit::record(CommunityAccess::start(Business::query()->findOrFail($row->business_id)).'.committee.'.$what, $row, summary: __('committees.audit.'.$what, ['name' => $seat->name('bn'), 'post' => $seat->postLabel('bn'), 'committee' => $row->name], 'bn'), business: (string) $row->business_id);
    }

    private static function under(Committee $committee, Closure $do): mixed
    {
        return DB::transaction(function () use ($committee, $do) {
            $business = Business::query()->findOrFail($committee->business_id);
            People::lock($business);

            return $do(Committees::fresh($committee), $business);
        });
    }
}
