<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\User;
use App\Modules\Items\Controllers\ItemController;
use App\Modules\Items\Models\Item;
use App\Modules\Items\Requests\ItemRequest;
use App\Modules\Stock\Support\StockBackfill;
use App\Modules\Sync\Support\FormRunner;
use Illuminate\Database\Eloquent\Model;

/**
 * Item (M04.02 / M09.01, MS1 push entity): create, update, archive. The
 * payload is the item form (ItemRequest); saving follows ItemController
 * (its fields() is called, not copied), and opening stock goes through
 * StockBackfill like the web form (the only stock path, never a direct
 * write). The phone's id becomes the item's id (FR-ID-02). Added by hand.
 */
class ItemWriter extends BaseWriter
{
    private const FORM = ['item_type', 'name', 'name_en', 'category_id', 'code', 'base_unit_id', 'pack_unit_id', 'pack_factor',
        'buy_price', 'sell_price', 'track_stock', 'low_stock_qty', 'registration_no'];

    protected function entity(): string
    {
        return 'item';
    }

    protected function model(): string
    {
        return Item::class;
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $valid = FormRunner::run(ItemRequest::class, $data, 'POST', [], $u)->validated();

        $item = new Item($this->call(ItemController::class, 'fields', $valid, null));
        $item->id = $clientUuid;
        $item->is_restricted = (bool) ProductCategory::find($valid['category_id'])?->is_restricted;

        if ($item->track_stock && (float) ($valid['opening_qty'] ?? 0) > 0) {
            $item->forceFill([
                'opening_qty' => $valid['opening_qty'],
                'opening_rate' => $valid['opening_rate'] ?? $valid['buy_price'] ?? 0,
                'opening_date' => $valid['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
            ]);
        }

        $item->save();
        StockBackfill::forItem($item);

        return $item;
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var Item $record */
        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM));
        $details = (array) ($record->details ?? []);
        $values += ['brand' => $details['brand'] ?? null, 'pack_size' => $details['pack_size'] ?? null];

        $valid = FormRunner::run(ItemRequest::class, array_replace($values, $data), 'PUT', ['item' => $record], $u)->validated();

        $record->fill($this->call(ItemController::class, 'fields', $valid, $record));
        $record->is_restricted = (bool) ProductCategory::find($valid['category_id'])?->is_restricted;
        $record->save();
        StockBackfill::forItem($record);

        return $record;
    }

    protected function archiveRecord(Business $b, User $u, Model $record, array $data): Model
    {
        $record->forceFill(['status' => Item::ARCHIVED, 'archived_at' => now()])->save();

        return $record;
    }
}
