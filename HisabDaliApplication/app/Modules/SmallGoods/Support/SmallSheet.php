<?php

namespace App\Modules\SmallGoods\Support;

use App\Models\Business;
use App\Models\Unit;
use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookException;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\OpeningStock;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * M66.02 Many small goods at once out of a sheet: each good row becomes an
 * ordinary item (BookShelf), what is there now goes into one ordinary opening
 * paper. A row that is refused says why and holds up no other. Buying price
 * and number are for the unit the shop buys in, the selling price for one
 * piece. Added by hand (batch 39).
 */
final class SmallSheet
{
    /** The units of a row => how many pieces when nothing was typed (null: has to be typed). */
    public const UNITS = ['piece' => 1, 'dozen' => 12, 'box' => null, 'packet' => null, 'ream' => 500];

    public const FIELDS = ['name', 'kind', 'unit', 'pieces', 'buy', 'sell', 'qty', 'code'];

    /** Goods of these kinds are small goods. */
    public const KINDS = ['exercise_book', 'pen_pencil', 'art', 'school_thing', 'other'];

    /**
     * @param  array<int, array<string, mixed>>  $rows  cleaned (digits in English), by their number on the page
     * @return array{made: int, refused: array<int, array<string, string>>} refused: row => field => words
     */
    public static function save(Business $b, array $rows, ?string $userId): array
    {
        StockAccounts::ensureBooks($b);

        return DB::transaction(function () use ($b, $rows, $userId) {
            // The whole sheet waits for another one of the shop: a sheet sent twice finds its names taken.
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $units = Unit::query()->whereIn('key', [...array_keys(self::UNITS), 'sheet'])->get()->keyBy('key');
            $store = (string) Stores::ensureDefault($b)->id;
            $refused = $opening = [];
            $made = 0;

            foreach ($rows as $i => $row) {
                if (($errors = self::check($row)) !== []) {
                    $refused[$i] = $errors;

                    continue;
                }

                $unit = (string) $row['unit'];
                $pieces = $unit === 'piece' ? '1' : (string) ($row['pieces'] ?: self::UNITS[$unit]);
                $one = Num::parse($pieces, Num::FACTOR);

                try {
                    // A row of its own in the transaction: what it began is undone when it is refused.
                    $good = DB::transaction(fn () => BookShelf::create($b, [
                        'item_type' => 'goods', 'name' => $row['name'], 'category_id' => BookShelf::categoryId(), 'code' => $row['code'] ?: null, 'base_unit_id' => (string) $units[$unit === 'ream' ? 'sheet' : 'piece']->id,
                        'pack_unit_id' => $unit === 'piece' ? null : (string) $units[$unit]->id, 'pack_factor' => $unit === 'piece' ? null : $pieces,
                        'buy_price' => filled($row['buy']) ? Num::taka(Num::mulDiv(Num::parse((string) $row['buy'], 2), 1000000, $one)) : null, 'sell_price' => $row['sell'] ?: null, 'track_stock' => true,
                    ], ['kind' => $row['kind'] ?: 'other'], $userId));
                } catch (BookException $e) {
                    $refused[$i] = [in_array($e->field, ['name', 'code'], true) ? $e->field : 'name' => $e->userMessage()];

                    continue;
                }

                $made++;
                (float) $row['qty'] > 0 && $opening[] = ['item_id' => (string) $good->item_id, 'store_id' => $store, 'qty' => (string) $row['qty'], 'unit_id' => (string) $units[$unit]->id, 'rate' => (string) $row['buy']];
            }

            $opening === [] || OpeningStock::create($b, $opening, CarbonImmutable::now('Asia/Dhaka')->toDateString(), userId: $userId);

            return ['made' => $made, 'refused' => $refused];
        });
    }

    /** @param array<string, mixed> $row @return array<string, string> field => words */
    private static function check(array $row): array
    {
        $v = Validator::make($row, [
            'name' => ['required', 'string', 'max:120'], 'kind' => ['nullable', ...FieldRules::oneOf(self::KINDS)], 'unit' => ['required', ...FieldRules::oneOf(array_keys(self::UNITS))],
            'pieces' => ['nullable', 'integer', 'min:1', 'max:1000'], 'buy' => ['nullable', ...FieldRules::moneyOrZero()], 'sell' => ['nullable', ...FieldRules::moneyOrZero()], 'qty' => ['nullable', ...FieldRules::quantity()],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_.\/]+$/'],
        ], ['code.regex' => __('items.code_format')], array_map(strval(...), (array) __('small_goods.sheet.fields')));
        $errors = array_map(fn (array $of) => (string) $of[0], $v->errors()->toArray());

        if ($errors === [] && blank($row['pieces']) && self::UNITS[$row['unit']] === null) {
            $errors['pieces'] = (string) __('small_goods.errors.pieces', ['unit' => __('small_goods.units.'.$row['unit'])]);
        }

        if ($errors === [] && (float) $row['qty'] > 0 && (float) $row['buy'] <= 0) {
            $errors['buy'] = (string) __('small_goods.errors.buy');
        }

        return $errors;
    }
}
