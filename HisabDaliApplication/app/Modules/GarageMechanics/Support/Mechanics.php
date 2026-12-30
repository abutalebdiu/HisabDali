<?php

namespace App\Modules\GarageMechanics\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageException;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M84.04 The mechanics of a garage: the only writer of garage_mechanics. One
 * of the staff is a person of HR (only while M79 is on: the role of a worker
 * comes with HR alone), one who takes work by the job is a supplier (2010, no
 * HR needed), and anybody else is only a name: his work and commission are
 * counted, nothing goes into the books.
 *
 *     Mechanics::options($business)        id => name, those who still work here
 *     Mechanics::ofUser($business, $id)    the mechanic behind a login
 *     Mechanics::contractors($business)    party id => name (WorkWages\Support\People asks)
 *
 * Added by hand (batch 47).
 */
final class Mechanics
{
    public static function query(Business|string $business): Builder
    {
        return GarageMechanic::query()->withoutGlobalScope('business')->where('garage_mechanics.business_id', $business instanceof Business ? $business->getKey() : $business);
    }

    /** Who still works here, by name. @return array<string, string> id => name */
    public static function options(Business $business): array
    {
        return self::query($business)->where('is_active', true)->orderByRaw('lower(name)')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    /** The mechanic behind a login, while he works here. */
    public static function ofUser(Business $business, ?string $userId): ?GarageMechanic
    {
        return $userId === null ? null : self::query($business)->where('user_id', $userId)->where('is_active', true)->first();
    }

    /** Suppliers who take work by the job here: WorkWages has them without HR. @return array<string, string> party id => name */
    public static function contractors(Business $business): array
    {
        return self::query($business)->where('is_active', true)->where('kind', GarageMechanic::CONTRACT)->whereNotNull('party_id')->with('party')->get()
            ->sortBy(fn (GarageMechanic $m) => $m->party?->name)->mapWithKeys(fn (GarageMechanic $m) => [(string) $m->party_id => (string) $m->party?->name])->all();
    }

    /** Which of these can have money written in the books today: somebody by contract, or one of the staff while HR is on. @param Collection<int, GarageMechanic> $mechanics @return array<string, true> id => true */
    public static function bookable(Business $business, Collection $mechanics): array
    {
        $staff = $mechanics->contains(fn (GarageMechanic $m) => $m->party_id !== null && ! $m->isContract()) ? People::options($business, Trades::GARAGE) : [];

        return $mechanics->filter(fn (GarageMechanic $m) => $m->party_id !== null && ($m->isContract() || isset($staff[(string) $m->party_id])))->mapWithKeys(fn (GarageMechanic $m) => [(string) $m->getKey() => true])->all();
    }

    /**
     * @param  array{name: string, kind: string, user_id?: ?string, who?: ?string, who_mobile?: ?string, is_active: bool}  $data  who: '' = only a name (staff) or a new supplier with this name (contract), 'new' = a new person of HR, or the id of a party
     *
     * @throws MechanicException login, login_there, hr_off, staff, supplier, is_staff, party_there, linked, mobile_other|WageException
     */
    public static function save(Business $business, ?GarageMechanic $mechanic, array $data, string $userId): GarageMechanic
    {
        return DB::transaction(function () use ($business, $mechanic, $data, $userId) {
            Commission::lock($business);
            $row = $mechanic === null ? new GarageMechanic : self::query($business)->lockForUpdate()->findOrFail($mechanic->getKey());
            $new = ! $row->exists;
            $login = ($data['user_id'] ?? null) ?: null;

            if ($login !== null) {
                isset(self::logins($business, $row)[$login]) || throw new MechanicException(self::query($business)->where('user_id', $login)->exists() ? 'login_there' : 'login', [], 'user_id');
            }

            // Who has money in the books stays the same person in the same way.
            if (! $new && $row->party_id !== null && self::inBooks($row)) {
                ($data['kind'] !== $row->kind || ! in_array((string) ($data['who'] ?? $row->party_id), ['', (string) $row->party_id], true)) && throw new MechanicException('linked', ['name' => $row->name], 'kind');
                $party = (string) $row->party_id;
            } else {
                $party = $data['kind'] === GarageMechanic::CONTRACT ? self::contractor($business, $row, $data) : self::staff($business, $row, $data, $userId);
            }

            $party !== null && self::query($business)->where('party_id', $party)->when(! $new, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw new MechanicException('party_there', [], 'who');
            $new && $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            $row->forceFill(['name' => $data['name'], 'kind' => $data['kind'], 'user_id' => $login, 'party_id' => $party, 'is_active' => $data['is_active']])->save();
            Audit::record('service.garage.mechanic.'.($new ? 'created' : 'updated'), $row, summary: (string) __('garage_mechanics.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), business: $business);

            return $row;
        });
    }

    /** Only one who never did a work here and has no rule of his own; a supplier or a person of HR stays. @throws MechanicException used */
    public static function delete(GarageMechanic $mechanic): void
    {
        DB::transaction(function () use ($mechanic) {
            Commission::lock((string) $mechanic->business_id);
            self::used($mechanic) && throw new MechanicException('used', ['name' => $mechanic->name]);
            Audit::record('service.garage.mechanic.deleted', $mechanic, summary: (string) __('garage_mechanics.audit.deleted', ['name' => $mechanic->name], 'bn'), business: (string) $mechanic->business_id);
            $mechanic->delete();
        });
    }

    public static function used(GarageMechanic $mechanic): bool
    {
        foreach (['garage_line_mechanics', 'garage_job_mechanics', 'garage_commissions', 'garage_commission_rules'] as $table) {
            if (DB::table($table)->where('mechanic_id', $mechanic->getKey())->exists()) {
                return true;
            }
        }

        return $mechanic->party_id !== null && self::inBooks($mechanic);
    }

    /** Has he work, a reckoning or money in the books of the garage? */
    public static function inBooks(GarageMechanic $mechanic): bool
    {
        foreach (['work_entries', 'work_wage_runs', 'work_wage_payments'] as $table) {
            if (DB::table($table)->where('business_id', $mechanic->business_id)->where('trade', Trades::GARAGE)->where('party_id', $mechanic->party_id)->when($table === 'work_entries', fn ($q) => $q->whereNull('dropped_at'))->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Logins of this business nobody here has yet, and his own. @return array<string, string> user id => name */
    public static function logins(Business $business, ?GarageMechanic $mechanic = null): array
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)
            ->whereNotIn('user_id', self::query($business)->whereNotNull('user_id')->when($mechanic?->exists, fn ($q) => $q->whereKeyNot($mechanic->getKey()))->select('user_id'))
            ->orderBy('name')->pluck('name', 'user_id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    /** People of HR nobody here is yet, and his own. Empty while HR is off. @return array<string, string> party id => name */
    public static function staffOptions(Business $business, ?GarageMechanic $mechanic = null): array
    {
        return array_diff_key(People::options($business, Trades::GARAGE), self::taken($business, $mechanic));
    }

    /** Suppliers who are not here yet and not of the staff. @return array<string, string> party id => name */
    public static function supplierOptions(Business $business, ?GarageMechanic $mechanic = null): array
    {
        return array_diff_key(self::parties($business)->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->orderBy('name')->limit(1000)->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all(),
            self::taken($business, $mechanic), People::options($business, Trades::GARAGE));
    }

    /** The owner of the login deletes the account: the garage keeps its list, without the link. In his closed garages names go too; days and sums stay with the books. */
    public static function forget(string $userId): void
    {
        DB::table('garage_mechanics')->where('user_id', $userId)->update(['user_id' => null, 'updated_at' => now()]);
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('garage_mechanics')->whereIn('business_id', clone $closed)->update(['name' => '-', 'user_id' => null, 'updated_at' => now()]);
        DB::table('garage_commissions')->whereIn('business_id', clone $closed)->update(['words' => '-', 'updated_at' => now()]);
    }

    /** Is this supplier somebody who still takes work here? (PartyRoles: his role is not closed then.) */
    public static function holds(string $businessId, string $partyId): bool
    {
        return Schema::hasTable('garage_mechanics') && self::query($businessId)->where('party_id', $partyId)->where('kind', GarageMechanic::CONTRACT)->where('is_active', true)->exists();
    }

    // --------------------------------------------------------------- inside

    /** @return array<string, int> party ids others have */
    private static function taken(Business $business, ?GarageMechanic $mechanic): array
    {
        return array_flip(self::query($business)->whereNotNull('party_id')->when($mechanic?->exists, fn ($q) => $q->whereKeyNot($mechanic->getKey()))->pluck('party_id')->map(fn ($id) => (string) $id)->all());
    }

    /** @param array<string, mixed> $data */
    private static function staff(Business $business, GarageMechanic $row, array $data, string $userId): ?string
    {
        $who = strtolower((string) ($data['who'] ?? ''));

        if ($who === '') {
            return null;
        }

        // What was linked while HR was on stays; nothing new is.
        if ($row->exists && ! $row->isContract() && $who === (string) $row->party_id) {
            return $who;
        }

        People::hrOn($business) || throw new MechanicException('hr_off', [], 'who');

        if ($who === 'new') {
            try {
                return (string) People::add($business, ['name' => $data['name'], 'mobile' => ($data['who_mobile'] ?? null) ?: null], $userId)->getKey();
            } catch (WageException $e) {
                throw new MechanicException($e->reason === 'hr_off' ? 'hr_off' : 'staff_there', [], 'who');
            }
        }

        return isset(People::options($business, Trades::GARAGE)[$who]) ? $who : throw new MechanicException('staff', [], 'who');
    }

    /** @param array<string, mixed> $data */
    private static function contractor(Business $business, GarageMechanic $row, array $data): string
    {
        $who = strtolower((string) ($data['who'] ?? ''));

        if ($row->exists && $row->isContract() && $row->party_id !== null && in_array($who, ['', (string) $row->party_id], true)) {
            return (string) $row->party_id;
        }

        if ($who !== '' && $who !== 'new') {
            $party = (Str::isUuid($who) ? self::parties($business)->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->find($who) : null) ?? throw new MechanicException('supplier', [], 'who');
            isset(People::options($business, Trades::GARAGE)[$who]) && throw new MechanicException('is_staff', ['name' => $party->name], 'who');

            return $who;
        }

        $mobile = ($data['who_mobile'] ?? null) ?: null;
        $party = $mobile === null ? null : self::parties($business)->where('mobile', $mobile)->first();
        $party === null || throw new MechanicException('mobile_there', ['name' => $party->name], 'who_mobile');

        return (string) Suppliers::quickAdd($business, mb_substr((string) $data['name'], 0, 100), $mobile)->getKey();
    }

    private static function parties(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
    }
}
