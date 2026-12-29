<?php

namespace App\Modules\DiagReagents\Support;

use App\Models\Business;
use App\Modules\DiagReagents\Models\TestSupply;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\SalonSupplies\Support\Recipes;
use App\Modules\SalonSupplies\Support\SupplyException;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M77.04 The only writer of diag_test_supplies: what one test uses up on
 * average. The rows are read and checked by SalonSupplies\Support\Recipes
 * (item, unit, factor), so the refusals are its own. Nothing is known at the
 * start. Added by hand (batch 45).
 */
final class TestSupplies
{
    /** For many tests at once, by test id. @param list<string>|null $ids null = all of the centre @return Collection<string, Collection<int, TestSupply>> */
    public static function many(Business $business, ?array $ids = null): Collection
    {
        return TestSupply::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when($ids !== null, fn ($q) => $q->whereIn('test_id', $ids))->with(['item.baseUnit', 'item.packUnit', 'unit'])->orderBy('created_at')->orderBy('id')->get()->groupBy(fn (TestSupply $r) => (string) $r->test_id);
    }

    /**
     * The whole list of a test; what is not in it is gone. What was used before stays.
     *
     * @param  array<int, array{item_id: string, qty: string, unit_id: ?string}>  $rows  by the number of the row in the form
     *
     * @throws SupplyException item, same_item, unit, too_little
     */
    public static function save(DiagTest $test, array $rows, string $userId): void
    {
        DB::transaction(function () use ($test, $rows, $userId) {
            $business = Business::query()->findOrFail($test->business_id);
            DiagTest::query()->withoutGlobalScope('business')->whereKey($test->getKey())->lockForUpdate()->firstOrFail();
            $seen = [];

            foreach ($rows as $i => $row) {
                [$item, $unitId] = Recipes::resolve($business, $row, 'rows.'.$i);
                isset($seen[(string) $item->getKey()]) && throw new SupplyException('same_item', ['item' => $item->name], 'rows.'.$i.'.item_id');
                $seen[(string) $item->getKey()] = ['qty' => $row['qty'], 'unit_id' => $unitId];
            }

            $old = TestSupply::query()->withoutGlobalScope('business')->where('test_id', $test->getKey())->get()->keyBy(fn (TestSupply $r) => (string) $r->item_id);
            $old->reject(fn ($r, string $id) => isset($seen[$id]))->each->delete();

            foreach ($seen as $itemId => $data) {
                $line = $old[$itemId] ?? new TestSupply;
                $line->forceFill($data + ['business_id' => $business->getKey(), 'test_id' => $test->getKey(), 'item_id' => $itemId] + ($line->exists ? [] : ['created_by' => $userId]))->save();
            }

            Audit::record('health.diagnostic.reagent.recipe_saved', $test, summary: __('diag_reagents.audit.recipe', ['name' => $test->name, 'count' => Display::number(count($seen))], 'bn'), business: $business);
        });
    }

    /** One test takes so much of the base unit, in thousandths; 0 when the unit no longer fits the item. */
    public static function base(Business $business, TestSupply $supply): int
    {
        $factor = $supply->item === null || ! $supply->item->track_stock ? null : ItemUnits::factor($supply->item, $business, (string) $supply->unit_id);

        return $factor === null ? 0 : Num::toBase(Num::parse((string) $supply->qty, Num::QTY), $factor);
    }

    /**
     * How many more of each test the store is good for, and what runs out first. A test without a list is not in it.
     *
     * @return array<string, array{left: int, item: string}> by test id
     */
    public static function left(Business $business): array
    {
        $all = self::many($business);
        $usable = Reagents::usable($business, $all->flatten(1)->pluck('item_id')->map(strval(...))->unique()->values()->all());
        $out = [];

        foreach ($all as $test => $supplies) {
            foreach ($supplies as $s) {
                $one = self::base($business, $s);

                if ($one > 0 && (! isset($out[$test]) || intdiv(max(0, $usable[(string) $s->item_id]), $one) < $out[$test]['left'])) {
                    $out[$test] = ['left' => intdiv(max(0, $usable[(string) $s->item_id]), $one), 'item' => (string) $s->item->name];
                }
            }
        }

        return $out;
    }
}
