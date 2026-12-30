<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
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
 * M70.03, M71.03, M72.03 Whose work is written: the staff of HR (M79), and
 * in a brick kiln the sardar, a contractor who is a supplier (contract), as is a
 * mechanic who takes work by the job in a garage (batch 47). The
 * role of a worker comes only with HR (the owner's rule of 29 Dec 2026):
 * without M79 no name of the staff is offered or added, nothing new of them
 * is reckoned and no advance is given; what stands is seen, what is owed is
 * paid, and both can be taken back. A sardar needs no HR. Who has a salary
 * in Payroll is paid there, unless the business says so for him; that choice
 * and the day the reckoning begins are kept in businesses.settings
 * "work_wages.<trade>". HR and salaries are read, and a new person is
 * written, by TailorWages\Support\WagePeople. Added by hand (batch 42).
 */
final class People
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

    /** Who can be written as the one who did it: the staff, and nobody while HR is off. @return array<string, string> party id => name */
    public static function options(Business $business, string $trade): array
    {
        Trades::get($trade);

        return self::hrOn($business) ? Work::staff((string) $business->getKey())->all() : [];
    }

    /** The staff, and the sardars of a kiln: for a rate, for work written by hand and for money. @return array<string, string> party id => name */
    public static function all(Business $business, string $trade): array
    {
        return self::options($business, $trade) + self::contractors($business, $trade);
    }

    /** @return array<string, string> party id => name */
    public static function contractors(Business $business, string $trade): array
    {
        return match (true) {
            $trade === Trades::BRICK && class_exists(Sardars::class) => Sardars::options($business),
            // Batch 47 (M84.04): mechanics who take work by the job.
            $trade === Trades::GARAGE && class_exists(Mechanics::class) => Mechanics::contractors($business),
            default => [],
        };
    }

    public static function find(Business $business, ?string $partyId): ?Party
    {
        return Str::isUuid($partyId) ? self::query($business)->find($partyId) : null;
    }

    /** Somebody of the staff, a sardar, or who has work, a reckoning or money here; any other customer or supplier is not. */
    public static function known(Business $business, string $trade, ?string $partyId): ?Party
    {
        return Str::isUuid($partyId) ? self::everybody($business, $trade)->get(strtolower((string) $partyId)) : null;
    }

    /** One of the staff who may be written down now, or a refusal. @throws WageException hr_off, person */
    public static function pick(Business $business, string $trade, ?string $partyId, string $field = 'form'): Party
    {
        self::needHr($business, $field);

        return isset(self::options($business, $trade)[strtolower((string) $partyId)]) ? self::find($business, $partyId) : throw new WageException('person', [], $field);
    }

    /** Is he a contractor (owed on 2010) in this trade? By what is written for him, else by the list of sardars. */
    public static function isContract(Business $business, string $trade, string $partyId): bool
    {
        return self::contracts($business, $trade, [$partyId]) !== [];
    }

    /** Which of these are contractors. @param list<string> $partyIds @return array<string, true> */
    public static function contracts(Business $business, string $trade, array $partyIds): array
    {
        if ($partyIds === []) {
            return [];
        }

        $of = fn (string $table) => DB::table($table)->where('business_id', $business->getKey())->where('trade', $trade)->whereIn('party_id', $partyIds)->selectRaw('party_id::text as p, contract');
        $written = $of('work_entries')->whereNull('dropped_at')->union($of('work_wage_runs')->whereNull('undone_at'))->union($of('work_wage_payments'))->get();
        $yes = $written->filter(fn (object $r) => (bool) $r->contract)->pluck('p')->mapWithKeys(fn (string $p) => [$p => true])->all();
        $more = array_diff($partyIds, $written->pluck('p')->all());
        $staff = $more === [] ? [] : self::options($business, $trade);

        return $yes + array_map(fn () => true, array_diff_key(array_intersect_key($more === [] ? [] : self::contractors($business, $trade), array_flip($more)), $staff));
    }

    /** @return array{since: ?string, here: list<string>} since: work before is not reckoned; here: party ids paid here in spite of a salary */
    public static function settings(Business $business, string $trade): array
    {
        $saved = (array) (($business->settings ?? [])['work_wages'][$trade] ?? []);

        return ['since' => is_string($saved['since'] ?? null) ? $saved['since'] : null, 'here' => array_values(array_filter((array) ($saved['here'] ?? []), Str::isUuid(...)))];
    }

    /** Everybody to show here: who has work, a reckoning or money, the staff while HR is on, and the sardars. @return Collection<string, Party> by id, by name */
    public static function everybody(Business $business, string $trade): Collection
    {
        [$id, $with] = [(string) $business->getKey(), collect()];

        foreach (['work_entries', 'work_wage_runs', 'work_wage_payments'] as $table) {
            $with = $with->merge(DB::table($table)->where('business_id', $id)->where('trade', $trade)->when($table === 'work_entries', fn ($q) => $q->whereNull('dropped_at'))->distinct()->selectRaw('party_id::text as p')->pluck('p'));
        }

        return self::query($business)->whereIn('id', $with->merge(array_keys(self::all($business, $trade)))->unique()->values())->orderBy('name')->get()->keyBy(fn (Party $p) => (string) $p->getKey());
    }

    /**
     * A new worker with a name and, on wish, a mobile: an employee of HR from now on, so the attendance book has him too.
     *
     * @param  array{name: string, mobile?: ?string, same_person?: bool}  $data
     *
     * @throws WageException hr_off, same_person, name_there|HrException already_left
     */
    public static function add(Business $business, array $data, ?string $userId = null): Party
    {
        self::needHr($business);

        try {
            return DB::transaction(function () use ($business, $data, $userId) {
                $party = WagePeople::add($business, $data);
                Employees::ofParty($business, $party, 'daily', $userId ?? (string) $business->owner_id);

                return $party;
            });
        } catch (PeopleException $e) {
            throw new WageException($e->reason, $e->values, $e->field);
        }
    }

    /** Who of these has a salary in Payroll that runs today and is not to be paid here. @param list<string> $partyIds @return list<string> */
    public static function paidInHr(Business $business, string $trade, array $partyIds): array
    {
        return array_values(array_diff(WagePeople::withSalary($business, $partyIds), self::settings($business, $trade)['here']));
    }

    /** "এখানেই দিই" for somebody with a salary, or no longer. */
    public static function here(Business $business, string $trade, Party $party, bool $on): void
    {
        $id = (string) $party->getKey();
        self::keep($business, $trade, fn (array $s) => ['here' => array_values(array_unique([...array_diff($s['here'], [$id]), ...($on ? [$id] : [])]))] + $s);
        Audit::record(Trades::get($trade)['area'].'.wage.'.($on ? 'here_on' : 'here_off'), $party, summary: __('work_wages.audit.'.($on ? 'here_on' : 'here_off'), ['name' => $party->name], 'bn'), business: $business);
    }

    /** What was done before this day is settled already and never reckoned here. */
    public static function since(Business $business, string $trade, ?string $day): void
    {
        self::keep($business, $trade, fn (array $s) => ['since' => $day] + $s);
        Audit::record(Trades::get($trade)['area'].'.wage.since', $business, summary: __('work_wages.audit.since', ['day' => $day ?? '-'], 'bn'), business: $business);
    }

    /** @param \Closure(array{since: ?string, here: list<string>}): array<string, mixed> $change */
    private static function keep(Business $business, string $trade, \Closure $change): void
    {
        DB::transaction(function () use ($business, $trade, $change) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $all = (array) ($row->settings ?? []);
            $row->forceFill(['settings' => ['work_wages' => [$trade => $change(self::settings($row, $trade))] + (array) ($all['work_wages'] ?? [])] + $all])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function query(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
