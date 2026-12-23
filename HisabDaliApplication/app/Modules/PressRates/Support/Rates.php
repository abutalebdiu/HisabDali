<?php

namespace App\Modules\PressRates\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\PressRates\Models\PressFinish;
use App\Modules\PressRates\Models\PressMachine;
use App\Modules\PressRates\Models\PressPaper;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.02 The only writer of press_papers, press_machines and press_finishes.
 * Nothing is deleted, only taken out of use. A rate nobody has written is
 * null and is asked for; 0 is written by hand and means "costs nothing".
 * Estimates keep the rates they were made with. Added by hand (batch 28).
 */
final class Rates
{
    public const LISTS = ['papers' => PressPaper::class, 'machines' => PressMachine::class, 'finishes' => PressFinish::class];

    /** @return Collection<int, Model> in use, in the order of the list */
    public static function of(Business $business, string $list, bool $all = false): Collection
    {
        return self::LISTS[$list]::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $all, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $data  columns of the list; without sort it goes to the end
     *
     * @throws PressException name_used, many, item
     */
    public static function save(Business $business, string $list, ?Model $given, array $data): Model
    {
        return DB::transaction(function () use ($business, $list, $given, $data) {
            self::lock($business);
            $class = self::LISTS[$list];
            $row = $given === null ? new $class : self::own($business, $given);

            if (! $row->exists) {
                if ($class::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count() >= ($most = (int) PressSettings::get($list.'_max'))) {
                    throw new PressException('many', ['n' => Display::number($most)], 'name');
                }

                $row->forceFill(['business_id' => $business->getKey(), 'sort' => 1 + (int) self::of($business, $list, true)->max('sort')]);
            }

            if (blank($data['sort'] ?? null)) {
                unset($data['sort']);
            }

            self::nameFree($business, $row, $data);

            if (filled($data['item_id'] ?? null) && ! Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['item_id'])->exists()) {
                throw new PressException('item', [], 'item_id');
            }

            $fresh = ! $row->exists;
            $keys = array_flip($row->getFillable());
            $before = $fresh ? [] : array_intersect_key($row->attributesToArray(), $keys);
            $row->forceFill(array_intersect_key($data, $keys))->save();
            $changes = $fresh ? [] : Audit::compare($before, array_intersect_key($row->refresh()->attributesToArray(), $keys));

            if ($fresh || $changes !== []) {
                Audit::record('service.press.rate.'.($fresh ? 'created' : 'updated'), $row, summary: __('press_rates.audit.'.($fresh ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** M46.04 (batch 29): the item of the stock a paper stands for. */
    public static function link(Business $business, PressPaper $paper, Item $item): void
    {
        self::one($business, $paper, ['item_id' => (string) $item->getKey()]);
    }

    /** M46.04 (batch 29): the price somebody took over from the last purchase. Estimates keep the rates they were made with. */
    public static function price(Business $business, PressPaper $paper, int $paisa): void
    {
        self::one($business, $paper, ['price_paisa' => $paisa]);
    }

    /** One column of a row that is there. @param array<string, mixed> $values */
    private static function one(Business $business, Model $given, array $values): void
    {
        DB::transaction(function () use ($business, $given, $values) {
            self::lock($business);
            $row = self::own($business, $given);
            $before = $row->only(array_keys($values));
            $row->forceFill($values)->save();
            $changes = Audit::compare($before, $row->refresh()->only(array_keys($values)));
            $changes !== [] && Audit::record('service.press.rate.updated', $row, summary: __('press_rates.audit.updated', ['name' => $row->name], 'bn'), changes: $changes, business: $business);
        });
    }

    /** Take out of use, or into use again. @throws PressException name_used */
    public static function setActive(Model $given, bool $on): void
    {
        DB::transaction(function () use ($given, $on) {
            $business = Business::query()->whereKey($given->business_id)->lockForUpdate()->firstOrFail();
            $row = self::own($business, $given);

            if ($row->active !== $on) {
                $on && self::nameFree($business, $row, $row->attributesToArray());
                $row->forceFill(['active' => $on])->save();
                Audit::record('service.press.rate.'.($on ? 'restored' : 'archived'), $row, summary: __('press_rates.audit.'.($on ? 'restored' : 'archived'), ['name' => $row->name], 'bn'), business: $business);
            }
        });
    }

    /**
     * Names and sizes to start from, never a price. What is there already under this name (and size) is left out.
     *
     * @param  array<string, list<string>>  $picked  list => keys of config('hisabdali.press.samples.<list>')
     * @return int how many were added
     */
    public static function fromSamples(Business $business, array $picked): int
    {
        return DB::transaction(function () use ($business, $picked) {
            $done = 0;

            foreach (self::LISTS as $list => $class) {
                foreach (array_intersect_key(self::samples($list), array_flip($picked[$list] ?? [])) as $row) {
                    if (! self::has($business, $list, $row)) {
                        self::save($business, $list, null, $row);
                        $done++;
                    }
                }
            }

            return $done;
        });
    }

    /** Names in the language of the person, sizes, never a price. @return array<string, array<string, mixed>> */
    public static function samples(string $list): array
    {
        $en = app()->getLocale() === 'en';

        return array_map(fn (array $row) => ['name' => $en ? $row['en'] : $row['bn']] + array_diff_key($row, ['bn' => 1, 'en' => 1]), (array) (((array) PressSettings::get('samples'))[$list] ?? []));
    }

    /** Is a row like this in the list already, in use or not? @param array<string, mixed> $row */
    public static function has(Business $business, string $list, array $row): bool
    {
        return self::of($business, $list, true)->contains(fn (Model $r) => self::same($r, $row));
    }

    /** Goods of the business a paper can stand for. @return array<string, string> */
    public static function items(Business $business): array
    {
        return Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Item::ACTIVE)->where('item_type', '<>', 'service')->orderBy('name')->limit(500)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    private static function own(Business $business, Model $given): Model
    {
        return $given::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($given->getKey());
    }

    /** The same paper in another size or weight is another paper. */
    private static function same(Model $row, array $data): bool
    {
        if (Item::normalizeName((string) $row->name) !== Item::normalizeName((string) ($data['name'] ?? ''))) {
            return false;
        }

        return ! $row instanceof PressPaper || ((int) $row->gsm === (int) ($data['gsm'] ?? 0) && (float) $row->width === (float) ($data['width'] ?? 0) && (float) $row->height === (float) ($data['height'] ?? 0));
    }

    /** @throws PressException name_used */
    private static function nameFree(Business $business, Model $row, array $data): void
    {
        $taken = $row::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('active', true)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
            ->get()->contains(fn (Model $r) => self::same($r, $data));

        if ($taken) {
            throw new PressException('name_used', ['name' => (string) $data['name']], 'name');
        }
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }
}
