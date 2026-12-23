<?php

namespace App\Modules\LaundryPrices\Support;

use App\Models\Business;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryPrice;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M43.02 The only writer of laundry_prices, and what something costs: one
 * garment with one kind of work, a kilo, and being ready soon. An order
 * keeps the price it was written with. Added by hand (batch 27).
 */
final class Prices
{
    /** Price in paisa, or null where it is not offered. For work by the kilo the garment does not matter. */
    public static function of(Business $business, ?string $garmentId, string $workId): ?int
    {
        $work = Str::isUuid($workId) ? LaundryWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($workId) : null;

        if ($work === null || (! $work->byKilo() && ! Str::isUuid($garmentId))) {
            return null;
        }

        return self::table($business)[(string) $work->getKey()][$work->byKilo() ? '' : (string) $garmentId] ?? null;
    }

    /** All prices in use: work id => garment id ('' = a kilo) => paisa. @return array<string, array<string, int>> */
    public static function table(Business $business): array
    {
        $out = [];

        foreach (LaundryPrice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->get(['work_id', 'garment_id', 'price_paisa']) as $row) {
            $out[(string) $row->work_id][(string) $row->garment_id] = (int) $row->price_paisa;
        }

        return $out;
    }

    /**
     * The charge for being ready within $hours, or null where no rule of the business fits. Where several fit the
     * highest charge counts: ready in 5 hours also fits "within 24 hours".
     *
     * @return array{paisa: int, name: string, rule_id: string}|null
     */
    public static function express(Business $business, int $basePaisa, int $hours): ?array
    {
        $fits = collect(self::rules($business))->filter(fn (array $r) => $hours <= $r['hours'])
            ->map(fn (array $r) => ['paisa' => self::charge($r, $basePaisa), 'name' => self::ruleName($r), 'rule_id' => $r['id'], 'hours' => $r['hours']])
            ->sortBy([['paisa', 'desc'], ['hours', 'asc']])->first();

        return $fits === null ? null : array_diff_key($fits, ['hours' => 0]);
    }

    /** Rules of the business, the soonest first. @return list<array{id: string, hours: int, type: string, value: int}> */
    public static function rules(Business $business): array
    {
        return collect((array) LaundrySettings::of($business)['express_rules'])->sortBy('hours')->values()->all();
    }

    /** @param array{hours: int, type: string, value: int} $rule */
    public static function charge(array $rule, int $basePaisa): int
    {
        return $rule['type'] === 'percent' ? Num::mulDiv($basePaisa, (int) $rule['value'], 10000) : (int) $rule['value'];
    }

    /** "২৪ ঘণ্টার মধ্যে" */
    public static function ruleName(array $rule): string
    {
        return (string) __('laundry_prices.express.within', ['n' => Display::number($rule['hours'])]);
    }

    /**
     * The whole page of prices: work id => garment id ('' = a kilo) => paisa, null = not offered. Pairs that are not
     * given stay as they are. Returns how many changed.
     *
     * @param  array<string, array<string, int|null>>  $prices
     */
    public static function save(Business $business, array $prices): int
    {
        return DB::transaction(function () use ($business, $prices) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $works = LaundryWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn ($w) => (string) $w->getKey());
            $garments = LaundryGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn ($g) => (string) $g->getKey());
            $have = LaundryPrice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->get()->keyBy(fn ($p) => $p->work_id.':'.$p->garment_id);
            $changes = [];

            foreach ($prices as $workId => $row) {
                $work = $works->get((string) $workId);

                foreach ($work === null ? [] : $row as $garmentId => $paisa) {
                    $garment = $garments->get((string) $garmentId);

                    if ($work->byKilo() ? (string) $garmentId !== '' : $garment === null) {
                        continue;
                    }

                    $price = $have->get($workId.':'.$garmentId);
                    $old = $price?->active ? $price->price_paisa : null;

                    if ($old === $paisa) {
                        continue;
                    }

                    $price ??= (new LaundryPrice)->forceFill(['business_id' => $business->getKey(), 'work_id' => $work->getKey(), 'garment_id' => $garment?->getKey()]);
                    $price->forceFill($paisa === null ? ['active' => false] : ['active' => true, 'price_paisa' => $paisa])->save();
                    $changes[($garment?->name_bn ?? __('laundry_prices.a_kilo', [], 'bn')).', '.$work->name_bn] = [$old, $paisa];
                }
            }

            if ($changes !== []) {
                Audit::record('service.laundry.price.updated', $business, summary: __('laundry_prices.audit.prices', ['count' => count($changes)], 'bn'), changes: $changes, business: $business);
            }

            return count($changes);
        });
    }

    /** What the price list shows: garments in use with a price somewhere, kinds of work in use, prices. @return array{garments: Collection, works: Collection, kilos: Collection, prices: array<string, array<string, int>>} */
    public static function sheet(Business $business): array
    {
        $prices = self::table($business);
        [$kilos, $works] = Catalog::works($business)->partition(fn (LaundryWork $w) => $w->byKilo());

        return [
            'garments' => Catalog::garments($business)->filter(fn (LaundryGarment $g) => $works->contains(fn (LaundryWork $w) => isset($prices[(string) $w->getKey()][(string) $g->getKey()])))->values(),
            'works' => $works->filter(fn (LaundryWork $w) => ($prices[(string) $w->getKey()] ?? []) !== [])->values(),
            'kilos' => $kilos->filter(fn (LaundryWork $w) => isset($prices[(string) $w->getKey()]['']))->values(),
            'prices' => $prices,
        ];
    }
}
