<?php

namespace App\Modules\EventPackages\Support;

use App\Models\Business;
use App\Modules\EventPackages\Models\EventPackage;
use App\Modules\EventPackages\Models\EventPackageItem;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.02 Menus and decorations. The only writer of event_packages and
 * event_package_items. A package is never deleted, only not offered any more,
 * and a booking copies the price, so a new price touches no booking. Added by
 * hand (batch 40).
 */
final class Packages
{
    /** Lines one package may have. */
    public const MOST_ITEMS = 40;

    /** Packages that are offered now, menus first, with what is in them. @return Collection<int, EventPackage> */
    public static function options(Business $b): Collection
    {
        return self::all($b);
    }

    /** @return Collection<int, EventPackage> */
    public static function all(Business $b, bool $open = true, ?string $kind = null, string $search = ''): Collection
    {
        return self::query($b)->with('items')->when($open, fn ($q) => $q->where('is_active', true))->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->when($search !== '', fn ($q) => $q->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($search), '%_\\').'%']))
            ->orderByRaw("CASE kind WHEN 'menu' THEN 1 WHEN 'decor' THEN 2 ELSE 3 END")->orderByDesc('is_active')->orderBy('name')->get();
    }

    /** One package of this business, offered or not. */
    public static function find(Business $b, ?string $id): ?EventPackage
    {
        return $id === null || ! Str::isUuid($id) ? null : self::query($b)->with('items')->find($id);
    }

    /** What a package costs for so many guests; by guest at least as many as the package charges. @return array{unit: string, qty: int, rate: int, paisa: int} */
    public static function price(EventPackage $p, int $guests): array
    {
        $qty = $p->price_by === 'per_guest' ? max(0, $guests, (int) $p->least_guests) : 1;

        return ['unit' => (string) $p->price_by, 'qty' => $qty, 'rate' => (int) $p->price_paisa, 'paisa' => $qty * (int) $p->price_paisa];
    }

    /** @param array{kind: string, name: string, price_by: string, price_paisa: int, least_guests: ?int, note: ?string, is_active: bool, items: list<string>} $data */
    public static function save(Business $b, ?EventPackage $package, array $data, ?string $userId): EventPackage
    {
        return DB::transaction(function () use ($b, $package, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $row = $package === null ? new EventPackage : self::query($b)->findOrFail($package->getKey());

            if (self::taken($b, $data['name'], $row)) {
                throw new PackageException('name_taken', ['name' => $data['name']], 'name');
            }

            $new = ! $row->exists;
            $row->forceFill(array_intersect_key($data, array_flip(['kind', 'name', 'price_by', 'price_paisa', 'note', 'is_active'])) + ['least_guests' => $data['price_by'] === 'per_guest' ? ($data['least_guests'] ?? null) : null]);
            $new && $row->forceFill(['business_id' => $b->getKey(), 'created_by' => $userId]);
            $changed = $new ? [] : Audit::diff($row);
            $row->save();
            self::items($b, $row, $data['items'] ?? [], $new);

            if ($new || $changed !== []) {
                Audit::record('service.events.package.'.($new ? 'created' : 'updated'), $row, summary: (string) __('event_packages.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changed, business: $b);
            }

            return $row->load('items');
        });
    }

    /** The same again under a name of its own, to change what differs. */
    public static function copy(Business $b, EventPackage $package, ?string $userId): EventPackage
    {
        return DB::transaction(function () use ($b, $package, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $from = self::query($b)->with('items')->findOrFail($package->getKey());
            $n = 1;

            do {
                $name = Str::limit((string) $from->name, 100, '').' '.__('event_packages.copy_name', ['n' => $n === 1 ? '' : Display::number($n)]);
                $name = trim((string) preg_replace('/\s+/u', ' ', str_replace(' )', ')', $name)));
                $n++;
            } while (self::taken($b, $name));

            return self::save($b, null, ['name' => $name, 'is_active' => true, 'items' => $from->items->pluck('words')->all()] + $from->only(['kind', 'price_by', 'price_paisa', 'least_guests', 'note']), $userId);
        });
    }

    /** @param list<string> $words */
    private static function items(Business $b, EventPackage $p, array $words, bool $new): void
    {
        $words = array_slice(array_values(array_filter(array_map(fn ($w) => trim((string) $w), $words), fn (string $w) => $w !== '')), 0, self::MOST_ITEMS);

        if (! $new) {
            if (EventPackageItem::query()->withoutGlobalScope('business')->where('package_id', $p->getKey())->orderBy('sort')->pluck('words')->all() === $words) {
                return;
            }

            EventPackageItem::query()->withoutGlobalScope('business')->where('package_id', $p->getKey())->delete();
        }

        foreach ($words as $i => $w) {
            (new EventPackageItem)->forceFill(['business_id' => $b->getKey(), 'package_id' => $p->getKey(), 'words' => $w, 'sort' => $i + 1])->save();
        }
    }

    private static function taken(Business $b, string $name, ?EventPackage $but = null): bool
    {
        return self::query($b)->when($but?->exists, fn ($q) => $q->whereKeyNot($but->getKey()))->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists();
    }

    private static function query(Business $b)
    {
        return EventPackage::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }
}
