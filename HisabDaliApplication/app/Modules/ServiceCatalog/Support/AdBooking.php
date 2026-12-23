<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Models\Business;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Builder;

/**
 * M81, M80 "Book" on an ad of a service whose poster is a provider HisabDali
 * let in (Plan 08): the ad stays an ad, the booking happens on the provider's
 * page. Only for ads of kinds that run as services too, and only where the
 * provider offers one of them now. Added by hand (batch 22).
 */
final class AdBooking
{
    /** Ad category (or the one above it) => kinds of service. */
    private const KINDS = [
        'repair' => ['ac', 'appliance', 'tv', 'mobile-computer', 'home-repair'],
        'electric_plumbing' => ['electric', 'plumbing'],
        'cleaning' => ['cleaning'],
        'moving' => ['shifting'],
        'services' => null,
    ];

    /** @return array{provider: Provider, kind: ServiceCategory}|null */
    public static function of(Ad $ad): ?array
    {
        $category = $ad->category;

        if ($category?->kind !== 'service' || ! array_key_exists((string) $category->key, self::KINDS) || ! ServiceSettings::get('open')) {
            return null;
        }

        $slugs = self::KINDS[(string) $category->key];
        $provider = Provider::query()->bookable()
            ->whereIn('business_id', $ad->business_id !== null ? [$ad->business_id] : Business::query()->where('owner_id', $ad->user_id)->select('id'))
            ->whereHas('offers', fn (Builder $q) => $q->where('is_on', true)->whereHas('item', fn (Builder $i) => $i->open()->when($slugs !== null, fn (Builder $w) => $w->whereHas('category', fn (Builder $c) => $c->whereIn('slug', $slugs)))))
            ->orderBy('number')->first();

        if ($provider === null) {
            return null;
        }

        // The kind of which it does the most.
        $kind = ServiceCategory::query()->where('is_active', true)->when($slugs !== null, fn (Builder $q) => $q->whereIn('slug', $slugs))
            ->withCount(['items as offered' => fn (Builder $q) => $q->where('is_active', true)->whereHas('offers', fn (Builder $o) => $o->where('is_on', true)->where('service_provider_id', $provider->getKey()))])
            ->orderByDesc('offered')->orderBy('position')->first();

        return $kind === null ? null : ['provider' => $provider, 'kind' => $kind];
    }
}
