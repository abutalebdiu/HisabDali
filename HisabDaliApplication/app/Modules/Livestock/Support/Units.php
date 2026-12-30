<?php

namespace App\Modules\Livestock\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 Animals, groups and ponds: the only writer of livestock_units. The
 * asset is made and changed through AssetRegister (M33.01).
 *
 * For other pages: holders() lists what can take feed, a cost or a sale (an
 * animal that is alive, a batch or cycle that runs), resolve() reads a chosen
 * one back, dims() says what goes on the voucher. Added by hand (batch 25).
 */
final class Units
{
    /**
     * $data: form_key, form (animal|group|pond), kind, name, asset_id (a pond
     * or group of the asset register that is not here yet), tag, sex, breed,
     * colour, born_on, born_about, mother_unit_id, got (bought|born|had),
     * got_on, ownership (own|lease), owner_party_id, lease_to, water_area
     * (decimals), depth_ft, notes, photo_path, owner (module whose page made
     * it: the first row of an animal is then taken back only there).
     *
     * An animal has one head from its first day; a group or pond gets its
     * heads with its first batch (Batches::open).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException kind, name_taken, asset_taken, mother, day_future
     */
    public static function create(Business $business, array $data, ?string $userId): LivestockUnit
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            // Two forms of one business wait for each other: the same form twice, or the same name.
            DB::table('businesses')->where('id', $business->getKey())->lock(\App\Modules\Ledger\Support\BooksLock::MODE)->first();
            $again = LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $form = (string) $data['form'];

            if (! in_array($data['kind'], LivestockSettings::kinds($form), true)) {
                throw new LivestockException('kind_of', [], 'kind');
            }
            if ($data['got_on'] > LivestockSettings::today()) {
                throw new LivestockException('day_future', [], 'got_on');
            }

            self::mother($business, $data['mother_unit_id'] ?? null, null);
            $asset = filled($data['asset_id'] ?? null) ? self::adopt($business, $form, (string) $data['asset_id']) : null;

            if ($asset === null) {
                $type = LivestockUnit::ASSET_TYPES[$form];
                self::nameFree($type, (string) $data['name'], null);
                $lease = $form === LivestockUnit::POND && ($data['ownership'] ?? 'own') === 'lease';
                $asset = AssetRegister::create($type, [
                    'name' => $data['name'], 'ownership' => $lease ? 'lease' : 'own', 'owner_party_id' => $lease ? $data['owner_party_id'] : null, 'purchase_date' => $data['got'] === 'bought' ? $data['got_on'] : null, 'notes' => $data['notes'] ?? null,
                ], self::water($form, $data, []), $business);
            }

            $unit = new LivestockUnit;
            $unit->forceFill(['business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'form_key' => $data['form_key'], 'form' => $form, 'kind' => $data['kind'], 'got' => $data['got'], 'got_on' => $data['got_on'],
                'photo_path' => $data['photo_path'] ?? null, 'created_by' => $userId] + self::own($form, $data))->save();
            $unit->setRelation('asset', $asset);
            Audit::record('agri.livestock.unit.created', $unit, summary: self::said('created', $unit), business: $business);

            if ($unit->isAnimal()) {
                Heads::put($unit, 1, (string) $data['got'], (string) $data['got_on'], $userId, ['owner' => $data['owner'] ?? null]);
            }

            return $unit;
        });
    }

    /**
     * Name, facts and picture; form, kind and the first day stay.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockException name_taken, mother
     */
    public static function update(LivestockUnit $unit, array $data): LivestockUnit
    {
        return DB::transaction(function () use ($unit, $data) {
            $row = Heads::lock($unit);
            $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($row->asset_id);
            $business = Business::query()->findOrFail($row->business_id);
            self::mother($business, $data['mother_unit_id'] ?? null, (string) $row->getKey());
            self::nameFree($asset->asset_type, (string) $data['name'], (string) $asset->getKey());
            $fields = ['name' => $data['name'], 'notes' => $data['notes'] ?? null];

            if ($row->isPond()) {
                $lease = ($data['ownership'] ?? 'own') === 'lease';
                $fields += ['ownership' => $lease ? 'lease' : 'own', 'owner_party_id' => $lease ? $data['owner_party_id'] : null];
            }

            AssetRegister::update($asset, $fields, self::water($row->form, $data, $asset->typeAttributes()), $business);
            $row->forceFill(self::own($row->form, $data) + (array_key_exists('photo_path', $data) ? ['photo_path' => $data['photo_path']] : []))->save();
            $row->setRelation('asset', $asset);
            $changes = Audit::diff($row);

            if ($changes !== []) {
                Audit::record('agri.livestock.unit.updated', $row, summary: self::said('updated', $row), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Another picture on the list, or none; the file itself is the caller's (DairyCows\Support\CowPhotos, batch 35). */
    public static function cover(LivestockUnit $unit, ?string $path): void
    {
        DB::transaction(fn () => Heads::lock($unit)->forceFill(['photo_path' => $path])->save());
        $unit->setRawAttributes(['photo_path' => $path] + $unit->getAttributes(), true);
    }

    /**
     * What can take feed, a cost or a sale now: each animal that is alive and
     * each running batch or cycle. "key" goes into a form and back to resolve().
     *
     * @return Collection<string, object{key: string, unit: LivestockUnit, batch: ?LivestockBatch, label: string, alive: int, heads: HeadCount}>
     */
    public static function holders(Business $business): Collection
    {
        $units = LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $business->getKey())->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->where('assets.status', Asset::ACTIVE)
            ->orderBy('assets.name')->orderBy('assets.code')->select('livestock_units.*')->with('asset')->get()->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());
        $batches = LivestockBatch::query()->withoutGlobalScope('business')->whereIn('livestock_unit_id', $units->keys())->running()->with('operation')->orderBy('created_at')->get()->groupBy('livestock_unit_id');
        $animals = Heads::many('livestock_unit_id', $units->filter->isAnimal()->keys()->all());
        $flocks = Heads::many('livestock_batch_id', $batches->flatten(1)->map(fn (LivestockBatch $b) => (string) $b->getKey())->all());
        $out = collect();

        foreach ($units as $id => $unit) {
            if ($unit->isAnimal()) {
                $heads = $animals[$id] ?? new HeadCount;
                $heads->alive < 1 || $out->put('u-'.$id, (object) ['key' => 'u-'.$id, 'unit' => $unit, 'batch' => null, 'label' => $unit->label(), 'alive' => $heads->alive, 'heads' => $heads]);

                continue;
            }

            foreach ($batches[$id] ?? [] as $batch) {
                $key = 'b-'.$batch->getKey();
                $heads = $flocks[(string) $batch->getKey()] ?? new HeadCount(estimated: $unit->isPond());
                $out->put($key, (object) ['key' => $key, 'unit' => $unit, 'batch' => $batch->setRelation('unit', $unit), 'label' => $unit->asset->name.': '.$batch->operation->title, 'alive' => $heads->alive, 'heads' => $heads]);
            }
        }

        return $out;
    }

    /** holders() for a select. @return array<string, string> key => label */
    public static function options(Business $business): array
    {
        return self::holders($business)->map(fn (object $h) => $h->label)->all();
    }

    /**
     * A key of holders() (or "u-<id>" of a pond or group itself) back to its rows, of this business only.
     *
     * @return array{0: LivestockUnit, 1: ?LivestockBatch}|null
     */
    public static function resolve(Business $business, ?string $key): ?array
    {
        if (! is_string($key) || preg_match('/^([ub])-([0-9a-f-]{36})$/i', $key, $m) !== 1 || ! \Illuminate\Support\Str::isUuid($m[2])) {
            return null;
        }

        if ($m[1] === 'u') {
            $unit = LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('asset')->find($m[2]);

            return $unit === null ? null : [$unit, null];
        }

        $batch = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['unit.asset', 'operation'])->find($m[2]);

        return $batch === null ? null : [$batch->unit, $batch];
    }

    /** The same key from the rows. */
    public static function key(LivestockUnit $unit, ?LivestockBatch $batch = null): string
    {
        return $batch !== null ? 'b-'.$batch->getKey() : 'u-'.$unit->getKey();
    }

    /**
     * For the header of an expense or income voucher (CategoryVouchers): of a
     * batch only the operation goes in, the ledger line then gets the asset by
     * itself; of an animal or an empty pond the asset. In the ledger a line of
     * a batch so carries both.
     *
     * @return array{asset_id?: string, operation_id?: string}
     */
    public static function dims(LivestockUnit $unit, ?LivestockBatch $batch = null): array
    {
        return $batch !== null ? ['operation_id' => (string) $batch->operation_id] : ['asset_id' => (string) $unit->asset_id];
    }

    /** For AssetRegister::uses(): an animal that is alive is closed here (sold, dead), not on the page of assets. @return list<string> */
    public static function holding(Asset $asset): array
    {
        if ($asset->asset_type !== 'animal') {
            return [];
        }

        $unit = LivestockUnit::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->first();

        return $unit !== null && Heads::of($unit)->alive > 0 ? [(string) __('livestock.asset_in_use')] : [];
    }

    /**
     * An animal added by mistake: its first row is taken back and it goes out
     * of the lists. Only while nothing else was written for it.
     *
     * @throws LivestockException has_records, from_books
     */
    public static function remove(LivestockUnit $unit, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($unit, $reason, $userId) {
            $row = Heads::lock($unit);
            $records = LivestockRecord::query()->withoutGlobalScope('business')->standing()->where('livestock_unit_id', $row->getKey())->get();

            if (! $row->isAnimal() || $records->count() !== 1 || $records->first()->kind !== LivestockRecord::IN) {
                throw new LivestockException('has_records', [], 'reason');
            }
            // Batch 35: nor while the money it was bought for stands in the books.
            if ($records->first()->detail('owner') !== null || DB::table('livestock_trades')->where('livestock_unit_id', $row->getKey())->whereNull('undone_at')->exists()) {
                throw new LivestockException('from_books', [], 'reason');
            }

            Heads::undo($records->first(), $reason, $userId);
        });
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array<string, mixed> columns of the unit that the form sets */
    private static function own(string $form, array $data): array
    {
        $keep = match ($form) {
            LivestockUnit::ANIMAL => ['tag', 'sex', 'breed', 'colour', 'born_on', 'mother_unit_id'],
            LivestockUnit::GROUP => ['breed'],
            default => ['lease_to'],
        };
        $out = [];

        foreach (['tag', 'sex', 'breed', 'colour', 'born_on', 'mother_unit_id', 'lease_to'] as $field) {
            $out[$field] = in_array($field, $keep, true) ? (($data[$field] ?? null) ?: null) : null;
        }

        $out['born_about'] = $out['born_on'] !== null && (bool) ($data['born_about'] ?? false);

        if ($form === LivestockUnit::POND && ($data['ownership'] ?? 'own') !== 'lease') {
            $out['lease_to'] = null;
        }

        return $out;
    }

    /** Area and depth of a pond, in the fields the asset register has for them. @param array<string, mixed> $data @param array<string, mixed> $old @return array<string, mixed> */
    private static function water(string $form, array $data, array $old): array
    {
        if ($form !== LivestockUnit::POND) {
            return $old;
        }

        foreach (['water_area' => 'water_area', 'depth_ft' => 'avg_depth_ft'] as $from => $to) {
            if (filled($data[$from] ?? null)) {
                $old[$to] = (float) $data[$from];
            } elseif (array_key_exists($from, $data)) {
                unset($old[$to]);
            }
        }

        return $old;
    }

    private static function adopt(Business $business, string $form, string $assetId): Asset
    {
        $asset = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->ofType(LivestockUnit::ASSET_TYPES[$form])->whereKey($assetId)->lockForUpdate()->first();

        if ($asset === null || LivestockUnit::query()->withoutGlobalScope('business')->where('asset_id', $assetId)->exists()) {
            throw new LivestockException('asset_taken', [], 'asset_id');
        }

        return $asset;
    }

    /** The mother is another female (or unsaid) animal of this business and not a young one of this animal. */
    private static function mother(Business $business, ?string $motherId, ?string $ownId): void
    {
        $id = $motherId;

        for ($i = 0; $id !== null && $id !== '' && $i < 20; $i++) {
            $row = LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form', LivestockUnit::ANIMAL)->find($id);

            if ($row === null || $id === $ownId || ($i === 0 && $row->sex === 'male')) {
                throw new LivestockException('mother', [], 'mother_unit_id');
            }

            $id = $row->mother_unit_id;
        }
    }

    private static function nameFree(string $type, string $name, ?string $exceptId): void
    {
        // nameTaken() reads the open business; seeders have none open.
        if (\App\Support\Access\CurrentBusiness::id() !== null && AssetRegister::nameTaken($type, $name, $exceptId)) {
            throw new LivestockException('name_taken', ['name' => $name], 'name');
        }
    }

    private static function said(string $what, LivestockUnit $unit): string
    {
        return (string) __('livestock.audit.'.$what, ['who' => $unit->label()], 'bn');
    }
}
