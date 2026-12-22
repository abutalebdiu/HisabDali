<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Requests\StockLocationRequest;
use App\Modules\Stock\Support\Stores;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncWriteException;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;

/**
 * Store (M09.01 stock_location): create, update, archive, as
 * StockLocationController does, with StockLocationRequest and Stores.
 * Archive is refused for the main store and for a store that still holds
 * stock (the same messages). Added by hand.
 */
class StockLocationWriter extends BaseWriter
{
    private const FORM = ['name', 'kind', 'address', 'notes', 'is_default'];

    protected function entity(): string
    {
        return 'stock_location';
    }

    protected function model(): string
    {
        return StockLocation::class;
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $request = FormRunner::run(StockLocationRequest::class, $data + ['is_default' => false], 'POST', [], $u);
        Stores::ensureDefault($b);

        $store = new StockLocation($request->safe()->only(['name', 'kind', 'address', 'notes']));
        $store->name = trim(preg_replace('/\s+/u', ' ', $store->name));
        $store->created_by = $u->getKey();
        $store->client_uuid = $clientUuid;
        $store->save();

        if ($request->boolean('is_default')) {
            Stores::makeDefault($store);
        }

        return $store;
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var StockLocation $record */
        // Batch 11 (M09.05): the store of goods on the way is not the phone's to change.
        if ($record->isTransit()) {
            throw SyncWriteException::invalid(['status' => __('stores.transit_locked')]);
        }

        $values = array_intersect_key($this->formValues($record), array_flip(self::FORM));
        $request = FormRunner::run(StockLocationRequest::class, array_replace($values, $data), 'PUT', ['stockLocation' => $record], $u);

        $record->fill($request->safe()->only(['name', 'kind', 'address', 'notes']));
        $record->name = trim(preg_replace('/\s+/u', ' ', $record->name));
        $record->save();

        if ($request->boolean('is_default') && ! $record->is_default && ! $record->isArchived()) {
            Stores::makeDefault($record);
        }

        return $record;
    }

    protected function archiveRecord(Business $b, User $u, Model $record, array $data): Model
    {
        /** @var StockLocation $record */
        // Batch 11 (M09.05): the store of goods on the way is not the phone's to change.
        if ($record->isTransit()) {
            throw SyncWriteException::invalid(['status' => __('stores.transit_locked')]);
        }

        if ($record->is_default) {
            throw SyncWriteException::invalid(['status' => __('stores.default_locked')]);
        }

        if (($held = Stores::itemsHeld($record)) > 0) {
            throw SyncWriteException::invalid(['status' => __('stores.has_stock', ['name' => $record->name, 'n' => Display::number($held)])]);
        }

        $record->forceFill(['status' => StockLocation::ARCHIVED, 'archived_at' => now()])->save();
        Audit::record('core.inventory.store.archived', $record, summary: __('stores.archived', ['name' => $record->name]), meta: ['via' => 'sync']);

        return $record;
    }
}
