<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickSeasons\Support\BrickException;
use App\Modules\BuildGoods\Support\BuildUnits;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Support\ItemBook;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceChanges\Support\PriceNow;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.04 The only writer of brick_goods. A class is an ordinary item (M09)
 * kept in pieces with a thousand as its larger unit, as BuildUnits (M64.01)
 * does it for bricks; its price is asked for a thousand and kept with the
 * item for a piece. No price is ever proposed. Added by hand (batch 43).
 */
final class Classes
{
    /** The usual ones, made with one press. */
    public const USUAL = ['one', 'two', 'picket', BrickGood::BROKEN];

    /** Classes whose item is in use, in the order of the kiln; with item. @return Builder<BrickGood> */
    public static function query(Business $b): Builder
    {
        return BrickGood::query()->withoutGlobalScope('business')->select('brick_goods.*')->join('items', 'items.id', '=', 'brick_goods.item_id')->where('brick_goods.business_id', $b->getKey())->where('items.status', Item::ACTIVE)
            ->with(['item.baseUnit', 'item.packUnit', 'item.stockCost'])->orderBy('brick_goods.sort')->orderBy('brick_goods.created_at')->orderBy('brick_goods.id');
    }

    /** @return Collection<string, BrickGood> by id */
    public static function all(Business $b): Collection
    {
        return self::query($b)->get()->keyBy(fn (BrickGood $g) => (string) $g->getKey());
    }

    /** One of this kiln, or 404. */
    public static function find(Business $b, string $id): BrickGood
    {
        abort_unless(Str::isUuid($id), 404);

        return self::query($b)->where('brick_goods.id', $id)->firstOrFail();
    }

    /** Is one of the usual classes not there yet? */
    public static function lacksUsual(Collection $all): bool
    {
        return array_diff(self::USUAL, $all->pluck('grade')->all()) !== [];
    }

    /** The usual classes that are not there yet, without any price. @return int how many were made */
    public static function usual(Business $b, string $userId): int
    {
        return DB::transaction(function () use ($b, $userId) {
            self::lock($b);
            $there = BrickGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('grade')->all();
            $made = 0;

            foreach (array_diff(self::USUAL, $there) as $grade) {
                self::add($b, ['grade' => $grade], $userId);
                $made++;
            }

            return $made;
        });
    }

    /** @param array<string, mixed> $data grade, word, rate (taka for a thousand), sort @throws BrickException word, name_taken */
    public static function add(Business $b, array $data, string $userId): BrickGood
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            self::lock($b);
            $fields = self::fields($data);
            $name = self::name($fields, 'bn');
            $item = self::item($b, $name) ?? self::makeItem($name, $fields);
            $good = new BrickGood;
            $good->forceFill(['business_id' => $b->getKey(), 'item_id' => $item->getKey(), 'created_by' => $userId, 'sort' => $data['sort'] ?? (int) BrickGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->max('sort') + 1] + $fields)->save();
            $good->setRelation('item', $item);
            $good->rate_paisa === null || self::price($good); // an item that was there keeps its price
            Audit::record('commerce.brick.stock.class_added', $good, summary: (string) __('brick_goods.audit.class_added', ['name' => $item->name], 'bn'), business: $b);

            return $good;
        });
    }

    /** @param array<string, mixed> $data grade, word, rate, sort @throws BrickException word, name_taken, grade_used */
    public static function change(Business $b, BrickGood $given, array $data): BrickGood
    {
        return DB::transaction(function () use ($b, $given, $data) {
            self::lock($b);
            $good = BrickGood::query()->withoutGlobalScope('business')->whereKey($given->getKey())->with('item')->lockForUpdate()->firstOrFail();
            $was = self::name($good->only(['grade', 'word']), 'bn');
            $broken = $good->isBroken();
            $good->forceFill(self::fields($data) + ['sort' => $data['sort'] ?? $good->sort]);
            // Broken ones are counted apart from the good ones: what was sorted already would no longer agree.
            $broken !== $good->isBroken() && $good->newQueryWithoutScopes()->getConnection()->table('brick_sorting_lines')->where('brick_good_id', $good->getKey())->exists() && throw self::no('grade_used', [], 'grade');
            $changed = array_keys($good->getDirty());
            $name = self::name($good->only(['grade', 'word']), 'bn');

            // The item follows as long as nobody gave it a name of its own.
            if ($name !== $was && $good->item->name === $was) {
                self::nameTaken($b, $name, (string) $good->item_id) && throw self::no('name_taken', ['name' => $name], 'word');
                $good->item->forceFill(['name' => $name, 'name_en' => self::name($good->only(['grade', 'word']), 'en')])->save();
            }

            $good->save();
            in_array('rate_paisa', $changed, true) && self::price($good);
            $changed === [] || Audit::record('commerce.brick.stock.class_changed', $good, summary: (string) __('brick_goods.audit.class_changed', ['name' => $good->item->name], 'bn'), meta: ['fields' => $changed], business: $b);

            return $good;
        });
    }

    /** Off the list, while nothing was sorted into it; its item goes out of use when it has no stock. @throws BrickException class_used */
    public static function remove(Business $b, BrickGood $given): void
    {
        DB::transaction(function () use ($b, $given) {
            self::lock($b);
            DB::table('brick_sorting_lines')->where('brick_good_id', $given->getKey())->exists() && throw self::no('class_used');
            $item = $given->item;
            Audit::record('commerce.brick.stock.class_removed', $given, summary: (string) __('brick_goods.audit.class_removed', ['name' => $item->name], 'bn'), business: $b);
            BrickGood::query()->withoutGlobalScope('business')->whereKey($given->getKey())->delete();
            $item->stockQty() === 0.0 && $item->forceFill(['status' => Item::ARCHIVED, 'archived_at' => now()])->save();
        });
    }

    /** "ইট ১ নম্বর". @param array<string, mixed> $fields grade, word */
    public static function name(array $fields, string $locale): string
    {
        $word = trim((string) ($fields['word'] ?? ''));

        return mb_substr($fields['grade'] === BrickGood::OTHER ? (string) __('brick_goods.item.other', ['word' => $word], $locale) : __('brick_goods.item.'.$fields['grade'], [], $locale).($word === '' ? '' : ' ('.$word.')'), 0, 120);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array{grade: string, word: ?string, rate_paisa: ?int} @throws BrickException word */
    private static function fields(array $data): array
    {
        $word = trim((string) ($data['word'] ?? ''));
        $data['grade'] === BrickGood::OTHER && $word === '' && throw self::no('word', [], 'word');

        return ['grade' => (string) $data['grade'], 'word' => $word === '' ? null : $word, 'rate_paisa' => filled($data['rate'] ?? null) ? Money::toPaisa((string) $data['rate']) : null];
    }

    /** An item of the kiln with this very name is taken when it fits and is no class yet. @throws BrickException name_taken */
    private static function item(Business $b, string $name): ?Item
    {
        $key = Item::normalizeName($name);
        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->with('baseUnit')->get()->first(fn (Item $i) => Item::normalizeName($i->name) === $key);

        if ($item === null) {
            return null;
        }

        $fits = $item->track_stock && $item->item_type !== 'service' && $item->baseUnit?->key === 'piece' && ! BrickGood::query()->withoutGlobalScope('business')->where('item_id', $item->getKey())->exists();

        return $fits ? $item : throw self::no('name_taken', ['name' => $name], 'word');
    }

    private static function nameTaken(Business $b, string $name, string $but): bool
    {
        $key = Item::normalizeName($name);

        return Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->whereKeyNot($but)->get(['name'])->contains(fn (Item $i) => Item::normalizeName($i->name) === $key);
    }

    /** @param array<string, mixed> $fields */
    private static function makeItem(string $name, array $fields): Item
    {
        $factors = BuildUnits::factors('brick', 'piece', []);
        $pack = BuildUnits::pack('brick', 'piece', $factors);
        $units = Unit::query()->whereIn('key', ['piece', $pack])->pluck('id', 'key');

        return ItemBook::create([
            'item_type' => 'goods', 'name' => $name, 'name_en' => self::name($fields, 'en'), 'category_id' => ProductCategory::query()->active()->where('key', 'hardware')->value('id') ?? ProductCategory::query()->active()->value('id'),
            'base_unit_id' => (string) $units['piece'], 'pack_unit_id' => (string) $units[$pack], 'pack_factor' => $factors[$pack], 'track_stock' => true,
        ]);
    }

    /** The price of a piece follows the rate of a thousand; an empty rate leaves the item without a price. */
    private static function price(BrickGood $good): void
    {
        $good->item->forceFill(PriceNow::typedSell($good->rate_paisa === null ? null : (int) $good->rate_paisa, 1000 * 1000000))->save(); // batch 51: a thousand at the counter costs what a thousand was typed
    }

    private static function lock(Business $b): void
    {
        Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $values */
    public static function no(string $reason, array $values = [], string $field = 'form'): BrickException
    {
        return new BrickException($reason, $values, $field, 'brick_goods');
    }
}
