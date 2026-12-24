<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.02 What the flats of a building are asked for and what came; it only
 * reads. What is asked for are the regular and single dues of DuePlans, all
 * on the flat and none on a person; what came is the ledger, by flat. The
 * money of each kind is laid over the days of its kind, the oldest first, so
 * nothing owed is kept anywhere.
 *
 * Kinds: charge (4979), reserve (4982), extra (4981), fine (4978). Single
 * dues that go into a fund are a row of their own for each fund (the series
 * of the agreement is the id of the fund), so the money of one fund never
 * pays what another one asks for. Added by hand (batch 31).
 */
final class Charges
{
    public const CHARGE = 'charge';

    public const RESERVE = 'reserve';

    public const EXTRA = 'extra';

    public const FINE = 'fine';

    /** kind => account of the ledger */
    public const ACCOUNTS = [self::CHARGE => '4979', self::RESERVE => '4982', self::EXTRA => '4981', self::FINE => '4978'];

    /** kind => type of the agreement */
    public const TYPES = [self::CHARGE => DuePlans::CHARGE, self::RESERVE => DuePlans::RESERVE, self::EXTRA => DuePlans::EXTRA];

    /** The series of a regular agreement and of single dues of no fund. */
    public const MAIN = 'main';

    /**
     * All of a flat together, in the shape of DuePlans::state(): due, paid,
     * owed, ahead, unpaid (rows with kind and fund_id beside day, amount,
     * left, title, plan), paid_until and next of the charge. The states of
     * the kinds stand under charge, reserve and extra (fund id or 'main' =>
     * state); months = unpaid months of the charge, since = the oldest day
     * that is open, fined_until as Fines needs it.
     *
     * @return array<string, mixed>
     */
    public static function state(Flat $flat, ?string $day = null): array
    {
        return self::states((string) $flat->business_id, [(string) $flat->getKey()], $day)[(string) $flat->getKey()];
    }

    /** The same for many: flat id => state; every flat that is asked for is in it. @param list<string>|null $flatIds null = every flat in use @return array<string, array<string, mixed>> */
    public static function states(Business|string $business, ?array $flatIds = null, ?string $day = null): array
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        $day ??= FlatSettings::today();
        $flatIds ??= Flat::query()->withoutGlobalScope('business')->where('business_id', $id)->active()->pluck('asset_id')->map(strval(...))->all();
        $plans = self::plans($id, $flatIds);
        $paid = self::paid($id, $flatIds);
        $fined = FlatReceipt::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('asset_id', $flatIds)->fineSettled()->toBase()->groupBy('asset_id')->selectRaw('asset_id, max(fined_until) as d')->pluck('d', 'asset_id');
        $out = [];

        foreach ($flatIds as $flatId) {
            $out[$flatId] = self::lay($plans[$flatId] ?? [], $paid[$flatId] ?? [], $day) + ['fined_until' => isset($fined[$flatId]) ? substr((string) $fined[$flatId], 0, 10) : null];
        }

        return $out;
    }

    /**
     * Which flats owe something on a day, in the order of the flats.
     *
     * @return Collection<int, object{flat: Flat, party: ?Party, owed: int, since: string, months: int, state: array<string, mixed>}>
     */
    public static function dues(Business $business, ?string $day = null): Collection
    {
        $flats = Flats::active($business);
        $states = self::states($business, $flats->map(fn (Flat $f) => (string) $f->getKey())->all(), $day);

        return $flats->map(function (Flat $flat) use ($states) {
            $state = $states[(string) $flat->getKey()];

            return (object) ['flat' => $flat, 'party' => Flats::payer($flat), 'owed' => $state['owed'], 'since' => $state['since'], 'months' => $state['months'], 'state' => $state];
        })->filter(fn (object $r) => $r->owed > 0)->values()->toBase();
    }

    /** What came in, from the ledger, by the day it was paid. @return array{charge: int, reserve: int, extra: int, fine: int} */
    public static function figures(Business $business, string $from, string $until): array
    {
        $sums = self::ledger((string) $business->getKey(), array_values(self::ACCOUNTS))->whereBetween('l.entry_date', [$from, $until])->groupBy('a.code')->selectRaw('a.code, sum(l.credit) - sum(l.debit) as n')->pluck('n', 'code');

        return array_map(fn (string $code) => (int) ($sums[$code] ?? 0), self::ACCOUNTS);
    }

    /**
     * One single due for these flats (a repair, water, the community hall).
     * With $fundId what is paid for it goes into that fund. The same $key
     * twice does it once.
     *
     * @param  list<Flat>|Collection<int, Flat>  $flats
     * @param  array<string, int>  $paisaByFlat  flat id => paisa; without one or with 0 the flat is left out
     * @return string the id of this levy, for Levies::find()
     *
     * @throws FlatException nobody, sum_max, title, fund
     */
    public static function extra(Business $business, iterable $flats, array $paisaByFlat, string $day, string $title, ?string $fundId, string $userId, ?string $key = null): string
    {
        return Levies::make($business, $flats, $paisaByFlat, $day, $title, $fundId, $userId, $key);
    }

    /**
     * What a payment of this size on this day is for: the oldest first, then
     * the months to come. What is left when nothing is asked for any more is
     * charge paid ahead.
     *
     * @param  array<string, list<Schedule>|Collection>  $plans  of the flat, as plans() gives them
     * @param  array<string, array<string, int>>  $paid  as paid() gives it
     * @param  string|null  $only  charge, reserve or extra: nothing else is paid
     * @return array{rows: list<array{kind: string, fund_id: ?string, day: ?string, title: ?string, paisa: int}>, over: int} over: what has no place (only with $only)
     */
    public static function spread(array $plans, array $paid, int $sum, string $day, ?string $only = null): array
    {
        $rows = [];
        $far = \Carbon\CarbonImmutable::parse(max($day, FlatSettings::today()))->addMonthsNoOverflow((int) FlatSettings::get('ahead_months'))->toDateString();
        $open = array_filter(self::lay($plans, $paid, $far)['unpaid'], fn (array $u) => $only === null || $u['kind'] === $only);

        foreach ($open as $u) {
            if ($sum <= 0) {
                break;
            }

            $take = min($sum, $u['left']);
            $sum -= $take;
            $rows[] = ['kind' => $u['kind'], 'fund_id' => $u['fund_id'], 'day' => $u['opening'] ? null : $u['day'], 'title' => $u['title'], 'paisa' => $take];
        }

        if ($sum > 0 && in_array($only, [null, self::CHARGE], true)) {
            $rows[] = ['kind' => self::CHARGE, 'fund_id' => null, 'day' => null, 'title' => null, 'paisa' => $sum];
            $sum = 0;
        }

        return ['rows' => $rows, 'over' => $sum];
    }

    /** The agreements of flats: flat id => kind => all of them, oldest first. @param list<string> $flatIds @return array<string, array<string, Collection<int, Schedule>>> */
    public static function plans(string $businessId, array $flatIds): array
    {
        $out = [];

        foreach (self::TYPES as $kind => $type) {
            foreach (DuePlans::of($businessId, $type, $flatIds)->groupBy(fn (Schedule $s) => (string) $s->asset_id) as $flatId => $own) {
                $out[$flatId][$kind] = $own->values();
            }
        }

        return $out;
    }

    /** What came: flat id => 'charge' | 'reserve' => paisa, 'extra' => fund id or 'main' => paisa. @param list<string> $flatIds @return array<string, array<string, mixed>> */
    public static function paid(string $businessId, array $flatIds): array
    {
        $out = [];
        $kinds = array_flip(self::ACCOUNTS);

        foreach (self::ledger($businessId, [self::ACCOUNTS[self::CHARGE], self::ACCOUNTS[self::RESERVE], self::ACCOUNTS[self::EXTRA]])->whereIn('l.asset_id', $flatIds)
            ->groupBy('l.asset_id', 'a.code', 'l.fund_id')->selectRaw('l.asset_id, a.code, l.fund_id, sum(l.credit) - sum(l.debit) as n')->get() as $r) {
            $kind = $kinds[(string) $r->code];

            if ($kind === self::EXTRA) {
                $out[(string) $r->asset_id][$kind][$r->fund_id === null ? self::MAIN : (string) $r->fund_id] = (int) $r->n;
            } else {
                $out[(string) $r->asset_id][$kind] = ($out[(string) $r->asset_id][$kind] ?? 0) + (int) $r->n;
            }
        }

        return $out;
    }

    /** "সার্ভিস চার্জ", "রিজার্ভ ফান্ড", ... */
    public static function kind(string $kind): string
    {
        return (string) __('flat_charges.kinds.'.$kind);
    }

    /** @param array<string, string|int> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): FlatException
    {
        return new FlatException($reason, $values, $field, 'flat_charges');
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, Collection<int, Schedule>> $plans @param array<string, mixed> $paid @return array<string, mixed> */
    private static function lay(array $plans, array $paid, string $day): array
    {
        $charge = DuePlans::state($plans[self::CHARGE] ?? collect(), (int) ($paid[self::CHARGE] ?? 0), $day);
        $reserve = DuePlans::state($plans[self::RESERVE] ?? collect(), (int) ($paid[self::RESERVE] ?? 0), $day);
        $bySeries = ($plans[self::EXTRA] ?? collect())->groupBy(fn (Schedule $s) => DuePlans::series($s));
        $extra = [];

        foreach (array_unique([...$bySeries->keys()->all(), ...array_keys($paid[self::EXTRA] ?? [])]) as $series) {
            $extra[$series] = DuePlans::state($bySeries->get($series, collect())->values(), (int) ($paid[self::EXTRA][$series] ?? 0), $day);
        }

        $unpaid = [];
        $mark = function (array $state, string $kind, ?string $fund) use (&$unpaid) {
            foreach ($state['unpaid'] as $u) {
                $unpaid[] = $u + ['kind' => $kind, 'fund_id' => $fund];
            }
        };
        $mark($charge, self::CHARGE, null);
        $mark($reserve, self::RESERVE, null);

        foreach ($extra as $series => $state) {
            $mark($state, self::EXTRA, $series === self::MAIN ? null : (string) $series);
        }

        // Stable: of one day the charge comes first, then the reserve fund, then single dues.
        usort($unpaid, fn (array $a, array $b) => $a['day'] <=> $b['day']);
        $all = [$charge, $reserve, ...array_values($extra)];
        $sum = fn (string $key) => array_sum(array_column($all, $key));

        return ['due' => $sum('due'), 'paid' => $sum('paid'), 'owed' => $sum('owed'), 'ahead' => $sum('ahead'), 'unpaid' => $unpaid, 'paid_until' => $charge['paid_until'], 'next' => $charge['next'],
            'charge' => $charge, 'reserve' => $reserve, 'extra' => $extra, 'since' => $unpaid[0]['day'] ?? null, 'months' => count(array_filter($charge['unpaid'], fn (array $u) => ! $u['opening']))];
    }

    /** @param list<string> $codes */
    private static function ledger(string $businessId, array $codes): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('l.is_closing', false)->whereIn('a.code', $codes);
    }
}
