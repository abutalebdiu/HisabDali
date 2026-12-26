<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\VoucherException;
use Illuminate\Support\Str;

/**
 * M63.04 A used phone nobody looked up in NEIR is not kept from being sold,
 * but whoever sells it is asked once more: the first press on the common sale
 * form or at the counter comes back with a word, the next one goes through.
 * Added by hand (batch 38).
 */
final class NeirAsk
{
    private const SESSION = 'used_phones.neir_asked';

    /** @param iterable<mixed> $items rows with item_id @throws VoucherException */
    public static function check(Business $b, iterable $items): void
    {
        $ids = collect($items)->map(fn ($row) => is_array($row) && is_string($row['item_id'] ?? null) ? $row['item_id'] : null)->filter(fn ($id) => Str::isUuid($id))->unique()->values()->all();
        $open = $ids === [] || ! ModuleSwitch::on($b, 'M63') ? collect() : UsedBook::query($b)->whereIn('item_id', $ids)->whereNull('neir_on')->get(['id', 'item_id', 'brand', 'model']);
        $new = $open->reject(fn ($p) => in_array((string) $p->item_id, (array) session(self::SESSION, []), true));

        if ($new->isNotEmpty()) {
            self::asked($new->pluck('item_id')->all());

            throw new VoucherException('used_phone_neir', __('used_phones.errors.neir_ask', ['name' => $new->map->label()->implode(', ')]), ['field' => 'items']);
        }
    }

    /** @param list<string> $itemIds */
    public static function asked(array $itemIds): void
    {
        session([self::SESSION => array_slice(array_values(array_unique([...(array) session(self::SESSION, []), ...array_map('strval', $itemIds)])), -100)]);
    }
}
