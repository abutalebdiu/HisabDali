<?php

namespace App\Modules\Flats\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.01 Who owns or rents a flat; the only writer of flat_people. The
 * person is a party of M10 with the role member (CommunityPeople\Support\
 * People) and may have many flats. Nobody is taken away: a last day ends it
 * and the history stays. What a flat owes stays with the flat.
 *
 * Who lives where is private: the change log holds the flat and the name,
 * never a mobile. Added by hand (batch 31).
 */
final class FlatPeople
{
    /**
     * Somebody becomes owner or tenant of a flat. A form sent twice (form_key)
     * does it once.
     *
     * @param  array<string, mixed>  $data  party_id or name, mobile, same, again (as People::add); from, sms_ok, replace (who was there leaves the day before), payer (tenant pays the charge from now on), form_key
     *
     * @throws FlatException|CommunityException away, day_later, there, full, from_first
     */
    public static function moveIn(Flat $flat, string $kind, array $data, string $userId): FlatPerson
    {
        return DB::transaction(function () use ($flat, $kind, $data, $userId) {
            $business = Business::query()->findOrFail($flat->business_id);
            Flats::lock($business);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            $flat = Flat::query()->withoutGlobalScope('business')->whereKey($flat->getKey())->lockForUpdate()->firstOrFail();
            $flat->isActive() || throw new FlatException('away', ['flat' => $flat->label()], 'name');
            in_array($kind, FlatPerson::KINDS, true) || throw new FlatException('kind', [], 'kind');
            $from = $data['from'] ?? null;
            $from !== null && $from > FlatSettings::today() && throw new FlatException('day_later', [], 'from');
            $party = self::party($business, $data, $userId);
            $now = $flat->peopleNow()->where('kind', $kind)->get();
            $now->contains(fn (FlatPerson $p) => (string) $p->party_id === (string) $party->getKey()) && throw new FlatException('person_there', ['name' => (string) $party->name], filled($data['party_id'] ?? null) ? 'party_id' : 'name');

            if ($data['replace'] ?? false) {
                $last = CarbonImmutable::parse($from ?? FlatSettings::today())->subDay()->toDateString();

                foreach ($now as $old) {
                    $old->from_on !== null && $old->from_on->toDateString() > $last && throw new FlatException('from_first', ['name' => (string) $old->party->name, 'date' => Display::date($old->from_on)], 'from');
                    self::out($old, $last, null, $userId, (string) $party->getKey());
                }
            } elseif ($now->count() >= ($most = (int) FlatSettings::get('people_max'))) {
                throw new FlatException('full', ['n' => Display::number($most)], 'replace');
            }

            $before = self::query($business)->where('party_id', $party->getKey())->latest('created_at')->first();
            $row = new FlatPerson;
            $row->forceFill(['business_id' => $business->getKey(), 'asset_id' => $flat->getKey(), 'party_id' => $party->getKey(), 'kind' => $kind, 'from_on' => $from, 'form_key' => $key, 'created_by' => $userId,
                'sms_ok' => (bool) $before?->sms_ok, 'sms_ok_on' => $before?->sms_ok_on, 'sms_ok_by' => $before?->sms_ok_by])->save();
            array_key_exists('sms_ok', $data) && ($before === null || $data['sms_ok']) && self::agree($business, $party, (bool) $data['sms_ok'], $userId);

            $kind === FlatPerson::TENANT && $flat->forceFill(['state' => Flat::LET, 'payer' => ($data['payer'] ?? null) === FlatPerson::TENANT ? FlatPerson::TENANT : ($data['payer'] ?? $flat->payer)])->save();
            self::log('moved_in', $flat, $party, $kind);

            return $row->refresh();
        });
    }

    /**
     * Not the owner or tenant any more, from the end of a day on.
     *
     * @throws FlatException not_now, day_later, until_first
     */
    public static function moveOut(FlatPerson $person, string $day, ?string $words, string $userId, ?string $state = null): FlatPerson
    {
        return DB::transaction(function () use ($person, $day, $words, $userId, $state) {
            Flats::lock(Business::query()->findOrFail($person->business_id));
            $row = FlatPerson::query()->withoutGlobalScope('business')->whereKey($person->getKey())->lockForUpdate()->firstOrFail();
            self::out($row, $day, $words, $userId);

            if ($row->kind === FlatPerson::TENANT && $row->flat->peopleNow()->where('kind', FlatPerson::TENANT)->doesntExist()) {
                $row->flat->forceFill(['state' => in_array($state, [Flat::OWNER_LIVES, Flat::EMPTY], true) ? $state : Flat::EMPTY, 'payer' => FlatPerson::OWNER])->save();
            }

            return $row;
        });
    }

    /** The first day was written wrong, or the word about SMS. @param array{from?: ?string, sms_ok?: bool} $data @throws FlatException day_later, until_first */
    public static function change(FlatPerson $person, array $data, string $userId): FlatPerson
    {
        return DB::transaction(function () use ($person, $data, $userId) {
            $business = Business::query()->findOrFail($person->business_id);
            Flats::lock($business);
            $row = FlatPerson::query()->withoutGlobalScope('business')->whereKey($person->getKey())->lockForUpdate()->firstOrFail();

            if (array_key_exists('from', $data)) {
                $data['from'] !== null && $data['from'] > ($row->until_on?->toDateString() ?? FlatSettings::today()) && throw new FlatException($row->until_on === null ? 'day_later' : 'until_first', ['date' => Display::date($row->until_on)], 'from');
                $row->forceFill(['from_on' => $data['from']]);

                if ($row->isDirty()) {
                    $row->save();
                    self::log('changed', $row->flat, $row->party, $row->kind);
                }
            }

            array_key_exists('sms_ok', $data) && self::agree($business, $row->party, (bool) $data['sms_ok'], $userId);

            return $row->refresh();
        });
    }

    /** Written on the wrong flat or for the wrong person: as if it never was. */
    public static function remove(FlatPerson $person): void
    {
        DB::transaction(function () use ($person) {
            $business = Business::query()->findOrFail($person->business_id);
            Flats::lock($business);
            $row = FlatPerson::query()->withoutGlobalScope('business')->whereKey($person->getKey())->lockForUpdate()->firstOrFail();
            [$flat, $party, $kind] = [$row->flat, $row->party, (string) $row->kind];
            $row->delete();

            if ($kind === FlatPerson::TENANT && $flat->peopleNow()->where('kind', FlatPerson::TENANT)->doesntExist()) {
                $flat->forceFill(['payer' => FlatPerson::OWNER, 'state' => $flat->state === Flat::LET ? Flat::EMPTY : $flat->state])->save();
            }

            self::memberEnds($business, $party, FlatSettings::today());
            self::log('removed', $flat, $party, $kind);
        });
    }

    /**
     * The one step that ends a row; inside the caller's transaction and lock.
     * Who has no flat any more is no member of the association any more.
     *
     * @throws FlatException not_now, day_later, until_first
     */
    public static function out(FlatPerson $row, string $day, ?string $words, string $userId, ?string $keepPartyId = null): void
    {
        $row->until_on === null || throw new FlatException('not_now', ['name' => (string) $row->party->name], 'day');
        $day <= FlatSettings::today() || throw new FlatException('day_later', [], 'day');
        $row->from_on !== null && $day < $row->from_on->toDateString() && throw new FlatException('until_first', ['date' => Display::date($row->from_on)], 'day');
        $row->forceFill(['until_on' => $day, 'end_words' => blank($words) ? null : mb_substr(trim((string) $words), 0, 200)])->save();
        (string) $row->party_id === $keepPartyId || self::memberEnds(Business::query()->findOrFail($row->business_id), $row->party, $day);
        self::log('moved_out', $row->flat, $row->party, (string) $row->kind);
    }

    /** The word of a person about SMS is one, however many flats there are. */
    public static function agree(Business $business, Party $party, bool $yes, string $userId): void
    {
        self::query($business)->where('party_id', $party->getKey())->where('sms_ok', '!=', $yes)
            ->update(['sms_ok' => $yes, 'sms_ok_on' => FlatSettings::today(), 'sms_ok_by' => $userId, 'updated_at' => now()]);
    }

    /** Flats of a person now and before, the ones of now first. @return Collection<int, FlatPerson> */
    public static function of(Business $business, Party $party): Collection
    {
        return self::query($business)->where('party_id', $party->getKey())->with('flat')->orderByRaw('until_on is not null')->orderByDesc('until_on')->orderBy('created_at')->get();
    }

    /** The owner's account is deleted and the building closed with it: who lived where goes, with every note. Before People::forget(). */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('flat_people')->whereIn('business_id', clone $closed)->delete();
        DB::table('flats')->whereIn('business_id', clone $closed)->update(['note' => null, 'parking' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** The person of the form, a member of the association from now on. @param array<string, mixed> $data */
    private static function party(Business $business, array $data, string $userId): Party
    {
        $data = array_intersect_key($data, array_flip(['party_id', 'name', 'mobile', 'same', 'again', 'from']));
        $mobile = blank($data['mobile'] ?? null) ? null : (string) BanglaInput::mobile($data['mobile']);

        // Somebody with another flat here is a member already: the same person, not a second one.
        if (blank($data['party_id'] ?? null) && $mobile !== null) {
            $known = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->where('mobile', $mobile)->first();
            $known !== null && (People::flat((string) $known->name) === People::flat((string) ($data['name'] ?? '')) || ($data['same'] ?? false)) && $data['party_id'] = (string) $known->getKey();
        }

        if (filled($data['party_id'] ?? null) && ($party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['party_id'])) !== null && People::isNow($party, People::row($party), People::MEMBER)) {
            return $party;
        }

        return People::add($business, People::MEMBER, ['since' => $data['from'] ?? null, 'mobile' => $mobile] + $data, $userId);
    }

    private static function memberEnds(Business $business, Party $party, string $day): void
    {
        if (self::query($business)->where('party_id', $party->getKey())->whereNull('until_on')->exists() || ! People::isNow($party, People::row($party), People::MEMBER)) {
            return;
        }

        $since = People::row($party)->member_since?->toDateString();
        People::end($business, People::MEMBER, $party, $since !== null && $day < $since ? $since : $day, null);
    }

    private static function query(Business $business): Builder
    {
        return FlatPerson::query()->withoutGlobalScope('business')->where('flat_people.business_id', $business->getKey());
    }

    private static function log(string $what, Flat $flat, Party $party, string $kind): void
    {
        Audit::record('community.building.flat.person_'.$what, $flat, summary: __('flats.audit.person_'.$what, ['flat' => $flat->label(), 'name' => $party->name, 'kind' => __('flats.people.kinds.'.$kind, [], 'bn')], 'bn'), meta: ['kind' => $kind], business: (string) $flat->business_id);
    }
}
