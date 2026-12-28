<?php

namespace App\Modules\TailorWages\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Payroll\Support\Structures;
use App\Modules\TailorWork\Support\Work;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M62.04 The tailors who are paid here: parties of M10 with a role of the
 * staff (TailorWork\Support\Work::staff), added here with a name and a mobile
 * when they are new. Somebody whose pay stands in Payroll (M79) is paid there
 * and not here, unless the shop says so for him. That choice and the day the
 * reckoning begins are kept in businesses.settings "tailor_wages". The role of a
 * worker comes only with HR (M79; the owner's rule of 29 Dec 2026, batch 39): with
 * HR off nobody new is added, nothing new is reckoned and no advance is given;
 * what stands is seen, what is owed is paid, and both can be taken back. Added by
 * hand (batch 38).
 */
final class WagePeople
{
    /** @return array{since: ?string, here: list<string>} since: pieces that were ready before are not reckoned; here: party ids paid here in spite of a salary */
    public static function settings(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['tailor_wages'] ?? []);

        return ['since' => is_string($saved['since'] ?? null) ? $saved['since'] : null, 'here' => array_values(array_filter((array) ($saved['here'] ?? []), Str::isUuid(...)))];
    }

    /** Whether HR (M79) is on, without which there are no new wages here. */
    public static function hrOn(Business $business): bool
    {
        return in_array('M79', $business->enabledModules(), true);
    }

    /** @throws WageException hr_off */
    public static function needHr(Business $business, string $field = 'form'): void
    {
        self::hrOn($business) || throw new WageException('hr_off', [], $field);
    }

    /** Everybody who may be paid here: the staff and whoever has work or a reckoning. @return Collection<string, Party> by id, by name */
    public static function all(Business $business): Collection
    {
        $id = (string) $business->getKey();
        $with = collect(DB::select('select distinct worker_party_id::text as p from tailor_pieces where business_id = ? and worker_party_id is not null union select distinct party_id::text from tailor_wage_parts where business_id = ? union select distinct party_id::text from tailor_wage_runs where business_id = ? union select distinct party_id::text from tailor_wage_payments where business_id = ?', [$id, $id, $id, $id]))->pluck('p');

        return self::query($business)->whereIn('id', $with->merge(Work::staff($id)->keys())->unique()->values())->orderBy('name')->get()->keyBy(fn (Party $p) => (string) $p->getKey());
    }

    /** @return array<string, string> party id => name, for a list to pick from */
    public static function options(Business $business): array
    {
        return self::all($business)->map(fn (Party $p) => (string) $p->name)->all();
    }

    public static function find(Business $business, ?string $partyId): ?Party
    {
        return Str::isUuid($partyId) ? self::query($business)->find($partyId) : null;
    }

    /**
     * A tailor with a name and, on wish, a mobile. A number a party has already means that party, after a yes.
     *
     * @param  array{name: string, mobile?: ?string, same_person?: bool}  $data
     *
     * @throws WageException hr_off, same_person, name_there
     */
    public static function add(Business $business, array $data): Party
    {
        self::needHr($business);

        return WageBook::locked($business, function () use ($business, $data) {
            [$name, $mobile] = [trim($data['name']), blank($data['mobile'] ?? null) ? null : (string) $data['mobile']];
            $same = fn (?string $a) => Item::normalizeName((string) $a) === Item::normalizeName($name);
            $party = $mobile === null ? null : self::query($business)->where('mobile', $mobile)->where('status', Party::ACTIVE)->first();

            if ($party !== null && ! ($data['same_person'] ?? false) && ! $same($party->name)) {
                throw new WageException('same_person', ['name' => $party->name], 'same_person');
            }
            if ($party === null && Work::staff((string) $business->getKey())->contains(fn (string $n) => $same($n))) {
                throw new WageException('name_there', ['name' => $name], 'name');
            }
            if ($party === null) {
                $party = new Party(['name' => $name, 'mobile' => $mobile]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('hr.audit.party_created', ['name' => $party->name], 'bn'), meta: ['roles' => ['worker']], business: $business);
            }

            PartyRoles::open($party, 'worker');

            return $party;
        });
    }

    /** Who of these has a salary in Payroll that runs today and is not to be paid here. @param list<string> $partyIds @return list<string> */
    public static function paidInHr(Business $business, array $partyIds): array
    {
        return array_values(array_diff(self::withSalary($business, $partyIds), self::settings($business)['here']));
    }

    /** @param list<string> $partyIds @return list<string> party ids */
    public static function withSalary(Business $business, array $partyIds): array
    {
        if ($partyIds === [] || ! self::hrOn($business)) {
            return [];
        }

        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $partyIds)->get()->reject(fn (Employee $e) => $e->isLeft());
        $paid = $people->isEmpty() ? collect() : Structures::onDay($business, $people->modelKeys(), WageBook::today());

        return $people->filter(fn (Employee $e) => isset($paid[(string) $e->getKey()]))->map(fn (Employee $e) => (string) $e->party_id)->values()->all();
    }

    /** "এখানেই দিই" for somebody with a salary, or no longer. */
    public static function here(Business $business, Party $party, bool $on): void
    {
        $id = (string) $party->getKey();
        self::keep($business, fn (array $s) => ['here' => array_values(array_unique([...array_diff($s['here'], [$id]), ...($on ? [$id] : [])]))] + $s);
        Audit::record('commerce.tailoring.wage.'.($on ? 'here_on' : 'here_off'), $party, summary: __('tailor_wages.audit.'.($on ? 'here_on' : 'here_off'), ['name' => $party->name], 'bn'), business: $business);
    }

    /** Pieces that were ready before this day are settled already and never reckoned here. */
    public static function since(Business $business, ?string $day): void
    {
        self::keep($business, fn (array $s) => ['since' => $day] + $s);
        Audit::record('commerce.tailoring.wage.since', $business, summary: __('tailor_wages.audit.since', ['day' => $day ?? '-'], 'bn'), business: $business);
    }

    /** The tailor behind a login: only through the list of employees (M79.01), the one place that ties the two. */
    public static function behind(?Membership $membership): ?Party
    {
        return Employees::behind($membership)?->party;
    }

    /** @param \Closure(array{since: ?string, here: list<string>}): array<string, mixed> $change */
    private static function keep(Business $business, \Closure $change): void
    {
        DB::transaction(function () use ($business, $change) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $row->forceFill(['settings' => ['tailor_wages' => $change(self::settings($row))] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function query(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
