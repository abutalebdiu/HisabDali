<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\PriceLimits;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Models\ServicePrice;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\ServiceRatings\Support\Ratings;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.02, M81.05 What providers do and at which price: quotes and lists for
 * buyers, and the only place that writes service_offers, service_prices and
 * service_rates. A changed price counts for new bookings only, because a
 * booking keeps its own copy. Added by hand (batch 22).
 */
final class Offers
{
    public const SORTS = ['near', 'price', 'rating'];

    // ---------------------------------------------------------- for buyers

    /**
     * What this provider asks: null = it does not do this, or has no price for the option.
     * fixed and hourly: the unit price times the quantity (hours); no option = the lowest of its prices.
     * visit_quote: only the charge for coming and looking (0 = it comes for nothing), whatever the quantity.
     *
     * @return array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int}|null
     */
    public static function quote(Provider $p, ServiceItem $item, ?ServiceOption $option, int $quantity): ?array
    {
        $offer = ServiceOffer::query()->where('service_provider_id', $p->getKey())->where('service_item_id', $item->getKey())->open()->with('prices')->first();

        return $offer === null ? null : self::price($p, $offer, $item, $option, $quantity);
    }

    /**
     * M81.05 The providers a buyer can pick from. The buyer picks, HisabDali only sorts.
     *
     * @return Collection<int, ProviderCard>
     */
    public static function cards(ServiceItem $item, string $district, ?string $upazila = null, ?ServiceOption $option = null, int $quantity = 1, ?string $day = null, ?string $slot = null, string $sort = 'near'): Collection
    {
        $upazila = $upazila === '' ? null : $upazila;

        if (! $item->is_active || ! Areas::isOpen($district, $upazila, $item)) {
            return collect();
        }

        $offers = ServiceOffer::query()->where('service_item_id', $item->getKey())->open()
            ->whereHas('provider', fn (Builder $q) => self::worksIn($q->bookable(), $district, $upazila))
            ->with(['prices', 'provider.areas'])->get();
        $rows = [];

        foreach ($offers as $offer) {
            $offer->setRelation('item', $item);

            if (($price = self::price($offer->provider, $offer, $item, $option, $quantity)) !== null) {
                $rows[] = [$offer, $price];
            }
        }

        $providers = array_map(fn (array $r) => $r[0]->provider, $rows);
        $look = Availability::look($providers, $day, $slot);
        $rows = array_values(array_filter($rows, fn (array $r) => $look[(string) $r[0]->service_provider_id]['free']));
        $marks = ProviderChecks::marksOf(array_map(fn (array $r) => $r[0]->provider, $rows), (string) $item->service_category_id);

        $cards = collect($rows)->map(fn (array $r) => new ProviderCard(
            provider: $r[0]->provider, offer: $r[0], unit: $r[1]['unit_paisa'], visit: $r[1]['visit_paisa'], estimate: $r[1]['estimate_paisa'],
            verified: ($m = $marks[(string) $r[0]->service_provider_id])['identity'] && $m['skill'], near: self::near($r[0]->provider, $district, $upazila), next: $look[(string) $r[0]->service_provider_id]['next'],
            from: $option === null && ! $item->isQuoted() && $r[0]->prices->count() > 1, option: $option, quantity: $quantity, day: $day, slot: $slot, policeOn: $m['police_on'],
        ));

        return self::sorted($cards, $sort)->take((int) ProviderRules::get('cards_max'))->values();
    }

    /**
     * The lowest price of the bookable providers for each service ("from ৳..."); 0 = somebody comes and looks for nothing.
     * A service nobody offers is not in the answer.
     *
     * @param  list<string>  $itemIds
     * @return array<string, int> service id => paisa
     */
    public static function from(array $itemIds, ?string $district = null): array
    {
        if ($itemIds === []) {
            return [];
        }

        $providers = Provider::query()->bookable()->when($district !== null, fn (Builder $q) => self::worksIn($q, (string) $district, null))->select('service_providers.id');

        return DB::table('service_offers as o')->join('service_items as i', 'i.id', '=', 'o.service_item_id')->join('service_providers as p', 'p.id', '=', 'o.service_provider_id')
            ->leftJoin('service_prices as pr', 'pr.service_offer_id', '=', 'o.id')
            ->leftJoin('service_options as op', fn ($j) => $j->on('op.id', '=', 'pr.service_option_id')->where('op.is_active', true))
            ->whereIn('o.service_item_id', $itemIds)->where('o.is_on', true)->whereIn('o.service_provider_id', $providers)->tap(fn ($q) => ProviderGate::offers($q, 'o'))->groupBy('o.service_item_id')
            ->selectRaw("o.service_item_id as id, min(case when i.price_type = 'visit_quote' then coalesce(o.visit_paisa, p.visit_paisa) when op.id is not null then pr.price_paisa end) as least")
            ->get()->whereNotNull('least')->mapWithKeys(fn ($r) => [(string) $r->id => (int) $r->least])->all();
    }

    /** What stands on the provider's own page: every open service with a price, in the order of the catalogue. offer->item has its active options. $all: also kinds that wait for their check, for the provider and the admin. @return Collection<int, ServiceOffer> */
    public static function shown(Provider $p, bool $all = false): Collection
    {
        $offers = ServiceOffer::query()->where('service_provider_id', $p->getKey())->when($all, fn (Builder $q) => $q->where('is_on', true), fn (Builder $q) => $q->open())->with('prices')->get()->keyBy(fn (ServiceOffer $o) => (string) $o->service_item_id);

        return $offers->isEmpty() ? collect() : Catalog::items()->filter(fn (ServiceItem $i) => $offers->has((string) $i->getKey()))
            ->map(fn (ServiceItem $i) => $offers[(string) $i->getKey()]->setRelation('item', $i))
            ->filter(fn (ServiceOffer $o) => self::price($p, $o, $o->item, null, 1) !== null)->values();
    }

    // ------------------------------------------------------ for the provider

    /**
     * What is wrong with these rows, in words, by the name of the field on the form.
     *
     * @param  Collection<int, ServiceItem>  $items  the open services
     * @param  array<string, array{on: bool, visit_paisa: ?int, note: ?string, prices: array<string, int>}>  $rows  by service id
     * @return array<string, string>
     */
    public static function check(Provider $p, Collection $items, array $rows): array
    {
        $errors = [];

        foreach ($items as $item) {
            $id = (string) $item->getKey();
            $row = $rows[$id] ?? null;

            if ($row === null) {
                continue;
            }

            if ($item->isQuoted()) {
                $visit = $row['visit_paisa'] ?? $p->visit_paisa;

                if ($row['on'] && $visit === null) {
                    $errors['offers.'.$id.'.visit'] = __('service_providers.errors.visit_needed');
                } elseif ($visit !== null && ($row['on'] || $row['visit_paisa'] !== null) && ($why = PriceLimits::refuse($item, null, $visit, true)) !== null) {
                    $errors['offers.'.$id.'.visit'] = $why;
                }

                continue;
            }

            if ($row['on'] && $row['prices'] === []) {
                $errors['offers.'.$id.'.on'] = __('service_providers.errors.price_needed');
            }

            foreach ($item->options as $option) {
                $paisa = $row['prices'][(string) $option->getKey()] ?? null;

                if ($paisa !== null && ($why = PriceLimits::refuse($item, $option, $paisa)) !== null) {
                    $errors['prices.'.$option->getKey()] = $why;
                }
            }
        }

        return $errors;
    }

    /**
     * Many services in one go. A price left empty goes away; a service that is not ticked keeps its prices for later, but buyers do not see it.
     *
     * @param  Collection<int, ServiceItem>  $items  with options
     * @param  array<string, array{on: bool, visit_paisa: ?int, note: ?string, prices: array<string, int>}>  $rows  by service id; services left out stay as they are
     * @return int how many things changed
     */
    public static function save(Provider $provider, Collection $items, array $rows): int
    {
        return DB::transaction(function () use ($provider, $items, $rows) {
            $p = Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();
            $have = ServiceOffer::query()->where('service_provider_id', $p->getKey())->with('prices')->get()->keyBy(fn (ServiceOffer $o) => (string) $o->service_item_id);
            $show = fn (?int $paisa) => $paisa === null ? null : Money::toTaka($paisa);
            $before = $have->where('is_on', true)->keys()->all();
            $changes = [];

            foreach ($items as $item) {
                $row = $rows[(string) $item->getKey()] ?? null;
                $offer = $have->get((string) $item->getKey());

                if ($row === null || ($offer === null && ! $row['on'] && $row['prices'] === [] && $row['visit_paisa'] === null)) {
                    continue;
                }

                $name = $item->label('bn');
                $new = ['is_on' => $row['on'], 'visit_paisa' => $item->isQuoted() ? $row['visit_paisa'] : null, 'note' => $row['note']];

                if (($offer?->is_on ?? false) !== $new['is_on']) {
                    $changes[$name] = [$offer?->is_on ?? false, $new['is_on']];
                }
                if ($offer?->visit_paisa !== $new['visit_paisa']) {
                    $changes[$name.' (visit)'] = [$show($offer?->visit_paisa), $show($new['visit_paisa'])];
                }
                if (($offer?->note) !== $new['note']) {
                    $changes[$name.' (note)'] = [$offer?->note, $new['note']];
                }

                $old = $offer?->prices->keyBy(fn (ServicePrice $r) => (string) $r->service_option_id) ?? collect();
                $offer ??= (new ServiceOffer)->forceFill(['service_provider_id' => $p->getKey(), 'service_item_id' => $item->getKey()]);
                $offer->forceFill($new)->save();

                foreach ($item->options as $option) {
                    $was = $old->get((string) $option->getKey());
                    $is = $item->isQuoted() ? null : ($row['prices'][(string) $option->getKey()] ?? null);

                    if ($was?->price_paisa === $is) {
                        continue;
                    }

                    $changes[$name.' · '.$option->label('bn')] = [$show($was?->price_paisa), $show($is)];
                    $is === null ? $was->delete() : ($was ?? (new ServicePrice)->forceFill(['service_offer_id' => $offer->getKey(), 'service_option_id' => $option->getKey()]))->forceFill(['price_paisa' => $is])->save();
                }
            }

            if ($changes !== []) {
                self::newKinds($p, $before, $rows);
                Audit::record('commerce.service_provider.prices', $p, summary: __('service_providers.audit.prices', ['number' => $p->number, 'count' => Display::number(count($changes))], 'bn'), changes: $changes, business: (string) $p->business_id);
            }

            return count($changes);
        });
    }

    /**
     * The whole list of labour and parts, as it should stand afterwards.
     *
     * @param  list<array{id: ?string, kind: string, name: string, unit: ?string, price_paisa: int, category_id: ?string}>  $rows
     */
    public static function saveRates(Provider $provider, array $rows): int
    {
        return DB::transaction(function () use ($provider, $rows) {
            $p = Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();
            $have = ServiceRate::query()->where('service_provider_id', $p->getKey())->get()->keyBy(fn (ServiceRate $r) => (string) $r->getKey());
            $line = fn (ServiceRate $r) => trim(Money::toTaka((int) $r->price_paisa).' '.$r->unit);
            $changes = [];
            $kept = [];

            foreach (array_values($rows) as $i => $row) {
                $rate = $have->get((string) $row['id']) ?? (new ServiceRate)->forceFill(['service_provider_id' => $p->getKey()]);
                $before = $rate->exists ? [$rate->name, $line($rate)] : null;
                $rate->forceFill(['kind' => $row['kind'], 'name' => $row['name'], 'unit' => $row['unit'], 'price_paisa' => $row['price_paisa'], 'service_category_id' => $row['category_id'], 'position' => $i])->save();
                $kept[] = (string) $rate->getKey();

                if ($before === null || $before !== [$rate->name, $line($rate)]) {
                    $changes[$rate->name] = [$before === null ? null : implode(' ', $before), $line($rate)];
                }
            }

            foreach ($have->except($kept) as $gone) {
                $changes[$gone->name] = [$line($gone), null];
                $gone->delete();
            }

            if ($changes !== []) {
                Audit::record('commerce.service_provider.rates', $p, summary: __('service_providers.audit.rates', ['number' => $p->number, 'count' => Display::number(count($changes))], 'bn'), changes: $changes, business: (string) $p->business_id);
            }

            return count($changes);
        });
    }

    // -------------------------------------------------------------- inside

    /** M81.10 (batch 23): one that works already offers something new: an admin hears of it when a kind of it waits for its check. @param list<string> $before services that were on before @param array<string, array{on: bool}> $rows */
    private static function newKinds(Provider $p, array $before, array $rows): void
    {
        $new = array_diff(array_keys(array_filter($rows, fn (array $r) => $r['on'])), $before);

        if ($new !== [] && $p->isActive() && ProviderChecks::kinds($p)->contains(fn (array $k) => $k['closed'] === 'waiting')) {
            DB::afterCommit(fn () => ProviderNotices::toCheck($p));
        }
    }

    /** @return array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int}|null */
    private static function price(Provider $p, ServiceOffer $offer, ServiceItem $item, ?ServiceOption $option, int $quantity): ?array
    {
        if (! $offer->is_on || ($option !== null && ((string) $option->service_item_id !== (string) $item->getKey() || ! $option->is_active))) {
            return null;
        }

        if ($item->isQuoted()) {
            $visit = $offer->visit_paisa ?? $p->visit_paisa;

            return $visit === null ? null : ['unit_paisa' => null, 'visit_paisa' => $visit, 'estimate_paisa' => $visit];
        }

        // Only options that are on: one that was switched off keeps its price for later.
        $on = $option === null ? ($item->relationLoaded('options') ? $item->options : $item->options()->get())->where('is_active', true)->modelKeys() : [$option->getKey()];
        $unit = $offer->prices->whereIn('service_option_id', $on)->min('price_paisa');

        return $unit === null ? null : ['unit_paisa' => (int) $unit, 'visit_paisa' => null, 'estimate_paisa' => (int) $unit * max(1, $quantity)];
    }

    private static function worksIn(Builder $query, string $district, ?string $upazila): Builder
    {
        return $query->whereHas('areas', fn (Builder $q) => $q->where('district', $district)
            ->when($upazila !== null, fn (Builder $w) => $w->where(fn (Builder $u) => $u->whereNull('upazila')->orWhereIn('upazila', Upazilas::spellings($district, $upazila)))));
    }

    private static function near(Provider $p, string $district, ?string $upazila): int
    {
        return $p->district !== $district ? 2 : ($upazila !== null && Upazilas::current($district, $p->upazila) === Upazilas::current($district, $upazila) ? 0 : 1);
    }

    /** near: nearest, then cheapest; price: cheapest, then nearest; rating: best rated (those without stars after them), then as near. @param Collection<int, ProviderCard> $cards @return Collection<int, ProviderCard> */
    private static function sorted(Collection $cards, string $sort): Collection
    {
        $cost = fn (ProviderCard $c) => $c->estimate ?? PHP_INT_MAX;
        // Too few ratings are no stars, here as on the card (M81.12).
        $stars = fn (ProviderCard $c) => ($avg = Ratings::of($c->provider)['avg']) === null ? 1.0 : -1 * $avg;

        return $cards->sort(fn (ProviderCard $a, ProviderCard $b) => match ($sort) {
            'price' => [$cost($a), $a->near, $a->provider->number] <=> [$cost($b), $b->near, $b->provider->number],
            'rating' => [$stars($a), $a->near, $cost($a), $a->provider->number] <=> [$stars($b), $b->near, $cost($b), $b->provider->number],
            default => [$a->near, $cost($a), $a->provider->number] <=> [$b->near, $cost($b), $b->provider->number],
        })->values();
    }
}
