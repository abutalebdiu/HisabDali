<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Modules\CoopSavings\Support\SheetList;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatList;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M50.02 Flats with what they pay, what is owed and the fine that would be proposed: for the lists, the sheet, the dues and the bills. It only reads. Added by hand (batch 31). */
final class ChargeList
{
    /** Flats on one page of the sheet: a form must stay under the number of fields a server takes. */
    public const PAGE = 100;

    /** Paid ahead of the next charge: asked for in the sheet from this many days before it falls due. */
    private const SOON = 6;

    /**
     * @return Collection<int, object{id: string, flat: Flat, party: ?Party, state: array<string, mixed>, charge: ?int, reserve: ?int, ask: int, fine: array{paisa: int, until: ?string, months: list<string>}}>
     */
    public static function rows(Business $business, ?string $day = null, string $words = ''): Collection
    {
        $day ??= FlatSettings::today();
        $flats = FlatList::find(Flats::active($business), $words);
        $ids = $flats->map(fn (Flat $f) => (string) $f->getKey())->all();
        $states = Charges::states($business, $ids, $day);
        $rates = Rates::nows((string) $business->getKey(), $ids, $day);
        $rule = Fines::rule($business);

        return $flats->map(function (Flat $flat) use ($states, $rates, $rule, $day) {
            $id = (string) $flat->getKey();
            $of = fn (string $kind): ?int => isset($rates[$id][$kind]) ? (int) $rates[$id][$kind]->amount_paisa : null;

            return (object) ['id' => $id, 'flat' => $flat, 'party' => Flats::payer($flat), 'state' => $states[$id], 'charge' => $of(Charges::CHARGE), 'reserve' => $of(Charges::RESERVE), 'ask' => self::ask($states[$id], $day), 'fine' => Fines::ask($rule, $states[$id], $day)];
        })->values()->toBase();
    }

    /** What to ask for on a day: all that is owed, else the next month when it falls due within a week. @param array<string, mixed> $state */
    public static function ask(array $state, string $day): int
    {
        if ($state['owed'] > 0) {
            return $state['owed'];
        }

        $soon = CarbonImmutable::parse($day)->addDays(self::SOON)->toDateString();

        return array_sum(array_map(fn (array $s) => $s['next'] !== null && $s['next']['day'] <= $soon ? $s['next']['left'] : 0, [$state['charge'], $state['reserve']]));
    }

    /** Flats that owe, grouped by how old the oldest due is. @param Collection<int, object> $rows of rows() @return array<string, Collection<int, object>> new, one, more */
    public static function byAge(Collection $rows, string $day): array
    {
        $month = CarbonImmutable::parse($day)->startOfMonth();
        $age = fn (object $r) => match (true) {
            $r->state['since'] >= $month->toDateString() => 'new',
            $r->state['since'] >= $month->subMonths(3)->toDateString() => 'one',
            default => 'more',
        };

        return ['more' => $rows->filter(fn ($r) => $age($r) === 'more')->values(), 'one' => $rows->filter(fn ($r) => $age($r) === 'one')->values(), 'new' => $rows->filter(fn ($r) => $age($r) === 'new')->values()];
    }

    /** Kind words to copy for a flat that owes. */
    public static function reminder(Business $business, Flat $flat, int $owed, string $day): string
    {
        return (string) __('flat_charges.dues.text', ['business' => $business->name, 'flat' => $flat->label(), 'sum' => SheetList::sum($owed), 'date' => SheetList::date($day)]);
    }

    /**
     * The bill of a month for each flat: a paper, never a posting. What is
     * to be paid is what is open up to the end of that month, so it always is
     * before + charge + reserve + single dues - paid already + fine.
     *
     * @return Collection<int, object{flat: Flat, party: ?Party, before: int, lines: list<array{words: string, paisa: int}>, paid: int, fine: int, total: int, last: string}>
     */
    public static function bills(Business $business, string $month, bool $onlyOwing = false): Collection
    {
        $first = $month.'-01';
        $end = CarbonImmutable::parse($first)->endOfMonth()->toDateString();
        $flats = Flats::active($business);
        $ids = $flats->map(fn (Flat $f) => (string) $f->getKey())->all();
        $states = Charges::states($business, $ids, $end);
        $plans = Charges::plans((string) $business->getKey(), $ids);
        $rule = Fines::rule($business);
        $today = FlatSettings::today();
        $last = Fines::deadline($month, FlatSettings::of($business)['last_day']);

        return $flats->map(function (Flat $flat) use ($states, $plans, $rule, $first, $end, $today, $last) {
            $id = (string) $flat->getKey();
            $state = $states[$id];
            $lines = [];
            $asked = 0;

            foreach (Charges::TYPES as $kind => $type) {
                foreach (\App\Modules\RegularDues\Support\DuePlans::days($plans[$id][$kind] ?? collect(), $end) as $due) {
                    if ($due['off'] !== null || $due['opening'] || $due['day'] < $first) {
                        continue;
                    }

                    $lines[] = ['words' => $kind === Charges::EXTRA ? (string) $due['title'] : Charges::kind($kind), 'paisa' => $due['amount']];
                    $asked += $due['amount'];
                }
            }

            $before = (int) array_sum(array_map(fn (array $u) => $u['opening'] || $u['day'] < $first ? $u['left'] : 0, $state['unpaid']));
            // As it would be asked for today; a month to come has none.
            $fine = Fines::ask($rule, $state, min($today, $end))['paisa'];

            return (object) ['flat' => $flat, 'party' => Flats::payer($flat), 'before' => $before, 'lines' => $lines, 'paid' => $asked - ($state['owed'] - $before), 'fine' => $fine, 'total' => $state['owed'] + $fine, 'last' => $last];
        })->filter(fn (object $b) => $onlyOwing ? $b->total > 0 : $b->total > 0 || $b->lines !== [])->values()->toBase();
    }
}
