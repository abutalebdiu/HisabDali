<?php

namespace App\Modules\Assets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33.01 The rules every asset screen shares (SRS R1 Part 3a M33.01): the
 * server-made code, the plot area in শতাংশ, archive / sell / retire only
 * when nothing running uses the asset, restore, and delete only when no
 * record refers to it. Used by the Assets pages and the Farm module's plot
 * pages. Added by hand. Every change writes its audit event (§11).
 *
 * Nothing here posts to the ledger: the purchase cost is information only
 * (BR-M33.01-04, FR-M33.01-05).
 */
class AssetRegister
{
    /**
     * Save a new asset with its code, in one transaction.
     *
     * @param  array<string, mixed>  $fields  validated core columns
     * @param  array<string, mixed>  $attributes  cast type fields (CustomFields::cast)
     */
    public static function create(string $type, array $fields, array $attributes, ?Business $business, ?string $clientUuid = null): Asset
    {
        return DB::transaction(function () use ($type, $fields, $attributes, $business, $clientUuid) {
            $asset = new Asset($fields);
            $asset->asset_type = $type;
            $asset->setAttribute('attributes', $attributes);

            if ($business) {
                $asset->business_id = $business->getKey();
            }
            if ($clientUuid) {
                $asset->client_uuid = strtolower($clientUuid);
            }

            self::clearForOwnership($asset);
            self::applyArea($asset, $business);
            // M37.01 (batch 21): one active vehicle per registration number.
            \App\Modules\Vehicles\Support\Vehicles::settle($asset);

            $asset->code = AssetCodes::next((string) $asset->business_id, $type);
            $asset->save();

            Audit::record('core.asset.asset.created', $asset, summary: __('assets.audit.created', ['code' => $asset->code, 'name' => $asset->name]));

            return $asset;
        });
    }

    /**
     * Save changes to an asset (any field except type and code).
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $attributes
     */
    public static function update(Asset $asset, array $fields, array $attributes, ?Business $business): Asset
    {
        return DB::transaction(function () use ($asset, $fields, $attributes, $business) {
            unset($fields['asset_type'], $fields['code']);
            $asset->fill($fields);
            $asset->setAttribute('attributes', $attributes);
            \App\Modules\Depreciation\Support\AssetGuard::holding($asset);

            self::clearForOwnership($asset);

            if ($asset->isDirty(['area_value', 'area_unit'])) {
                self::applyArea($asset, $business);
            }

            \App\Modules\Vehicles\Support\Vehicles::settle($asset);
            $asset->save();
            // Batch 21: read after saving; before it nothing was ever written into the change log.
            $changes = Audit::diff($asset);

            if ($changes !== []) {
                Audit::record('core.asset.asset.updated', $asset, summary: __('assets.audit.updated', ['code' => $asset->code, 'name' => $asset->name]), changes: $changes);
            }

            return $asset;
        });
    }

    /**
     * Area in শতাংশ with the factor in force on the save date (FR-M05.02-03,
     * BR-M33.01-06). A unit without a factor leaves area_dec empty; the form
     * refuses it first (MSG-M04.03-03).
     */
    public static function applyArea(Asset $asset, ?Business $business, ?string $date = null): void
    {
        if ($asset->area_value === null || $asset->area_unit === null || $asset->area_unit === '') {
            $asset->area_dec = null;
            $asset->area_factor = null;

            return;
        }

        $factor = AreaUnits::factor((string) $asset->area_unit, $business, $date);
        $asset->area_factor = $factor;
        $asset->area_dec = $factor === null ? null : AreaUnits::toDecimal((float) $asset->area_value, $factor);

        // The land type's system fields carry the same figures (Part 1 seed, M31.07).
        if ($asset->isLand()) {
            $attrs = $asset->typeAttributes();
            $attrs['area_dec'] = $asset->area_dec !== null ? (float) $asset->area_dec : null;
            $attrs['area_factor'] = $factor;
            $asset->setAttribute('attributes', array_filter($attrs, fn ($v) => $v !== null));
        }
    }

    /** Not own: no cost (FR-M33.01-05). Own: no counterparty (FR-M33.01-04). */
    private static function clearForOwnership(Asset $asset): void
    {
        if ($asset->ownership === 'own') {
            $asset->owner_party_id = null;
        } else {
            $asset->purchase_cost_paisa = null;
        }
    }

    /** True when another active asset of the type has this name (case and spaces ignored; MSG-M33.01-02). */
    public static function nameTaken(string $type, string $name, ?string $exceptId = null): bool
    {
        $wanted = Asset::normalizeName($name);

        return Asset::query()->active()->ofType($type)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'name'])
            ->contains(fn (Asset $other) => Asset::normalizeName($other->name) === $wanted);
    }

    /**
     * What uses the asset now, as lines for MSG-M33.01-05: running
     * operations (crop cycles, trips, bookings ...), active or paused
     * schedules, such as a plot's lease rent (BR-M33.01-05). Empty = free.
     *
     * @return list<string>
     */
    public static function uses(Asset $asset): array
    {
        // M30.02 (batch 25): an animal that is alive is closed on its own page.
        // M50.01 (batch 31): a flat in use on the page of flats.
        $uses = [...\App\Modules\Livestock\Support\Units::holding($asset), ...\App\Modules\Flats\Support\Flats::holding($asset),
            // M55.01 (batch 33): a house or unit of a landlord on its own page too.
            ...\App\Modules\Properties\Support\Houses::holding($asset),
            // M69.01 (batch 41): a room of a hotel on its own page.
            ...\App\Modules\HotelRooms\Support\Rooms::holding($asset),
            // M68.05 (batch 41): a thing of a decorator on its own page.
            ...\App\Modules\EventGears\Support\Gears::holding($asset)];
        $id = (string) $asset->getKey();

        if (Schema::hasTable('operations') && Schema::hasColumn('operations', 'asset_id')) {
            $closed = (array) config('hisabdali.assets.closed_operation_statuses');
            foreach (DB::table('operations')->where('asset_id', $id)->whereNotIn('status', $closed)->limit(5)->get() as $op) {
                $uses[] = trim(($op->code ?? '').' '.($op->title ?? '')).' ('.__('assets.uses.status', ['status' => $op->status ?? '']).')';
            }
        }

        if (Schema::hasTable('schedules') && Schema::hasColumn('schedules', 'asset_id')) {
            $open = (array) config('hisabdali.assets.open_schedule_statuses');
            // Batch 21: service dates (M33.03) stop with the asset, they do not hold it back.
            $count = DB::table('schedules')->where('asset_id', $id)->whereIn('status', $open)->whereNotIn('schedule_type', ['asset_service', ...\App\Modules\RegularDues\Support\DuePlans::BY_ASSET])->count();
            if ($count > 0) {
                $uses[] = __('assets.uses.schedules', ['n' => Display::number($count)]);
            }
        }

        return $uses;
    }

    /**
     * How many records refer to the asset (FR-M33.01-07): every table with
     * an asset_id column (operations, activities, journal lines, stock,
     * labour, lease rent schedules ...) and the asset's papers. Plot photos do not
     * count: they go with the asset (FR-M05.04-12).
     */
    public static function references(Asset $asset): int
    {
        $id = (string) $asset->getKey();
        $total = Document::query()->withoutGlobalScope('business')
            ->where('documentable_type', 'asset')->where('documentable_id', $id)
            ->where('kind', '!=', Document::PHOTO)->count();

        foreach (self::referencingTables() as $table) {
            $total += DB::table($table)->where('asset_id', $id)->count();
        }

        return $total;
    }

    /** Tables with an asset_id column, found in the database so later modules count too. @return list<string> */
    public static function referencingTables(): array
    {
        if (DB::getDriverName() === 'pgsql') {
            $rows = DB::select("SELECT DISTINCT table_name FROM information_schema.columns WHERE column_name = 'asset_id' AND table_schema = current_schema()");

            return array_values(array_filter(array_map(fn ($r) => (string) $r->table_name, $rows), fn ($t) => $t !== 'assets'));
        }

        return array_values(array_filter(
            ['operations', 'activities', 'schedules', 'journal_lines', 'stock_locations', 'stock_movements', 'harvests', 'machine_uses', 'labour_entries'],
            fn ($t) => Schema::hasTable($t) && Schema::hasColumn($t, 'asset_id'),
        ));
    }

    /**
     * Archive, sell or retire (BR-M33.01-05). Refused while something
     * running uses it (MSG-M33.01-05). The reason is required for sold and
     * retired (config hisabdali.assets.reason_required).
     */
    public static function changeStatus(Asset $asset, string $status, ?string $reason, ?string $on = null): Asset
    {
        if (! in_array($status, [Asset::SOLD, Asset::RETIRED, Asset::ARCHIVED], true) || ! $asset->isActive()) {
            throw new AssetRuleException(__('assets.not_active'));
        }

        // M33.05 (batch 25): an asset whose cost stands in the books goes on the page of depreciation.
        \App\Modules\Depreciation\Support\AssetGuard::leaving($asset, $status);
        $uses = self::uses($asset);

        if ($uses !== []) {
            throw new AssetRuleException(__('assets.in_use', ['name' => $asset->name, 'uses' => implode(', ', $uses)]));
        }

        return DB::transaction(function () use ($asset, $status, $reason, $on) {
            $old = $asset->status;
            $asset->forceFill([
                'status' => $status,
                'status_reason' => $reason,
                'status_on' => $on ?? Carbon::now('Asia/Dhaka')->toDateString(),
                'archived_at' => now(),
            ])->save();

            Audit::record('core.asset.asset.'.($status === Asset::ARCHIVED ? 'archived' : $status), $asset,
                summary: __('assets.audit.'.$status, ['code' => $asset->code, 'name' => $asset->name]),
                changes: ['status' => [$old, $status]],
                meta: array_filter(['reason' => $reason, 'on' => $on]));
            // M33.03, M33.04 (batch 21): no more services, and nobody has it any more.
            \App\Modules\AssetCare\Support\AssetServices::assetClosed($asset);
            \App\Modules\AssetCare\Support\Holders::assetClosed($asset);
            // M37.03 (batch 21): nobody drives a vehicle that is gone.
            \App\Modules\Drivers\Support\Duties::vehicleGone($asset, $asset->status_on->toDateString());

            return $asset;
        });
    }

    /** Back to active (any time, §6), unless another active asset of the type took the name. */
    public static function restore(Asset $asset): Asset
    {
        if ($asset->isActive()) {
            return $asset;
        }

        \App\Modules\Depreciation\Support\AssetGuard::returning($asset);

        if (self::nameTaken($asset->asset_type, $asset->name, (string) $asset->getKey())) {
            throw new AssetRuleException(__('assets.name_exists', ['name' => $asset->name, 'type' => $asset->typeLabel()]));
        }

        return DB::transaction(function () use ($asset) {
            $old = $asset->status;
            $asset->forceFill(['status' => Asset::ACTIVE, 'status_reason' => null, 'status_on' => null, 'archived_at' => null]);
            \App\Modules\Vehicles\Support\Vehicles::settle($asset);
            $asset->save();
            Audit::record('core.asset.asset.restored', $asset, summary: __('assets.audit.restored', ['code' => $asset->code, 'name' => $asset->name]), changes: ['status' => [$old, Asset::ACTIVE]]);

            return $asset;
        });
    }

    /**
     * Hard delete of an asset nothing refers to (FR-M33.01-07); its photos
     * go with it (FR-M05.04-12). Otherwise MSG-M33.01-06.
     */
    public static function delete(Asset $asset): void
    {
        if (self::references($asset) > 0) {
            throw new AssetRuleException(__('assets.delete_blocked'));
        }

        DB::transaction(function () use ($asset) {
            $photos = Document::forOwner($asset)->get();

            foreach ($photos as $photo) {
                DocumentStore::removeFile($photo);
                $photo->delete();
            }

            Audit::record('core.asset.asset.deleted', $asset,
                summary: __('assets.audit.deleted', ['code' => $asset->code, 'name' => $asset->name]),
                meta: ['code' => $asset->code, 'asset_type' => $asset->asset_type, 'photos' => $photos->count()]);

            $asset->delete();
        });
    }
}
