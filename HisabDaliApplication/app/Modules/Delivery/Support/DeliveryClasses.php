<?php

namespace App\Modules\Delivery\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Modules\Delivery\Models\DeliveryClass;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Models\SellerOrderLine;
use App\Modules\SellerOrders\Support\ParcelWeight;
use App\Modules\SellerOrders\Support\SellerOrderException;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * M19.01 Which goods may go which way. Every shop category is of one kind
 * (delivery_classes); a kind says for the seller's own man, a courier and
 * somebody else: everywhere (yes), only in the seller's own district (near)
 * or not at all (no); whether it may be fetched; and what is never sent
 * together with it. DeliveryOptions asks before an order is made,
 * mustAllow() again when the goods are handed over. Added by hand (batch 14).
 */
final class DeliveryClasses
{
    public const NORMAL = 'normal';

    private const CACHE = 'delivery.classes';

    /**
     * Why goods cannot be sent to the buyer (lang seller_order.no_delivery.*):
     * class = this kind is not sent at all, class_far = only inside the
     * seller's district, class_together = no way or no order for all of them
     * at once; null when some way works.
     *
     * @param  iterable<OnlineListing>  $listings
     * @param  bool|null  $near  buyer and seller in one district; null = not known yet
     */
    public static function whyNotSent(iterable $listings, ?bool $near): ?string
    {
        $classes = self::ofListings($listings);

        foreach ($classes as $class) {
            if (self::waysOf([$class], true) === []) {
                return 'class';
            }

            if ($near === false && self::waysOf([$class], false) === []) {
                return 'class_far';
            }
        }

        return self::mixes($classes) || self::waysOf($classes, $near !== false) === [] ? 'class_together' : null;
    }

    /** May all of these be fetched from the shop? @param iterable<OnlineListing> $listings */
    public static function mayFetch(iterable $listings): bool
    {
        return array_filter(self::ofListings($listings), fn (array $c) => ! $c['pickup']) === [];
    }

    /**
     * Who may carry this order now, for the form at handing over.
     *
     * @return list<string> of SellerOrder::TYPED_CARRIERS; whether an agent may is allowsAgent()
     */
    public static function carriers(SellerOrder $order): array
    {
        $classes = self::ofOrder($order);
        $ways = self::waysOf($classes, self::isNear($order));
        $max = self::courierKg($classes);

        return $max !== null && in_array('courier', $ways, true) && self::kg($order) > $max * 1000 ? array_values(array_diff($ways, ['courier'])) : $ways;
    }

    /** M19.06 May these goods go with a delivery agent? Which agents there are is App\Modules\Agents. */
    public static function allowsAgent(SellerOrder $order): bool
    {
        return in_array('agent', self::waysOf(self::ofOrder($order), self::isNear($order), true), true);
    }

    /** @throws SellerOrderException class_carrier or class_weight */
    public static function mustAllow(SellerOrder $order, string $carrierKind): void
    {
        if ($carrierKind === 'agent' ? self::allowsAgent($order) : in_array($carrierKind, self::carriers($order), true)) {
            return;
        }

        $classes = self::ofOrder($order);
        $near = self::isNear($order);
        $bad = array_filter($classes, fn (array $c) => ! in_array($carrierKind, self::waysOf([$c], $near, true), true));

        if ($bad === []) {
            throw new SellerOrderException('class_weight', ['max' => Display::number((int) self::courierKg($classes))], 'carrier_kind');
        }

        throw new SellerOrderException('class_carrier', [
            'class' => implode(', ', array_map(fn (array $c) => app()->getLocale() === 'en' ? $c['en'] : $c['bn'], $bad)),
            'carrier' => (string) __('seller_order.carriers.'.$carrierKind),
        ], 'carrier_kind');
    }

    /** The kinds of goods in this order and its known weight, for the courier companies (M19.04, batch 17). @return array{kinds: list<string>, milli_kg: int} */
    public static function facts(SellerOrder $order): array
    {
        return ['kinds' => array_keys(self::ofOrder($order)), 'milli_kg' => self::kg($order)];
    }

    // ------------------------------------------------------- the admin's page

    /** @param array<string, mixed> $data validated form fields */
    public static function save(?DeliveryClass $class, array $data): DeliveryClass
    {
        return DB::transaction(function () use ($class, $data) {
            $new = $class === null;
            $class ??= new DeliveryClass;
            $key = $new ? (string) $data['key'] : (string) $class->key;
            $data['apart'] = array_values(array_diff((array) ($data['apart'] ?? []), [$key]));
            $class->fill($data)->save();
            $changes = $new ? [] : Audit::diff($class);

            // Kept apart is mutual: the other side of the pair follows.
            foreach (DeliveryClass::query()->whereKeyNot($class->getKey())->get() as $other) {
                $list = array_values(array_diff((array) $other->apart, [$key]));
                $list = in_array($other->key, (array) $class->apart, true) ? [...$list, $key] : $list;

                if ($list !== array_values((array) $other->apart)) {
                    $other->forceFill(['apart' => $list])->save();
                }
            }

            Audit::record('admin.delivery.class_'.($new ? 'created' : 'updated'), $class,
                summary: __('delivery_classes.audit.saved', ['name' => $class->name_bn], 'bn'), changes: $changes, business: false);
            self::forget();

            return $class;
        });
    }

    /** Every kind's name in the page's language, by key or by id. @return array<string, string> */
    public static function names(string $by = 'key'): array
    {
        return DeliveryClass::query()->orderBy('sort')->orderBy('name_bn')->pluck(app()->getLocale() === 'en' ? 'name_en' : 'name_bn', $by)->all();
    }

    /** False for "normal", which every category without a kind uses. */
    public static function delete(DeliveryClass $class): bool
    {
        if ($class->key === self::NORMAL) {
            return false;
        }

        return DB::transaction(function () use ($class) {
            foreach (DeliveryClass::query()->whereKeyNot($class->getKey())->get() as $other) {
                if (in_array($class->key, (array) $other->apart, true)) {
                    $other->forceFill(['apart' => array_values(array_diff((array) $other->apart, [$class->key]))])->save();
                }
            }

            Audit::record('admin.delivery.class_deleted', $class,
                summary: __('delivery_classes.audit.deleted', ['name' => $class->name_bn], 'bn'), business: false);
            $class->delete();
            self::forget();

            return true;
        });
    }

    /** @param array<string, ?string> $choice category id => class id, or null = as its parent, else normal */
    public static function setCategories(array $choice): void
    {
        DB::transaction(function () use ($choice) {
            $before = DB::table('delivery_class_categories')->pluck('delivery_class_id', 'category_id')->all();
            $changes = [];

            foreach ($choice as $categoryId => $classId) {
                $was = $before[$categoryId] ?? null;

                if ((string) $was === (string) $classId) {
                    continue;
                }

                $classId === null ? DB::table('delivery_class_categories')->where('category_id', $categoryId)->delete()
                    : DB::table('delivery_class_categories')->updateOrInsert(['category_id' => $categoryId], ['delivery_class_id' => $classId]);
                $changes[$categoryId] = [$was, $classId];
            }

            if ($changes === []) {
                return;
            }

            $names = DeliveryClass::query()->pluck('key', 'id');
            $keys = ProductCategory::query()->whereKey(array_keys($changes))->pluck('key', 'id');
            Audit::record('admin.delivery.categories_updated', null, summary: __('delivery_classes.audit.categories', [], 'bn'),
                changes: collect($changes)->mapWithKeys(fn (array $c, string $id) => [$keys[$id] ?? $id => [$names[$c[0]] ?? null, $names[$c[1]] ?? null]])->all(), business: false);
            self::forget();
        });
    }

    public static function forget(): void
    {
        DB::afterCommit(fn () => Cache::memo()->forget(self::CACHE));
    }

    // -------------------------------------------------------------- inside

    /** @return array{classes: array<string, array<string, mixed>>, categories: array<string, string>} classes by key; category id => class key */
    private static function all(): array
    {
        $kept = Cache::memo()->get(self::CACHE);

        if (is_array($kept)) {
            return $kept;
        }

        $classes = DeliveryClass::query()->get();
        $keys = $classes->pluck('key', 'id');
        $all = [
            'classes' => $classes->mapWithKeys(fn (DeliveryClass $c) => [$c->key => [
                'key' => $c->key, 'bn' => $c->name_bn, 'en' => $c->name_en, 'own' => $c->own, 'courier' => $c->courier, 'other' => $c->other, 'agent' => $c->agent ?? $c->other,
                'pickup' => (bool) $c->pickup, 'kg' => $c->courier_max_kg, 'apart' => array_values((array) $c->apart),
            ]])->all(),
            'categories' => DB::table('delivery_class_categories')->pluck('delivery_class_id', 'category_id')->map(fn ($id) => (string) $keys[$id])->all(),
        ];
        Cache::memo()->put(self::CACHE, $all, 60);

        return $all;
    }

    /** @param iterable<OnlineListing> $listings @return array<string, array<string, mixed>> by key */
    private static function ofListings(iterable $listings): array
    {
        $all = self::all();
        $out = [];

        foreach ($listings as $listing) {
            $id = (string) $listing->category_id;
            $key = $all['categories'][$id] ?? ($id === '' || $all['categories'] === [] ? null : $all['categories'][(string) $listing->category?->parent_id] ?? null) ?? self::NORMAL;
            $out[$key] = $all['classes'][$key] ?? ['key' => self::NORMAL, 'bn' => '', 'en' => '', 'own' => 'yes', 'courier' => 'yes', 'other' => 'yes', 'agent' => 'yes', 'pickup' => true, 'kg' => null, 'apart' => []];
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private static function ofOrder(SellerOrder $order): array
    {
        $order->loadMissing('lines.listing.category');

        return self::ofListings($order->takenLines()->map(fn (SellerOrderLine $l) => $l->listing)->filter()->all());
    }

    /** The ways every one of these kinds may go. An agent is not counted before an order: there may be none in that place (M19.06). @param array<array<string, mixed>> $classes @return list<string> */
    private static function waysOf(array $classes, bool $near, bool $agent = false): array
    {
        return array_values(array_filter($agent ? SellerOrder::CARRIERS : SellerOrder::TYPED_CARRIERS, function (string $way) use ($classes, $near) {
            foreach ($classes as $class) {
                if (($class[$way] ?? $class['other']) === 'no' || (($class[$way] ?? $class['other']) === 'near' && ! $near)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** Two kinds that must not be in one parcel. @param array<string, array<string, mixed>> $classes */
    private static function mixes(array $classes): bool
    {
        foreach ($classes as $class) {
            if (array_intersect($class['apart'], array_diff(array_keys($classes), [$class['key']])) !== []) {
                return true;
            }
        }

        return false;
    }

    private static function isNear(SellerOrder $order): bool
    {
        $business = $order->business ?? Business::query()->find($order->business_id);

        return $business !== null && PublicListings::seller($business)['district'] === $order->buyer_district;
    }

    /** The lowest of the kinds' limits, kg. */
    private static function courierKg(array $classes): ?int
    {
        $limits = array_filter(array_column($classes, 'kg'), fn ($v) => $v !== null);

        return $limits === [] ? null : (int) min($limits);
    }

    /** What is known of the order's weight, thousandths of a kg; goods counted by the piece weigh nothing here. */
    private static function kg(SellerOrder $order): int
    {
        $sum = 0;

        foreach ($order->takenLines() as $line) {
            $sum += ParcelWeight::ofItem($order->business, $line->item, Num::parse((string) $line->qty_base, Num::QTY));
        }

        return $sum;
    }
}
