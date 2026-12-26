<?php

namespace App\Modules\TailorMeasures\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M62.02 What a tailor sews, the places to measure and his own charge for each: the only writer of tailor_garments. A new shop starts with the list of config('hisabdali.tailoring.garments'), which has no prices. Added by hand (batch 37). */
final class Garments
{
    /** @return Collection<int, TailorGarment> in use, in the order of the list */
    public static function of(Business $business, bool $all = false): Collection
    {
        return TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $all, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('name_bn')->get();
    }

    /**
     * @param  array<string, mixed>  $data  name_bn, name_en, wage_paisa, days, sort, places (keys of the known ones), own_places (list of words), key
     *
     * @throws TailorException name_used, many, places, many_places
     */
    public static function save(Business $business, ?TailorGarment $garment, array $data, ?string $userId): TailorGarment
    {
        return DB::transaction(function () use ($business, $garment, $data, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $garment === null ? new TailorGarment : TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($garment->getKey());

            if (! $row->exists && TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count() >= ($most = (int) TailorSettings::get('garments_max'))) {
                throw new TailorException('tailor_measures.many', ['n' => Display::number($most)], 'name_bn');
            }

            self::nameFree($business, $row, (string) $data['name_bn']);
            $fields = self::fields((array) ($data['places'] ?? []), (array) ($data['own_places'] ?? []));
            $facts = fn () => $row->only(['name_bn', 'name_en', 'days', 'wage_paisa', 'sort']) + ['places' => implode(', ', array_column((array) $row->fields, 'bn'))];
            $before = $row->exists ? $facts() : null;
            $row->forceFill(['business_id' => $business->getKey(), 'name_bn' => $data['name_bn'], 'name_en' => $data['name_en'] ?? null, 'wage_paisa' => $data['wage_paisa'] ?? null, 'days' => (int) ($data['days'] ?? 7), 'fields' => $fields]
                + (filled($data['sort'] ?? null) ? ['sort' => (int) $data['sort']] : []) + ($before === null ? ['created_by' => $userId, 'key' => $data['key'] ?? null] : []))->save();
            $changes = $before === null ? [] : Audit::compare($before, $facts());

            if ($before === null || $changes !== []) {
                Audit::record('commerce.tailoring.garment.'.($before === null ? 'created' : 'updated'), $row, summary: __('tailor_measures.audit.garment_'.($before === null ? 'created' : 'updated'), ['name' => $row->name_bn], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Take out of use, or into use again. @throws TailorException name_used */
    public static function setActive(TailorGarment $garment, bool $on): void
    {
        DB::transaction(function () use ($garment, $on) {
            $business = Business::query()->whereKey($garment->business_id)->lockForUpdate()->firstOrFail();
            $row = TailorGarment::query()->withoutGlobalScope('business')->findOrFail($garment->getKey());

            if ($row->active !== $on) {
                $on && self::nameFree($business, $row, (string) $row->name_bn);
                $row->forceFill(['active' => $on])->save();
                Audit::record('commerce.tailoring.garment.'.($on ? 'restored' : 'archived'), $row, summary: __('tailor_measures.audit.garment_'.($on ? 'on' : 'off'), ['name' => $row->name_bn], 'bn'), business: $business);
            }
        });
    }

    /** The starting list, for a shop that has none yet. What is there already, by key or by name, is left out. */
    public static function start(Business $business, ?string $userId): int
    {
        return DB::transaction(function () use ($business, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $have = self::of($business, true);
            $names = $have->mapWithKeys(fn (TailorGarment $g) => [Item::normalizeName((string) $g->name_bn) => true])->all();
            [$sort, $done] = [(int) $have->max('sort'), 0];

            foreach ((array) TailorSettings::get('garments') as $key => $one) {
                if (! isset($names[Item::normalizeName($one['bn'])]) && ! $have->contains('key', $key)) {
                    self::save($business, null, ['key' => $key, 'name_bn' => $one['bn'], 'name_en' => $one['en'], 'days' => $one['days'], 'sort' => ++$sort, 'places' => $one['places']], $userId);
                    $done++;
                }
            }

            return $done;
        });
    }

    /** Known places by key, in the page language. @return array<string, string> */
    public static function known(?string $locale = null): array
    {
        return (array) __('tailor_measures.places', [], $locale);
    }

    /** @param list<string> $keys @param list<string> $own @return list<array{key: string, bn: string, en: ?string}> @throws TailorException places, many_places */
    private static function fields(array $keys, array $own): array
    {
        [$bn, $en] = [self::known('bn'), self::known('en')];
        $out = [];

        foreach (array_keys($bn) as $key) {
            in_array($key, $keys, true) && $out[$key] = ['key' => (string) $key, 'bn' => (string) $bn[$key], 'en' => (string) ($en[$key] ?? '')];
        }

        foreach ($own as $word) {
            $word = mb_substr(trim((string) $word), 0, 40);
            $known = array_search(Item::normalizeName($word), array_map(Item::normalizeName(...), $bn), true);

            if ($word !== '') {
                $key = $known === false ? 'own_'.substr(md5(Item::normalizeName($word)), 0, 10) : (string) $known;
                $out[$key] ??= ['key' => $key, 'bn' => $word, 'en' => $known === false ? null : (string) ($en[$known] ?? '')];
            }
        }

        if ($out === [] || count($out) > ($most = (int) TailorSettings::get('fields_max'))) {
            throw new TailorException($out === [] ? 'tailor_measures.no_places' : 'tailor_measures.many_places', ['n' => Display::number($most ?? 0)], 'places');
        }

        return array_values($out);
    }

    /** @throws TailorException name_used */
    private static function nameFree(Business $business, TailorGarment $row, string $name): void
    {
        $taken = TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
            ->pluck('name_bn')->contains(fn ($n) => Item::normalizeName((string) $n) === Item::normalizeName($name));

        if ($taken) {
            throw new TailorException('tailor_measures.name_used', ['name' => $name], 'name_bn');
        }
    }
}
