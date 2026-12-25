<?php

namespace App\Modules\RentBills\Support;

use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\RentCharges\Support\ChargeBook;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use Carbon\CarbonImmutable;

/**
 * M55.03 The bill of a month as the software proposes it: the rent of the
 * agreement (by days when somebody came or left within the month), the
 * charges of the unit, readings, and repairs the tenant pays. The landlord
 * looks, changes and presses. It only reads. Added by hand (batch 34).
 */
final class Proposal
{
    /**
     * @param  string  $kind  RentBill::MONTH; an extra or last bill has no rent, the last one the readings that are still open
     * @param  list<array{id: string, words: string, paisa: int}>|null  $repairs  Repairs::forTenant() when it is known already
     * @return array{month: string, from: string, until: string, days: int, of: int, rent: ?int, rent_part: ?int, agreed: bool, lines: list<array<string, mixed>>, repairs: list<array{id: string, words: string, paisa: int}>, due_on: string, day: string, needs: list<string>, total: int, sets_off: bool}
     */
    public static function for(RentTenancy $tenancy, string $month, ChargeBook $book, string $kind = RentBill::MONTH, ?array $repairs = null): array
    {
        [$from, $until, $days, $of] = self::span($tenancy, $month);
        // Written for a day within the month (for somebody who lived here before, or after a gap): it counts for this month too.
        $agreement = class_exists(Agreements::class) ? Agreements::on($tenancy, $from) ?? Agreements::on($tenancy, $until) : null;
        $rent = $agreement === null || $kind !== RentBill::MONTH ? null : Agreements::rentOf($agreement, max($from, $agreement->starts_on->toDateString()));
        $part = $rent === null ? null : ChargeBook::part($rent, $days, $of);
        $lines = match ($kind) {
            RentBill::MONTH => $book->lines($tenancy, $days, $of),
            RentBill::LAST => array_values(array_filter($book->lines($tenancy, $days, $of), fn (array $l) => $l['way'] === RentCharge::METER)),
            default => [],
        };
        $lines = array_map(fn (array $l) => $l + ['key' => $l['reading'] ?? $l['charge']], $lines);
        $repairs ??= class_exists(Repairs::class) ? Repairs::forTenant($tenancy) : [];
        $needs = array_values(array_unique(array_filter([$kind === RentBill::MONTH && $rent === null ? 'agreement' : null, ...array_column($lines, 'need')])));

        return ['month' => $month, 'from' => $from, 'until' => $until, 'days' => $days, 'of' => $of, 'rent' => $rent, 'rent_part' => $part, 'agreed' => $agreement !== null, 'lines' => $lines, 'repairs' => $repairs,
            'due_on' => self::due($tenancy, $month, $agreement?->content()['due_day'] ?? (int) RentSettings::of($book->business)['due_day']), 'day' => self::day($month), 'needs' => $needs,
            'total' => (int) $part + (int) array_sum(array_column($lines, 'paisa')) + (int) array_sum(array_column($repairs, 'paisa')), 'sets_off' => (int) ($agreement?->content()['set_off'] ?? 0) > 0];
    }

    /** Lines ready for RentBills::make() as they are proposed. @param array<string, mixed> $p @return list<array<string, mixed>> */
    public static function ready(array $p): array
    {
        return self::filled($p, ['rent' => $p['rent_part'], 'less' => 0, 'charge' => collect($p['lines'])->pluck('paisa', 'key')->all(), 'repair' => collect($p['repairs'])->pluck('paisa', 'id')->all()]);
    }

    /**
     * The same with the sums of the form. A box left empty is not on the bill;
     * a reading that is left out stays for the next one.
     *
     * @param  array<string, mixed>  $p
     * @param  array{rent: ?int, less: int, charge: array<string, ?int>, repair: array<string, ?int>, free?: list<array{words: ?string, paisa: ?int}>}  $sums  paisa
     * @return list<array<string, mixed>>
     *
     * @throws RentException less_more, free_words
     */
    public static function filled(array $p, array $sums): array
    {
        $out = [];
        $rent = (int) ($sums['rent'] ?? 0);
        $less = (int) $sums['less'];
        $less > 0 && $less >= $rent && throw new RentException('less_more', [], 'less', 'rent_bills');

        if ($rent > 0) {
            // How it was worked out is only said when it is still that sum.
            $told = $p['rent'] !== null && $p['days'] < $p['of'] && $rent === $p['rent_part'];
            $out[] = array_filter(['kind' => 'rent', 'paisa' => $rent - $less, 'full' => $less > 0 || $told ? ($told ? $p['rent'] : $rent) : null, 'days' => $told ? $p['days'] : null, 'of' => $told ? $p['of'] : null], fn ($v) => $v !== null);
        }

        foreach ($p['lines'] as $line) {
            $sum = (int) ($sums['charge'][$line['key']] ?? 0);
            $sum > 0 && $out[] = array_filter(['paisa' => $sum] + array_diff_key($sum === $line['paisa'] ? $line : array_diff_key($line, ['days' => 1, 'of' => 1, 'full' => 1, 'fixed' => 1, 'vat' => 1]), ['need' => 1, 'note' => 1, 'key' => 1, 'way' => 1, 'meter' => 1, 'now' => 1]), fn ($v) => $v !== null);
        }
        foreach ($p['repairs'] as $r) {
            $sum = (int) ($sums['repair'][$r['id']] ?? 0);
            $sum > 0 && $out[] = ['kind' => 'repair', 'words' => $r['words'], 'paisa' => $sum, 'repair' => $r['id']];
        }
        foreach ((array) ($sums['free'] ?? []) as $f) {
            if ((int) ($f['paisa'] ?? 0) > 0) {
                filled($f['words'] ?? null) || throw new RentException('free_words', [], 'free_words', 'rent_bills');
                $out[] = ['kind' => 'free', 'words' => $f['words'], 'paisa' => (int) $f['paisa']];
            }
        }

        return $out;
    }

    /** First and last day of a tenant within a month, and how many of how many. @return array{0: string, 1: string, 2: int, 3: int} */
    public static function span(RentTenancy $tenancy, string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $last = $first->endOfMonth()->startOfDay();
        $from = max($first->toDateString(), $tenancy->from_on->toDateString());
        $until = min($last->toDateString(), $tenancy->until_on?->toDateString() ?? $last->toDateString());

        return [$from, $until, $until < $from ? 0 : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($until)) + 1, $first->daysInMonth];
    }

    /** Was he here on a day of the month? */
    public static function lives(RentTenancy $tenancy, string $month): bool
    {
        return self::span($tenancy, $month)[2] > 0;
    }

    /** The day in the books: today for this month, the last day of a month that is over, so that each month has its own rent. */
    public static function day(string $month): string
    {
        return min(RentSettings::today(), CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString());
    }

    private static function due(RentTenancy $tenancy, string $month, int $day): string
    {
        return max(sprintf('%s-%02d', $month, max(1, min(28, $day))), $tenancy->from_on->toDateString());
    }
}
