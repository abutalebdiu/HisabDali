<?php

namespace App\Modules\SchoolOrders\Database\Seeders;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Support\BookLists;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SchoolOrders\Support\OrderBook;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\SchoolOrders\Support\Schools;
use App\Modules\SchoolOrders\Support\SchoolSettings;
use App\Modules\Stock\Support\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M66.03, called by the demo of the book shop (M66.01): two
 * schools, two book lists, one order delivered in part and billed, one still
 * open. Everything is invented and marked নমুনা; no mobile number. Safe to run
 * again. Added by hand (batch 39).
 */
final class SchoolOrderDemo
{
    public static function fill(Business $b, string $userId): void
    {
        if (Schools::query($b)->exists()) {
            return;
        }

        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Item::ACTIVE)->where('track_stock', true)->where('sell_price', '>', 0)->with('baseUnit')->orderBy('created_at')->orderBy('id')->limit(8)->get()->keyBy(fn (Item $i) => (string) $i->getKey());

        // Nothing to put on a list: the shop has no goods yet.
        if ($items->count() < 2) {
            return;
        }

        DB::transaction(function () use ($b, $userId, $items) {
            $year = SchoolSettings::year();
            $have = Goods::onHand($b, $items->keys()->all());
            // What there is most of first, so that the first order can go out.
            $ids = $items->keys()->sortByDesc(fn (string $id) => $have[$id] ?? 0)->values();
            $school = Schools::add($b, ['party_name' => 'নমুনা উচ্চ বিদ্যালয়', 'kind' => 'school', 'contact_post' => 'প্রধান শিক্ষক', 'discount_percent' => '5', 'credit_days' => 30, 'note' => 'নমুনা'], $userId);
            $madrasa = Schools::add($b, ['party_name' => 'নমুনা দাখিল মাদ্রাসা', 'kind' => 'madrasa', 'contact_post' => 'সুপার', 'credit_days' => 15, 'note' => 'নমুনা'], $userId);
            $lines = fn ($of) => $of->map(fn (string $id) => ['item_id' => $id, 'qty' => '1'])->values()->all();
            $six = BookLists::save($b, null, ['school_id' => (string) $school->id, 'class_key' => 'c6', 'year' => $year, 'note' => 'নমুনা', 'lines' => $lines($ids->take(4))], $userId);
            $seven = BookLists::save($b, null, ['school_id' => (string) $madrasa->id, 'class_key' => 'c7', 'year' => $year, 'note' => 'নমুনা', 'lines' => $lines($ids->slice(1, 3))], $userId);

            $first = self::order($b, $school, $six, 8, '5', 10, $items, $userId);
            $part = array_map(fn (array $l) => Num::format(min(4000, max(0, $have[$l['item_id']] ?? 0)), 3), OrderBook::lines($b, collect([$first]))[(string) $first->id]);
            $part = array_filter($part, fn (string $n) => (float) $n > 0);
            $part === [] || SchoolOrders::deliver($b, $first, ['form_key' => (string) Str::uuid7(), 'day' => SchoolSettings::today(), 'to_name' => 'প্রধান শিক্ষক', 'note' => 'নমুনা', 'lines' => $part], true, true, $userId);
            self::order($b, $madrasa, $seven, 40, null, 3, $items, $userId);
        });
    }

    private static function order(Business $b, School $school, BookList $list, int $pupils, ?string $percent, int $in, $items, string $userId): SchoolOrder
    {
        return SchoolOrders::make($b, $school, ['form_key' => (string) Str::uuid7(), 'needed_by' => CarbonImmutable::parse(SchoolSettings::today())->addDays($in)->toDateString(), 'year' => $list->year, 'note' => 'নমুনা',
            'lines' => $list->lines()->get()->map(fn ($l) => ['item_id' => (string) $l->item_id, 'qty' => (string) $pupils, 'rate' => (string) $items[(string) $l->item_id]->sell_price, 'percent' => $percent, 'list_id' => (string) $list->id, 'pupils' => $pupils])->all()], $userId);
    }
}
