<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\Parties\Models\Party;

/**
 * M54.04, M54.05 One month of a mess worked out: the costs from the ledger,
 * the meals of the checked days, the rate, and of each person his part in
 * every heading, what he gave and what he gets or owes. A part is always cut
 * from the whole sum (Mess::divide), never from a rounded rate, so all parts
 * together are the costs to the paisa. Somebody who left and came back is
 * one person.
 *
 * of() works out an open month; read() gives the kept figures of a closed one.
 * Added by hand (batch 33).
 */
final class MonthBook
{
    /** What was kept when the month was closed, else as it stands now. @return array<string, mixed> of() with closed: ?MessMonth */
    public static function read(Business $business, string $month): array
    {
        $row = Months::closed($business, $month);

        return $row === null ? self::of($business, $month) + ['closed' => null] : $row->figures + ['closed' => $row];
    }

    /**
     * people is keyed by party. share = his parts together; earlier = his account before the month (parts of months that
     * are not closed taken off); balance = what he gets (above 0) or owes at the end of the month, or now.
     *
     * @return array{month: string, from: string, until: string, units: int, rate_paisa: ?int, meal_costs: int, total: int, shared: int, open_days: list<string>, waiting: list<string>,
     *     costs: list<array{id: string, code: string, name_bn: string, name_en: string, paisa: int, way: string, by_days: bool, fallback: bool, out: list<string>, nobody: bool, parts: array<string, int>}>,
     *     people: list<array<string, mixed>>}
     */
    public static function of(Business $business, string $month): array
    {
        [$from, $end] = Mess::days($month);
        $made = self::shares($business, $month);
        $before = (string) \Carbon\CarbonImmutable::parse($from)->subDay()->toDateString();
        $earlier = MessBooks::balances($business, $before);
        $waiting = Months::waiting($business, $month);

        foreach ($waiting as $old) {
            foreach (self::shares($business, $old)['costs'] as $cost) {
                foreach ($cost['parts'] as $party => $paisa) {
                    $earlier[$party] = ($earlier[$party] ?? 0) - $paisa;
                }
            }
        }

        $moves = MessBooks::moves($business, $from, $end);
        // Closed on the evening of its last day: the parts are in the books (other) already.
        $taken = Months::isClosed($business, $month);
        $people = [];
        $away = array_diff(array_unique([...array_keys($moves), ...array_keys(array_filter($earlier))]), array_keys($made['people']));

        foreach ($made['people'] + self::others($business, $away) as $party => $p) {
            $m = ($moves[$party] ?? []) + ['mess_give' => 0, 'mess_own_cost' => 0, 'mess_back' => 0, 'mess_start' => 0];
            $parts = $rest = [];

            foreach ($made['costs'] as $cost) {
                if (($part = $cost['parts'][$party] ?? 0) !== 0) {
                    $parts[$cost['id']] = $part;
                    $cost['way'] === 'meal' || $rest[] = $part;
                }
            }

            $share = array_sum($parts);
            // The parts of this very month stand in the books only once it is closed.
            $other = array_sum(array_diff_key($m, ['mess_give' => 1, 'mess_own_cost' => 1, 'mess_back' => 1, 'mess_start' => 1]));
            $row = ['earlier' => ($earlier[$party] ?? 0) + $m['mess_start'], 'given' => $m['mess_give'], 'own_cost' => $m['mess_own_cost'], 'back' => -$m['mess_back'], 'other' => $other];
            $people[] = $p + ['parts' => $parts, 'meal_part' => $share - array_sum($rest), 'share' => $share] + $row
                + ['balance' => $row['earlier'] + $row['given'] + $row['own_cost'] - $row['back'] + $row['other'] - ($taken ? 0 : $share)];
        }

        return ['month' => $month, 'from' => $from, 'until' => $made['until'], 'units' => $made['units'], 'rate_paisa' => self::rate($made['meal_costs'], $made['units']), 'meal_costs' => $made['meal_costs'],
            'total' => array_sum(array_column($made['costs'], 'paisa')), 'shared' => array_sum(array_column($people, 'share')), 'open_days' => $made['open_days'], 'waiting' => $waiting, 'costs' => $made['costs'], 'people' => $people];
    }

    /** Paisa for one whole meal, rounded to the paisa for showing only; null without meals. */
    public static function rate(int $paisa, int $units): ?int
    {
        return $units <= 0 ? null : intdiv(2 * $paisa * 100 + ($paisa < 0 ? -$units : $units), 2 * $units);
    }

    /** Name of a heading of costs()/of() in the language of the page; the plain word of a mess while the owner has not renamed it. @param array<string, mixed> $cost */
    public static function head(array $cost): string
    {
        return self::headName((string) $cost['code'], (string) $cost['name_bn'], (string) $cost['name_en']);
    }

    public static function headName(string $code, string $bn, string $en): string
    {
        static $usual = null;
        $usual ??= array_column(ChartTemplates::accounts('home'), 'name_bn', 'code');
        $key = 'mess_money.heads.'.$code;

        return ($usual[$code] ?? null) === $bn && \Illuminate\Support\Facades\Lang::has($key) ? (string) __($key) : (app()->getLocale() === 'en' && $en !== '' ? $en : $bn);
    }

    /** Meals of the month (M54.02). @return array{members: array<string, array{own: int, guest: int, units: int}>, units: int, open_days: list<string>} */
    public static function meals(Business $business, string $month): array
    {
        return class_exists(\App\Modules\MessMeals\Support\Meals::class) ? \App\Modules\MessMeals\Support\Meals::totals($business, $month) : ['members' => [], 'units' => 0, 'open_days' => []];
    }

    /**
     * Who carries what of the costs of a month, up to today when it runs.
     *
     * @return array{until: string, units: int, meal_costs: int, open_days: list<string>, costs: list<array<string, mixed>>, people: array<string, array<string, mixed>>}
     */
    private static function shares(Business $business, string $month): array
    {
        [$from, $end] = Mess::days($month);
        $until = max($from, min($end, Mess::today()));
        $meals = self::meals($business, $month);
        $seats = Mess::seats($business, $from, $until);
        $people = [];

        foreach (Mess::here($business, $from, $until) as $m) {
            $id = (string) $m->getKey();
            $p = &$people[(string) $m->party_id];
            $p ??= ['party_id' => (string) $m->party_id, 'member_id' => $id, 'ids' => [], 'name' => $m->name(), 'here' => true, 'eats' => false, 'days' => 0, 'own' => 0, 'guest' => 0, 'units' => 0, 'seats' => [], 'left_on' => null, 'joined_on' => ''];

            if ($m->joined_on->toDateString() > $p['joined_on']) {
                [$p['member_id'], $p['joined_on'], $p['left_on']] = [$id, $m->joined_on->toDateString(), $m->left_on?->toDateString()];
            }

            $p['ids'][] = $id;
            $p['eats'] = $p['eats'] || $m->eats;
            $p['days'] += Mess::daysHere($m, $from, $until);
            $p['own'] += $meals['members'][$id]['own'] ?? 0;
            $p['guest'] += $meals['members'][$id]['guest'] ?? 0;
            $p['units'] += $meals['members'][$id]['units'] ?? 0;
            $p['seats'] = [...$p['seats'], ...($seats[$id] ?? [])];
            unset($p);
        }

        $costs = [];
        $sums = MessBooks::costs($business, $from, $end);
        $accounts = Account::query()->withoutGlobalScope('business')->whereIn('id', array_keys($sums))->get()->keyBy(fn (Account $a) => (string) $a->getKey());
        $mealCosts = 0;

        foreach ($sums as $accountId => $paisa) {
            $account = $accounts[$accountId];
            $way = Ways::of($business, (string) $accountId, (string) $account->code);
            $in = array_diff_key($people, array_flip(Ways::persons($business, $way['out'])));
            $fallback = $way['way'] === 'rent' && ! self::allRents($in);
            $parts = Mess::divide($paisa, self::weights($fallback ? ['way' => 'equal', 'by_days' => $way['said'] && $way['by_days']] : $way, $in));
            $mealCosts += $way['way'] === 'meal' ? $paisa : 0;
            $costs[] = ['id' => (string) $accountId, 'code' => (string) $account->code, 'name_bn' => (string) $account->name_bn, 'name_en' => (string) $account->name_en, 'paisa' => $paisa, 'way' => $fallback ? 'equal' : $way['way'],
                'by_days' => $fallback ? $way['said'] && $way['by_days'] : $way['by_days'], 'fallback' => $fallback, 'out' => $way['out'], 'nobody' => $parts === [], 'parts' => $parts];
        }

        $people = array_map(fn (array $p) => array_diff_key($p, ['joined_on' => 1, 'seats' => 1]) + ['seat' => implode(' · ', array_unique(array_column($p['seats'], 'label')))], $people);

        return ['until' => $until, 'units' => (int) $meals['units'], 'meal_costs' => $mealCosts, 'open_days' => $meals['open_days'], 'costs' => $costs, 'people' => $people];
    }

    /** @param array<string, array<string, mixed>> $in */
    private static function allRents(array $in): bool
    {
        $seats = array_merge([], ...array_values(array_column($in, 'seats')));

        return $seats !== [] && ! in_array(null, array_column($seats, 'rent_paisa'), true) && array_sum(array_column($seats, 'rent_paisa')) > 0;
    }

    /** @param array{way: string, by_days: bool} $way @param array<string, array<string, mixed>> $in @return array<string, int> */
    private static function weights(array $way, array $in): array
    {
        return array_map(function (array $p) use ($way): int {
            $days = array_sum(array_column($p['seats'], 'days'));

            // Seats held at a time: two seats all the month = 2, one seat and then another = 1.
            $held = $days === 0 ? 0 : max(1, (int) round($days / max(1, $p['days'])));

            return match ($way['way']) {
                'meal' => (int) $p['units'],
                'seat' => $way['by_days'] ? $days : $held,
                'rent' => $way['by_days'] ? array_sum(array_map(fn (array $s) => (int) $s['rent_paisa'] * $s['days'], $p['seats']))
                    : ($days === 0 ? 0 : intdiv(array_sum(array_map(fn (array $s) => (int) $s['rent_paisa'] * $s['days'], $p['seats'])) * $held, $days)),
                default => $way['by_days'] ? (int) $p['days'] : 1,
            };
        }, $in);
    }

    /** People who were not here in the month but whose account moved or is still open. @param array<int, string> $parties @return array<string, array<string, mixed>> */
    private static function others(Business $business, array $parties): array
    {
        if ($parties === []) {
            return [];
        }

        $names = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', $parties)->pluck('name', 'id');
        $rows = MessMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('party_id', $parties)->orderBy('joined_on')->get()->keyBy('party_id');
        $out = [];

        foreach ($names->sort() as $id => $name) {
            $m = $rows[$id] ?? null;
            $out[(string) $id] = ['party_id' => (string) $id, 'member_id' => $m === null ? null : (string) $m->getKey(), 'ids' => $m === null ? [] : [(string) $m->getKey()], 'name' => (string) $name, 'here' => false, 'eats' => false, 'days' => 0,
                'own' => 0, 'guest' => 0, 'units' => 0, 'left_on' => $m?->left_on?->toDateString(), 'seat' => ''];
        }

        return $out;
    }
}
