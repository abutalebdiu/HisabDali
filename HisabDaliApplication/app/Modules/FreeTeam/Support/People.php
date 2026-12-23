<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M47.04 The only writer of free_team_people: who works for the agency. A
 * person is a party of M10: a member of the team has the role worker, a
 * subcontractor the role supplier. A mobile that a party has already means
 * that party, after a yes. Rates never go into the audit log. Added by hand
 * (batch 29).
 */
final class People
{
    /**
     * @param  array{name: string, mobile?: ?string, kind: string, membership_id?: ?string, skill?: ?string, hour?: ?int, percent_bp?: ?int, note?: ?string}  $data  hour in paisa
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException already_here, mobile_taken, login_used, not_member
     */
    public static function add(Business $business, array $data, string $userId, bool $same = false): FreeTeamPerson
    {
        return DB::transaction(function () use ($business, $data, $userId, $same) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $party = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->lockForUpdate()->first();
            $role = $data['kind'] === FreeTeamPerson::MEMBER ? 'worker' : 'supplier';

            if ($party !== null) {
                self::all($business)->where('party_id', $party->getKey())->exists() && throw Refuse::because('already_here', ['name' => $party->name], 'mobile');
                $same || throw Refuse::because('mobile_taken', ['name' => $party->name], 'same');
            } else {
                $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('workers.audit_party_created', ['name' => $party->name], 'bn'), meta: ['roles' => [$role]], business: $business);
            }

            $party->roles()->firstOrCreate(['role_key' => $role]);
            $person = new FreeTeamPerson;
            $person->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'kind' => $data['kind'], 'created_by' => $userId] + self::columns($business, $data))->save();
            $person->setRelation('party', $party);
            Audit::record('service.freelance.team.person_added', $person, summary: __('free_team.audit.person_added', ['name' => $party->name, 'kind' => $person->kindLabel('bn')], 'bn'), business: $business);

            return $person;
        });
    }

    /** @param array<string, mixed> $data as add() @throws \App\Modules\FreeProjects\Support\FreeException mobile_taken_other, login_used, kind_fixed, login_fixed */
    public static function change(FreeTeamPerson $person, array $data): FreeTeamPerson
    {
        return DB::transaction(function () use ($person, $data) {
            $business = Business::query()->whereKey($person->business_id)->lockForUpdate()->firstOrFail();
            $person = self::lock($person);
            $party = Party::query()->withoutGlobalScope('business')->whereKey($person->party_id)->lockForUpdate()->firstOrFail();
            $other = blank($data['mobile'] ?? null) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $person->business_id)->where('mobile', $data['mobile'])->where('status', Party::ACTIVE)->whereKeyNot($party->getKey())->first();
            $other === null || throw Refuse::because('mobile_taken_other', ['name' => $other->name], 'mobile');

            // What was written stands on the account of the kind it was written with.
            if ($data['kind'] !== $person->kind) {
                $person->earnings()->exists() && throw Refuse::because('kind_fixed', ['name' => $party->name], 'kind');
                $party->roles()->firstOrCreate(['role_key' => $data['kind'] === FreeTeamPerson::MEMBER ? 'worker' : 'supplier']);
            }

            // Hours stand under the login: with another person they would be paid a second time.
            $person->membership_id !== null && (string) $person->membership_id !== (string) ($data['membership_id'] ?? '') && $person->earnings()->where('basis', FreeTeamEarning::HOURS)->standing()->exists()
                && throw Refuse::because('login_fixed', ['name' => $party->name], 'membership_id');
            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();
            $party->wasChanged() && Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: $business);
            $person->forceFill(['kind' => $data['kind']] + self::columns($business, $data, $person));
            $rate = $person->isDirty(['hour_paisa', 'percent_bp']);
            $changed = $person->isDirty();
            $person->save();
            $person->setRelation('party', $party);
            $changed && Audit::record('service.freelance.team.person_changed', $person, summary: __('free_team.audit.'.($rate ? 'rate_changed' : 'person_changed'), ['name' => $party->name], 'bn'), business: $business);

            return $person;
        });
    }

    /** Off the lists, or back on them; what was written stays. @throws \App\Modules\FreeProjects\Support\FreeException has_balance */
    public static function archive(FreeTeamPerson $person, bool $away): void
    {
        DB::transaction(function () use ($person, $away) {
            $row = self::lock($person);
            $owed = $away ? Team::owedTo($row) : 0;
            $owed > 0 && throw Refuse::because('has_balance', ['name' => $row->name(), 'sum' => Money::show($owed)]);
            $row->forceFill(['archived_at' => $away ? now() : null])->save();
            Audit::record('service.freelance.team.person_'.($away ? 'archived' : 'restored'), $row, summary: __('free_team.audit.'.($away ? 'archived' : 'restored'), ['name' => $row->name()], 'bn'), business: (string) $row->business_id);
        });
    }

    /** Inside a transaction: everything about one person goes one after the other. */
    public static function lock(FreeTeamPerson $person): FreeTeamPerson
    {
        return FreeTeamPerson::query()->withoutGlobalScope('business')->whereKey($person->getKey())->with('party')->lockForUpdate()->firstOrFail();
    }

    /** People on the list, by name. @return Collection<int, FreeTeamPerson> */
    public static function active(Business $business): Collection
    {
        return self::all($business)->active()->with('party')->get()->sortBy(fn (FreeTeamPerson $p) => $p->name())->values();
    }

    /** For a picker. @return array<string, string> person id => "name · kind" */
    public static function options(Business $business): array
    {
        return self::active($business)->mapWithKeys(fn (FreeTeamPerson $p) => [(string) $p->getKey() => $p->name().' · '.$p->kindLabel()])->all();
    }

    /** The person behind a login, or null. */
    public static function behind(?Membership $membership): ?FreeTeamPerson
    {
        return $membership === null ? null : FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $membership->business_id)->where('membership_id', $membership->getKey())->with('party')->first();
    }

    /** The login of a person of the team, given the party: hours of the clock stand under the login. */
    public static function membershipOf(string $businessId, string $partyId): ?string
    {
        return FreeTeamPerson::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->value('membership_id');
    }

    /** Logins nobody of the team is linked to yet. @return array<string, string> membership id => name */
    public static function freeLogins(Business $business, ?string $keep = null): array
    {
        $used = self::all($business)->whereNotNull('membership_id')->pluck('membership_id')->map(strval(...))->reject(fn (string $id) => $id === $keep)->all();

        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotIn('id', $used)->orderBy('name')->get()
            ->mapWithKeys(fn (Membership $m) => [(string) $m->getKey() => (string) $m->name])->all();
    }

    /**
     * Those who are employees with a salary of M79 too, while M79 is on: they get the salary there.
     *
     * @param  list<string>  $partyIds
     * @return array<string, true> party id
     */
    public static function employees(Business $business, array $partyIds): array
    {
        if ($partyIds === [] || ! ModuleSwitch::on($business, 'hr')) {
            return [];
        }

        return Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->where('state', '!=', 'left')->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<FreeTeamPerson> */
    public static function all(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return FreeTeamPerson::query()->withoutGlobalScope('business')->where('free_team_people.business_id', $business->getKey());
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function columns(Business $business, array $data, ?FreeTeamPerson $person = null): array
    {
        $login = $data['membership_id'] ?? null;

        if (filled($login)) {
            Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($login)->where('status', Membership::ACTIVE)->exists() || (string) $person?->membership_id === $login || throw Refuse::because('not_member', [], 'membership_id');
            self::all($business)->where('membership_id', $login)->when($person !== null, fn ($q) => $q->whereKeyNot($person->getKey()))->exists() && throw Refuse::because('login_used', [], 'membership_id');
        }

        return ['membership_id' => blank($login) ? null : $login, 'skill' => $data['skill'] ?? null, 'hour_paisa' => ($data['hour'] ?? 0) > 0 ? $data['hour'] : null, 'percent_bp' => ($data['percent_bp'] ?? 0) > 0 ? $data['percent_bp'] : null, 'note' => $data['note'] ?? null];
    }
}
