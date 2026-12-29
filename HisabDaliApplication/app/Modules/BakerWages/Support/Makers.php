<?php

namespace App\Modules\BakerWages\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorWages\Support\WageException as PeopleException;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWork\Support\Work;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.05 The makers of a bakery: the staff of HR (M79), never people of M67
 * itself. The role of a worker comes only with HR (the owner's rule of 29 Dec
 * 2026): without M79 nobody is offered or added, nothing new is reckoned and
 * no advance is given; what stands is seen, what is owed is paid, and both
 * can be taken back. Who has a salary in Payroll is paid there, unless the
 * shop says so for him; that choice and the day the reckoning begins are kept
 * in businesses.settings "baker_wages". HR and salaries are read, and a new
 * person is written, by TailorWages\Support\WagePeople. Added by hand (batch 40).
 */
final class Makers
{
    public static function hrOn(Business $business): bool
    {
        return WagePeople::hrOn($business);
    }

    /** @throws WageException hr_off */
    public static function needHr(Business $business, string $field = 'form'): void
    {
        self::hrOn($business) || throw new WageException('hr_off', [], $field);
    }

    /** Who can be written as the maker of a batch: the staff, and nobody while HR is off. @return array<string, string> party id => name */
    public static function options(Business $business): array
    {
        return self::hrOn($business) ? Work::staff((string) $business->getKey())->all() : [];
    }

    public static function find(Business $business, ?string $partyId): ?Party
    {
        return Str::isUuid($partyId) ? self::query($business)->find($partyId) : null;
    }

    /** Somebody of the staff, or who made or got something here before; a customer or a supplier is not. */
    public static function known(Business $business, ?string $partyId): ?Party
    {
        return Str::isUuid($partyId) ? self::all($business)->get(strtolower((string) $partyId)) : null;
    }

    /** One of the staff who may be written down now, or a refusal. @throws WageException hr_off, person */
    public static function pick(Business $business, ?string $partyId, string $field = 'form'): Party
    {
        self::needHr($business, $field);

        return isset(self::options($business)[strtolower((string) $partyId)]) ? self::find($business, $partyId) : throw new WageException('person', [], $field);
    }

    /** @return array{since: ?string, here: list<string>} since: batches before are not reckoned; here: party ids paid here in spite of a salary */
    public static function settings(Business $business): array
    {
        $saved = (array) (($business->settings ?? [])['baker_wages'] ?? []);

        return ['since' => is_string($saved['since'] ?? null) ? $saved['since'] : null, 'here' => array_values(array_filter((array) ($saved['here'] ?? []), Str::isUuid(...)))];
    }

    /** Everybody to show here: who made something or has a reckoning or money, and the staff while HR is on. @return Collection<string, Party> by id, by name */
    public static function all(Business $business): Collection
    {
        $id = (string) $business->getKey();
        $with = collect(DB::select('select distinct maker_party_id::text as p from bake_batches where business_id = ? and maker_party_id is not null union select distinct party_id::text from baker_wage_shares where business_id = ? union select distinct party_id::text from baker_wage_runs where business_id = ? union select distinct party_id::text from baker_wage_payments where business_id = ?', [$id, $id, $id, $id]))->pluck('p');

        return self::query($business)->whereIn('id', $with->merge(array_keys(self::options($business)))->unique()->values())->orderBy('name')->get()->keyBy(fn (Party $p) => (string) $p->getKey());
    }

    /**
     * A new maker with a name and, on wish, a mobile: one of the staff of HR from now on.
     *
     * @param  array{name: string, mobile?: ?string, same_person?: bool}  $data
     *
     * @throws WageException hr_off, same_person, name_there
     */
    public static function add(Business $business, array $data): Party
    {
        self::needHr($business);

        try {
            return WagePeople::add($business, $data);
        } catch (PeopleException $e) {
            throw new WageException($e->reason, $e->values, $e->field);
        }
    }

    /** Who of these has a salary in Payroll that runs today and is not to be paid here. @param list<string> $partyIds @return list<string> */
    public static function paidInHr(Business $business, array $partyIds): array
    {
        return array_values(array_diff(WagePeople::withSalary($business, $partyIds), self::settings($business)['here']));
    }

    /** "এখানেই দিই" for somebody with a salary, or no longer. */
    public static function here(Business $business, Party $party, bool $on): void
    {
        $id = (string) $party->getKey();
        self::keep($business, fn (array $s) => ['here' => array_values(array_unique([...array_diff($s['here'], [$id]), ...($on ? [$id] : [])]))] + $s);
        Audit::record('commerce.bakery.wage.'.($on ? 'here_on' : 'here_off'), $party, summary: __('baker_wages.audit.'.($on ? 'here_on' : 'here_off'), ['name' => $party->name], 'bn'), business: $business);
    }

    /** What was made before this day is settled already and never reckoned here. */
    public static function since(Business $business, ?string $day): void
    {
        self::keep($business, fn (array $s) => ['since' => $day] + $s);
        Audit::record('commerce.bakery.wage.since', $business, summary: __('baker_wages.audit.since', ['day' => $day ?? '-'], 'bn'), business: $business);
    }

    /** @param \Closure(array{since: ?string, here: list<string>}): array<string, mixed> $change */
    private static function keep(Business $business, \Closure $change): void
    {
        DB::transaction(function () use ($business, $change) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $row->forceFill(['settings' => ['baker_wages' => $change(self::settings($row))] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function query(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
