<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * M81.01 What can be booked, as the public pages and the providers read it: only what is switched on
 * and can have a price (all but quoted services need an active option). Added by
 * hand (batch 22).
 */
final class Catalog
{
    /** The kinds that are on, in the admin's order. @return Collection<int, ServiceCategory> */
    public static function categories(): Collection
    {
        return ServiceCategory::query()->where('is_active', true)->orderBy('position')->orderBy('name_en')->get();
    }

    public static function category(string $slug): ?ServiceCategory
    {
        return ServiceCategory::query()->where('is_active', true)->where('slug', $slug)->first();
    }

    /** Open services with their kind and their active options; the words are looked for in both names and in the names of the kind. @return Collection<int, ServiceItem> */
    public static function items(?ServiceCategory $of = null, ?string $words = null): Collection
    {
        $query = self::open()->when($of !== null, fn (Builder $q) => $q->where('service_items.service_category_id', $of->getKey()));

        foreach (array_slice(preg_split('/\s+/u', trim((string) $words)) ?: [], 0, 6) as $word) {
            if ($word !== '') {
                $query->where(fn (Builder $q) => $q->where(fn (Builder $i) => $i->search($word))->orWhereHas('category', fn (Builder $c) => $c->search($word)));
            }
        }

        return $query->join('service_categories as sc', 'sc.id', '=', 'service_items.service_category_id')->select('service_items.*')
            ->orderBy('sc.position')->orderBy('sc.name_en')->orderBy('service_items.position')->orderBy('service_items.name_en')->get();
    }

    /** One open service, with its kind and its active options. */
    public static function find(string $slug): ?ServiceItem
    {
        return self::open()->where('service_items.slug', $slug)->first();
    }

    /** Days of warranty on the work: the service's own, else its kind's, else the setting. */
    public static function warranty(ServiceItem $item): int
    {
        return (int) ($item->warranty_days ?? $item->category?->warranty_days ?? ServiceSettings::get('warranty_days'));
    }

    /** @return Builder<ServiceItem> */
    private static function open(): Builder
    {
        return ServiceItem::query()->open()->where(fn (Builder $q) => $q->where('service_items.price_type', ServiceItem::VISIT_QUOTE)->orWhereHas('options', fn (Builder $o) => $o->where('service_options.is_active', true)))
            ->with(['category', 'options' => fn (Relation $q) => $q->where('is_active', true)]);
    }
}
