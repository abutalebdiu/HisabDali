<?php

namespace App\Modules\RentCharges\Support;

use App\Models\Business;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\MeterMath;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentCharges\Models\RentCharge;
use App\Modules\Stock\Support\Num;
use App\Modules\Tenants\Models\RentTenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M55.04 The charges of a month, read once for all units: what each tenant is
 * charged beside the rent. A reading of a sub-meter is charged once, on the
 * first bill after it: the units used since the reading before. In a unit
 * that is shared a sum is parted among those who live there. It only reads.
 * Added by hand (batch 34).
 */
final class ChargeBook
{
    /** @var Collection<string, Collection<int, RentCharge>> by unit */
    private Collection $charges;

    /** @var Collection<string, Collection<int, MeterReading>> by meter, the oldest first */
    private Collection $readings;

    /** @var Collection<string, Collection<int, RentTenancy>> by unit: who lives there in the month */
    private Collection $living;

    /** @var array<string, list<string>> reading => tenancies that have it on a bill */
    private array $billed = [];

    private string $from;

    private string $until;

    /** @param list<string>|null $units */
    public function __construct(public readonly Business $business, public readonly string $month, ?array $units = null)
    {
        $first = CarbonImmutable::parse($month.'-01');
        [$this->from, $this->until] = [$first->toDateString(), $first->endOfMonth()->toDateString()];
        $id = $business->getKey();
        $this->charges = RentCharge::query()->withoutGlobalScope('business')->where('business_id', $id)->when($units !== null, fn ($q) => $q->whereIn('unit_id', $units))->in($month)->with('meter')->get()
            ->sortBy(fn (RentCharge $c) => [array_search($c->kind, RentCharge::KINDS, true), $c->created_at?->getTimestamp()])->groupBy('unit_id');
        $all = $this->charges->flatten(1);
        $this->living = RentTenancy::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('unit_id', $this->charges->keys())->orderBy('id')->get()->groupBy('unit_id');
        $meters = $all->pluck('meter_id')->filter()->unique()->values();
        $this->readings = $meters->isEmpty() ? collect() : MeterReading::query()->withoutGlobalScope('business')->where('business_id', $id)->whereIn('meter_id', $meters)->where('entry_kind', MeterReading::READING)->orderBy('reading_on')->get()->groupBy('meter_id');

        if ($meters->isNotEmpty()) {
            RentBill::query()->withoutGlobalScope('business')->where('business_id', $id)->live()->whereNotNull('readings')->get(['id', 'tenancy_id', 'readings'])
                ->each(function (RentBill $b) {
                    foreach ((array) $b->readings as $reading) {
                        $this->billed[$reading][] = (string) $b->tenancy_id;
                    }
                });
        }
    }

    /** @return Collection<int, RentCharge> of a unit, in this month */
    public function of(string $unitId): Collection
    {
        return $this->charges[$unitId] ?? collect();
    }

    /**
     * What a tenant is charged for this month beside the rent. need says what
     * is missing before the bill can be made: sum (to be typed), reading,
     * price (the meter has none). Without a need and with paisa null there is
     * nothing to charge yet: note "first" (the first reading of a meter).
     *
     * @param  int  $days  days of the month he lives there
     * @param  int  $of  days of the month
     * @return list<array<string, mixed>> kind, words, paisa (null: not known), need, note, charge, way; and full, days, of, units, price, fixed, vat, from, until, reading, meter
     */
    public function lines(RentTenancy $tenancy, int $days, int $of): array
    {
        $out = [];

        foreach ($this->of((string) $tenancy->unit_id) as $c) {
            if ($c->way === RentCharge::SELF) {
                continue;
            }

            $line = ['kind' => $c->kind, 'words' => $c->content()['words'], 'paisa' => null, 'need' => null, 'note' => null, 'charge' => (string) $c->getKey(), 'way' => $c->way];

            if ($c->way === RentCharge::METER) {
                array_push($out, ...$this->metered($c, $tenancy, $line));

                continue;
            }
            if ($c->way === RentCharge::TYPED) {
                $out[] = ['need' => 'sum'] + $line;

                continue;
            }

            $full = (int) $c->content()['sum'];
            $sum = $this->share($c, $tenancy, $full, $this->from, $this->until, $of) ?? self::part($full, $days, $of);
            // Of a sum that is parted, "full" is what a whole month would be for him.
            $full = $sum === self::part($full, $days, $of) ? $full : (int) round($sum * $of / max(1, $days));
            $out[] = array_replace($line, ['full' => $full, 'days' => $days, 'of' => $of, 'paisa' => $sum]);
        }

        return $out;
    }

    /** Part of a month by days, in whole taka; the whole when he was there all the days. */
    public static function part(int $paisa, int $days, int $of): int
    {
        return $days >= $of ? $paisa : intdiv($paisa * $days + $of * 50, $of * 100) * 100;
    }

    /** @param array<string, mixed> $line @return list<array<string, mixed>> */
    private function metered(RentCharge $charge, RentTenancy $tenancy, array $line): array
    {
        $line['meter'] = $charge->meter_id;
        $rows = $this->readings[$charge->meter_id] ?? collect();
        $start = max($tenancy->from_on->toDateString(), $charge->from_month.'-01');
        $end = $tenancy->until_on?->addDay()->toDateString();
        $open = $rows->filter(function (MeterReading $r) use ($start, $end, $tenancy, $rows, $charge) {
            $day = $r->reading_on->toDateString();
            $on = $this->billed[(string) $r->getKey()] ?? [];
            // Who shared the unit and left between two readings pays for his days of the later one (share()).
            $within = $end === null || $day <= $end || ($tenancy->shared && $charge->split !== 'each' && $rows->contains(fn (MeterReading $x) => $x->reading_on->toDateString() < $tenancy->until_on->toDateString())
                && ! $rows->contains(fn (MeterReading $x) => $x->reading_on->toDateString() >= $tenancy->until_on->toDateString() && $x->reading_on->toDateString() < $day));

            return $r->units_used !== null && $day > $start && $within && ! in_array((string) $tenancy->getKey(), $on, true) && ($tenancy->shared || $on === []);
        });

        if ($open->isEmpty()) {
            // The very first reading only says where the meter stood; from the next one on there are units.
            $first = $rows->count() === 1 && $rows->first()->units_used === null && $rows->first()->reading_on->toDateString() >= $this->from;

            return [array_replace($line, $first ? ['note' => 'first'] : ['need' => 'reading'])];
        }

        return $open->map(function (MeterReading $r) use ($charge, $tenancy, $line, $rows) {
            $before = $rows->last(fn (MeterReading $x) => $x->reading_on->lt($r->reading_on));
            $meta = (array) $r->meta;
            $units = Num::parse((string) $r->units_used, Num::QTY);
            // The price of the day of the reading; one that was written later counts when there was none.
            $meta = isset($meta['unit_price']) ? $meta : ['unit_price' => $charge->meter?->unit_price, 'fixed_charge_paisa' => $charge->meter?->fixed_charge_paisa, 'vat_percent' => $charge->meter?->vat_percent];
            $price = $meta['unit_price'] === null ? null : (string) $meta['unit_price'];
            $parts = MeterMath::parts($units, $price, (int) ($meta['fixed_charge_paisa'] ?? 0), (string) ($meta['vat_percent'] ?? '0'));
            $known = ['units' => (string) $r->units_used, 'price' => $price, 'from' => $before?->reading_on->toDateString(), 'until' => $r->reading_on->toDateString(), 'was' => $r->previous_value === null ? null : (string) $r->previous_value, 'is' => (string) $r->reading_value, 'unit' => $charge->meter?->unit, 'reading' => (string) $r->getKey()];

            if ($parts === null) {
                return array_replace($line, $known, ['need' => 'price']);
            }

            // The units of a reading are those of the days after the one before it.
            $sum = $this->share($charge, $tenancy, $parts['total'], $before === null ? $known['until'] : $before->reading_on->addDay()->toDateString(), $known['until']) ?? $parts['total'];

            return array_replace($line, $known, ['fixed' => $parts['fixed'], 'vat' => $parts['vat'], 'full' => $parts['total'], 'paisa' => $sum]);
        })->values()->all();
    }

    /**
     * The part of one tenant of a sum of the unit; null when nothing is parted. Each day is parted among those who lived there
     * on it, so somebody who stays pays no less because another one left and a third came within the time.
     *
     * @param  ?int  $of  days of the month when the sum is for a month: days on which nobody lived there are charged to nobody
     */
    private function share(RentCharge $charge, RentTenancy $tenancy, int $paisa, string $from, string $until, ?int $of = null): ?int
    {
        $here = ($this->living[(string) $tenancy->unit_id] ?? collect())->map(fn (RentTenancy $t) => [(string) $t->getKey(), $t->from_on->toDateString(), $t->until_on?->toDateString() ?? '9999-12-31', $charge->split === 'people' ? max(1, (int) $t->people) : 1])
            ->filter(fn (array $t) => $t[1] <= $until && $t[2] >= $from)->values()->all();

        if ($charge->split === 'each' || ! $tenancy->shared || count($here) < 2) {
            return null;
        }

        $parts = array_fill_keys(array_column($here, 0), 0.0);

        for ($d = CarbonImmutable::parse($from); ($day = $d->toDateString()) <= $until; $d = $d->addDay()) {
            $in = array_filter($here, fn (array $t) => $t[1] <= $day && $t[2] >= $day);
            $all = array_sum(array_column($in, 3));

            foreach ($in as $t) {
                $parts[$t[0]] += $t[3] / $all;
            }
        }

        // Each day adds up to one.
        $days = array_sum($parts);
        $paisa = $of === null ? $paisa : self::part($paisa, (int) round($days), $of);
        $shares = array_map(fn (float $p) => (int) floor($paisa * $p / $days + 0.0001), $parts);
        $rest = $paisa - array_sum($shares);

        // The odd paisa go to the first ones, always the same, so the parts make the whole.
        foreach (array_keys($shares) as $key) {
            if ($rest-- > 0) {
                $shares[$key]++;
            }
        }

        return $shares[(string) $tenancy->getKey()] ?? 0;
    }
}
