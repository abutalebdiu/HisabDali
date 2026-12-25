<?php

namespace App\Modules\Tenants\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.01 The only writer of rent_tenancies: somebody moves in, moves to
 * another unit, leaves. The person is a party of M10 with the role tenant,
 * one for a mobile. Nobody is taken away: a last day ends it and the history
 * stays.
 *
 * It writes nothing into the books: rent, bills and the advance are written
 * by RentMoney\Support\RentEntries (batch 34).
 * The change log holds the unit, never a name, mobile or word. Added by hand
 * (batch 33).
 */
final class Tenancies
{
    /** @return Builder<RentTenancy> */
    public static function query(Business $business): Builder
    {
        return RentTenancy::query()->withoutGlobalScope('business')->where('rent_tenancies.business_id', $business->getKey());
    }

    /** Everybody who rents now, by house and unit. @return Collection<int, RentTenancy> */
    public static function now(Business $business): Collection
    {
        return self::query($business)->now()->with(['party', 'unit.house'])->get()
            ->sort(fn (RentTenancy $a, RentTenancy $b) => strnatcasecmp($a->unit->house->name.' '.$a->unit->number, $b->unit->house->name.' '.$b->unit->number) ?: strcmp((string) $a->party?->name, (string) $b->party?->name))->values();
    }

    /** Who left, the last one first. @return Collection<int, RentTenancy> */
    public static function left(Business $business): Collection
    {
        return self::query($business)->whereNotNull('until_on')->with(['party', 'unit.house'])->orderByDesc('until_on')->orderByDesc('id')->limit(2000)->get();
    }

    /** Every unit of a person, the ones of now first. @return Collection<int, RentTenancy> */
    public static function of(Business $business, string $partyId): Collection
    {
        return self::query($business)->where('party_id', $partyId)->with('unit.house')->orderByRaw('until_on is not null')->orderByDesc('from_on')->orderByDesc('created_at')->get();
    }

    /** Tenants of now and before for a picker: id => name. @return array<string, string> */
    public static function known(Business $business): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)
            ->whereIn('id', self::query($business)->select('party_id'))->orderBy('name')->limit(500)->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    // ------------------------------------------------------------------ writing

    /**
     * Somebody moves into a unit. A form sent twice (form_key) does it once.
     *
     * @param  array<string, mixed>  $data  party_id or name, mobile, same (this mobile is that person), again (another person of that name); from, people, words, form_key
     *
     * @throws RentException away, taken, full, person_there, from_later, from_before, party, name, mobile_other, same_name
     */
    public static function moveIn(RentUnit $unit, array $data, string $userId): RentTenancy
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $business = Business::query()->findOrFail($unit->business_id);
            RentSettings::lock($business);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            $party = self::party($business, $data);
            $row = self::put($business, $unit, $party, (string) ($data['from'] ?? RentSettings::today()), $data, $userId);
            self::log('moved_in', $row);

            return $row;
        });
    }

    /** People, first day and words put right. @param array{from?: ?string, people?: ?int, words?: ?string, name?: ?string, mobile?: ?string} $data @throws RentException from_later, from_before, until_first, mobile_used, name */
    public static function change(RentTenancy $tenancy, array $data): RentTenancy
    {
        return DB::transaction(function () use ($tenancy, $data) {
            [$business, $row] = self::fresh($tenancy);
            $fields = [];

            if (filled($data['from'] ?? null) && $data['from'] !== $row->from_on->toDateString()) {
                $row->until_on !== null && $data['from'] > $row->until_on->toDateString() && throw self::no('until_first', ['date' => Display::date($row->until_on)], 'from');
                self::dayFits($row->unit, (string) $data['from'], $row, $row->until_on?->toDateString());
                $row->from_on = $data['from'];
            }

            array_key_exists('people', $data) && $row->people = $data['people'];
            self::words($row, array_intersect_key($data, ['words' => 1]));
            $fields = array_values(array_diff(array_keys($row->getDirty()), ['data_enc']));
            $touched = $row->isDirty();
            $row->save();

            if (array_key_exists('name', $data) || array_key_exists('mobile', $data)) {
                $touched = self::person($business, $row->party, $data) || $touched;
            }

            $touched && self::log('changed', $row, ['fields' => $fields]);

            return $row->refresh();
        });
    }

    /** The last day; the unit is empty from the next day on. @throws RentException not_now, day_later, before_from */
    public static function leave(RentTenancy $tenancy, string $day, ?string $words): RentTenancy
    {
        return DB::transaction(function () use ($tenancy, $day, $words) {
            [, $row] = self::fresh($tenancy);
            $day > RentSettings::today() && throw self::no('day_later', [], 'day');
            self::end($row, $day, $words);
            self::log('left', $row);

            return $row;
        });
    }

    /** To another unit from a day: the old one ends the day before. @throws RentException as moveIn(), same_unit */
    public static function move(RentTenancy $tenancy, RentUnit $to, string $from, string $userId): RentTenancy
    {
        return DB::transaction(function () use ($tenancy, $to, $from, $userId) {
            [$business, $row] = self::fresh($tenancy);
            (string) $to->business_id === (string) $row->business_id || throw self::no('unit', [], 'unit_id');
            (string) $to->getKey() === (string) $row->unit_id && throw self::no('same_unit', [], 'unit_id');
            $from > RentSettings::today() && throw self::no('day_later', [], 'from');
            self::end($row, CarbonImmutable::parse($from)->subDay()->toDateString(), null, 'from');
            $new = self::put($business, $to, $row->party, $from, ['people' => $row->people, 'words' => $row->content()['words']], $userId);
            self::log('moved', $new);

            return $new;
        });
    }

    /** The last day was written by mistake: still there. @throws RentException taken, full, away */
    public static function reopen(RentTenancy $tenancy): RentTenancy
    {
        return DB::transaction(function () use ($tenancy) {
            [$business, $row] = self::fresh($tenancy);

            if ($row->isNow()) {
                return $row;
            }

            $unit = self::unit($row->unit);
            self::room($unit, $row->party);
            $later = $unit->tenancies()->whereKeyNot($row->getKey())->where('from_on', '>=', $row->until_on->toDateString())->exists();
            $later && ! $unit->shared && throw self::no('later');
            PartyRoles::open($row->party, 'tenant');
            self::words($row, ['end_words' => null]);
            $row->forceFill(['until_on' => null, 'shared' => $unit->shared])->save();
            $unit->forceFill(['use' => RentUnit::FREE])->save();
            self::log('back', $row);

            return $row;
        });
    }

    /** Written by mistake: gone, with the papers when nothing else of the person stands here. */
    public static function remove(RentTenancy $tenancy): void
    {
        DB::transaction(function () use ($tenancy) {
            [$business, $row] = self::fresh($tenancy);
            // Batch 34: money or bills written for it stay in the books, so the name stays too.
            self::hasAccount($row) && throw self::no('has_account');
            self::log('removed', $row);
            $party = $row->party;
            $row->delete();

            if (self::query($business)->where('party_id', $party->getKey())->doesntExist()) {
                TenantPapers::clear($business, $party, 'mistake');
            }
        });
    }

    /** Do entries of the books that stand belong to this tenancy (batch 34)? */
    public static function hasAccount(RentTenancy $tenancy): bool
    {
        $entries = Voucher::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->whereIn('voucher_type', RentEntries::TYPES)->where('status', Voucher::POSTED);
        // The account belongs to a person in a unit; with another tenancy of both only the entries that name this one count.
        $alone = RentTenancy::query()->withoutGlobalScope('business')->whereKeyNot($tenancy->getKey())->where('unit_id', $tenancy->unit_id)->where('party_id', $tenancy->party_id)->doesntExist();

        return (clone $entries)->where('meta->tenancy_id', (string) $tenancy->getKey())->exists() || ($alone && $entries->where('party_id', $tenancy->party_id)->where('asset_id', $tenancy->unit_id)->exists());
    }

    /** M01.05: the owner's account is deleted and the business closed with it: who lived where goes, with papers and pictures. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->pluck('id')->all();
        TenantPapers::forget($closed);
        DB::table('rent_tenancies')->whereIn('business_id', $closed)->delete();
        Houses::forget($userId);
    }

    /** For PartyRoles::openUses(): where somebody lives now. @return list<string> */
    public static function holding(string $businessId, string $partyId): array
    {
        return RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->now()->with('unit.house')->limit(5)->get()
            ->map(fn (RentTenancy $t) => (string) $t->unit?->fullLabel())->values()->all();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function put(Business $business, RentUnit $unit, Party $party, string $from, array $data, string $userId): RentTenancy
    {
        $unit = self::unit($unit);
        self::room($unit, $party);
        self::dayFits($unit, $from);
        PartyRoles::open($party, 'tenant');
        $row = new RentTenancy;
        $row->forceFill(['business_id' => $business->getKey(), 'unit_id' => $unit->getKey(), 'party_id' => $party->getKey(), 'from_on' => $from, 'people' => $data['people'] ?? null, 'shared' => $unit->shared, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
        self::words($row, ['words' => $data['words'] ?? null]);
        $row->save();
        // "The owner uses it" and "under repair" end when somebody rents it.
        $unit->use === RentUnit::FREE || $unit->forceFill(['use' => RentUnit::FREE])->save();

        return $row->setRelation('unit', $unit)->setRelation('party', $party);
    }

    private static function unit(RentUnit $unit): RentUnit
    {
        $row = RentUnit::query()->withoutGlobalScope('business')->with('house')->whereKey($unit->getKey())->lockForUpdate()->firstOrFail();
        $row->isActive() || throw self::no('away', ['unit' => $row->fullLabel()], 'unit_id');

        return $row;
    }

    /** Is there room for this person? @throws RentException */
    private static function room(RentUnit $unit, Party $party): void
    {
        $now = $unit->tenanciesNow()->get();
        $now->contains(fn (RentTenancy $t) => (string) $t->party_id === (string) $party->getKey()) && throw self::no('person_there', ['name' => (string) $party->name]);
        $now->isNotEmpty() && ! $unit->shared && throw self::no('taken', ['unit' => $unit->fullLabel()], 'unit_id');
        $now->count() >= ($most = (int) RentSettings::get('shared_max')) && throw self::no('full', ['n' => Display::number($most)], 'unit_id');
    }

    /** The first day: not too far ahead, and not while somebody else had it. @throws RentException */
    private static function dayFits(RentUnit $unit, string $from, ?RentTenancy $own = null, ?string $until = null): void
    {
        $last = CarbonImmutable::parse(RentSettings::today())->addDays((int) RentSettings::get('ahead_days'))->toDateString();
        $from > $last && throw self::no('from_later', ['date' => Display::date(CarbonImmutable::parse($last))], 'from');

        if ($unit->shared) {
            return;
        }

        // Somebody who leaves in the morning makes room for the next one on the same day.
        $other = $unit->tenancies()->when($own !== null, fn ($q) => $q->whereKeyNot($own->getKey()))->whereNotNull('until_on')->where('until_on', '>', $from)->when($until !== null, fn ($q) => $q->where('from_on', '<', $until))->first();
        $other === null || throw self::no('from_before', ['date' => Display::date($other->until_on)], 'from');
    }

    private static function end(RentTenancy $row, string $day, ?string $words, string $field = 'day'): void
    {
        $row->isNow() || throw self::no('not_now', ['date' => Display::date($row->until_on)], $field);
        $day < $row->from_on->toDateString() && throw self::no($field === 'from' ? 'move_before' : 'before_from', ['date' => Display::date($row->from_on)], $field);
        $row->until_on = $day;
        self::words($row, ['end_words' => $words]);
        $row->save();
    }

    /** @param array<string, ?string> $words */
    private static function words(RentTenancy $row, array $words): void
    {
        $packed = Houses::pack(array_replace($row->content(), Houses::clean($words)));
        $packed === $row->data || $row->data = $packed;
    }

    /** The person of the form: one party for a mobile. @param array<string, mixed> $data @throws RentException party, name, mobile_other, same_name */
    private static function party(Business $business, array $data): Party
    {
        $all = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            // Only somebody who has rented here is offered by name; everybody else is found by the mobile.
            $party = Str::isUuid($data['party_id']) ? $all()->find($data['party_id']) : null;

            return $party !== null && isset(self::known($business)[(string) $party->getKey()]) ? $party : throw self::no('party', [], 'party_id');
        }

        $name = trim((string) ($data['name'] ?? ''));
        $mobile = blank($data['mobile'] ?? null) ? null : (string) BanglaInput::mobile($data['mobile']);
        $name === '' && throw self::no('name', [], 'name');

        if ($mobile !== null && ($known = $all()->where('mobile', $mobile)->first()) !== null) {
            if (People::flat($name) !== People::flat((string) $known->name) && ! ($data['same'] ?? false)) {
                throw self::no('mobile_other', ['name' => (string) $known->name], 'mobile');
            }

            return $known;
        }

        if (! ($data['again'] ?? false)) {
            // Without a mobile on one side only the person who writes can tell two people of one name apart.
            $twin = $all()->whereIn('id', self::query($business)->select('party_id'))->when($mobile !== null, fn ($q) => $q->whereNull('mobile'))->pluck('name')->first(fn ($n) => People::flat((string) $n) === People::flat($name));
            $twin === null || throw self::no('same_name', ['name' => (string) $twin], 'name');
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $business->getKey()])->save();

        return $party;
    }

    /** Name and mobile put right. @param array<string, mixed> $data */
    private static function person(Business $business, Party $party, array $data): bool
    {
        $row = Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
        $given = [];

        if (array_key_exists('name', $data)) {
            trim((string) $data['name']) === '' && throw self::no('name', [], 'name');
            $given['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('mobile', $data)) {
            $given['mobile'] = blank($data['mobile']) ? null : (string) BanglaInput::mobile($data['mobile']);
            $given['mobile'] !== null && $given['mobile'] !== $row->mobile && Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->where('mobile', $given['mobile'])->whereKeyNot($row->getKey())->exists()
                && throw self::no('mobile_used', [], 'mobile');
        }

        $row->fill($given);
        $dirty = $row->isDirty();
        $dirty && $row->save();

        return $dirty;
    }

    /** @return array{0: Business, 1: RentTenancy} */
    private static function fresh(RentTenancy $tenancy): array
    {
        $business = Business::query()->findOrFail($tenancy->business_id);
        RentSettings::lock($business);

        return [$business, RentTenancy::query()->withoutGlobalScope('business')->with(['unit.house', 'party'])->whereKey($tenancy->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_tenants');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, RentTenancy $row, array $meta = []): void
    {
        Audit::record('home.rent.tenant.'.$what, $row, summary: __('rent_tenants.audit.'.$what, ['unit' => $row->unit->fullLabel()], 'bn'), meta: $meta, business: (string) $row->business_id);
    }
}
