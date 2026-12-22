<?php

namespace App\Modules\Vehicles\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Assets\Support\AssetTypes;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Vehicles\Models\VehicleDetail;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M37.01 Vehicles: assets of type "vehicle". AssetRegister writes the asset
 * (code, ownership, closing, change log), this class what the vehicle pages
 * keep next to it (vehicle_details), and it watches that a registration
 * number is there once among the active vehicles of a business, whichever
 * page or phone wrote it (settle(), called by AssetRegister). Added by hand
 * (batch 21).
 */
final class Vehicles
{
    public const TYPE = 'vehicle';

    /** Active vehicles of a business. @return Builder<Asset> */
    public static function query(Business|string $business): Builder
    {
        return Asset::query()->withoutGlobalScope('business')->where('assets.business_id', $business instanceof Business ? $business->getKey() : $business)
            ->ofType(self::TYPE)->active();
    }

    /** "সিএনজি ঢাকা থ ১১-২৩৪৫"; without a number the kind and its name. */
    public static function label(Asset $vehicle): string
    {
        $kind = self::kindOf($vehicle);
        $what = $kind === 'other' ? '' : self::kindLabel($kind);
        $reg = self::regOf($vehicle);

        if ($reg !== null) {
            return trim($what.' '.Display::digits($reg));
        }

        return mb_stripos((string) $vehicle->name, $what) !== false || $what === '' ? (string) $vehicle->name : $what.' '.$vehicle->name;
    }

    public static function kindOf(Asset $vehicle): string
    {
        return (string) ($vehicle->typeAttribute('vehicle_kind') ?: 'other');
    }

    public static function regOf(Asset $vehicle): ?string
    {
        $reg = $vehicle->typeAttribute('reg_no');

        return is_string($reg) && trim($reg) !== '' ? trim($reg) : null;
    }

    public static function kindLabel(string $kind, ?string $locale = null): string
    {
        $name = __('vehicles.kinds.'.$kind, [], $locale);

        return $name !== 'vehicles.kinds.'.$kind ? $name : (string) (self::kinds()[$kind] ?? $kind);
    }

    /** Kinds to choose from; one an admin added to the asset's field comes along. @return array<string, string> */
    public static function kinds(): array
    {
        $kinds = [];

        foreach (VehicleSettings::KINDS as $kind) {
            $kinds[$kind] = (string) __('vehicles.kinds.'.$kind);
        }

        return $kinds + (AssetTypes::fields(self::TYPE, null)->get('vehicle_kind')?->options() ?? []);
    }

    /** By name, code, or a part of the number in Bangla or English. */
    public static function search(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $key = RegNo::key($term);
        $like = fn (string $text) => '%'.addcslashes(mb_strtolower($text), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(assets.name) like ?', [$like($term)])
            ->orWhereRaw('lower(assets.code) like ?', [$like((string) BanglaInput::digits($term))])
            ->when($key !== null, fn (Builder $k) => $k->orWhereRaw('lower(assets.reg_key) like ?', [$like((string) $key)])));
    }

    /** Another active vehicle of the business with this number, or null. */
    public static function withNumber(string $businessId, ?string $reg, ?string $exceptId = null): ?Asset
    {
        $key = RegNo::key($reg);

        return $key === null ? null : self::query($businessId)->where('assets.reg_key', $key)->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))->orderBy('assets.created_at')->first();
    }

    /**
     * The key of the number, before AssetRegister saves the row, inside its
     * transaction. One that was there twice before batch 21 stays as it is
     * until its number is changed.
     *
     * @throws AssetRuleException
     */
    public static function settle(Asset $asset): void
    {
        if ($asset->asset_type !== self::TYPE) {
            return;
        }

        $businessId = (string) ($asset->business_id ?? \App\Support\Access\CurrentBusiness::id());
        $reg = self::regOf($asset);
        $key = RegNo::key($reg);
        $kept = $asset->exists && $asset->getOriginal('status') === Asset::ACTIVE && $asset->getOriginal('reg_key') === $key;
        $double = (bool) $asset->getOriginal('reg_double');
        $asset->forceFill(['reg_key' => $key, 'reg_double' => false]);

        if ($key === null || ! $asset->isActive()) {
            return;
        }

        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['vehicles.reg.'.$businessId]);

        if (($other = self::withNumber($businessId, $reg, $asset->exists ? (string) $asset->getKey() : null)) === null) {
            return;
        }

        if ($kept) {
            $asset->reg_double = $double;

            return;
        }

        throw new AssetRuleException(__('vehicles.errors.reg_taken', ['number' => Display::digits((string) $reg), 'name' => $other->label()]));
    }

    /**
     * Those of a list whose number another active vehicle has too (only old data can).
     *
     * @param  iterable<Asset>  $vehicles
     * @return array<string, true> by id
     */
    public static function doubles(string $businessId, iterable $vehicles): array
    {
        $keys = collect($vehicles)->pluck('reg_key')->filter()->unique()->values()->all();
        $twice = $keys === [] ? [] : self::query($businessId)->whereIn('assets.reg_key', $keys)->groupBy('assets.reg_key')->havingRaw('count(*) > 1')->pluck('assets.reg_key')->all();

        return collect($vehicles)->filter(fn (Asset $a) => $a->reg_key !== null && in_array($a->reg_key, $twice, true))->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => true])->all();
    }

    /**
     * Add or change a vehicle. What the form does not have (place, other
     * fields of the asset) stays as it was.
     *
     * @param  array<string, mixed>  $data  as VehicleRequest::details(); engine_no and chassis_no left out stay
     *
     * @throws AssetRuleException
     */
    public static function save(Business $business, ?Asset $vehicle, array $data, ?UploadedFile $photo = null): Asset
    {
        return DB::transaction(function () use ($business, $vehicle, $data, $photo) {
            $attributes = $vehicle?->typeAttributes() ?? [];
            $attributes['vehicle_kind'] = $data['vehicle_kind'];
            $attributes['reg_no'] = RegNo::clean($data['reg_no'] ?? null);
            $attributes = array_filter($attributes, fn ($v) => $v !== null);
            $fields = array_intersect_key($data, array_flip(['name', 'ownership', 'owner_party_id', 'purchase_date', 'purchase_cost_paisa', 'notes']));

            $vehicle = $vehicle === null
                ? AssetRegister::create(self::TYPE, $fields, $attributes, $business)
                : AssetRegister::update($vehicle, $fields, $attributes, $business);

            $detail = VehicleDetail::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->lockForUpdate()->first();
            $new = $detail === null;
            $detail ??= (new VehicleDetail)->forceFill(['id' => $vehicle->getKey(), 'business_id' => $business->getKey()]);
            $detail->forceFill(array_intersect_key($data, array_flip(['brand', 'model', 'made_year', 'colour', 'fuel', 'engine_no', 'chassis_no', 'seats', 'load_kg', 'route', 'stand'])));
            $detail->save();
            $changes = Audit::diff($detail);
            $numbers = array_keys(array_intersect_key($detail->getChanges(), array_flip(['engine_no', 'chassis_no'])));

            if (! $new && ($changes !== [] || $numbers !== [])) {
                // The engine and chassis numbers themselves are not written into the log, only that they changed.
                Audit::record('transport.vehicle.vehicle.updated', $vehicle, summary: __('vehicles.audit.updated', ['name' => self::label($vehicle)], 'bn'), changes: $changes, meta: array_filter(['numbers' => $numbers]), business: $business);
            }

            if ($photo !== null) {
                DocumentStore::store($photo, $vehicle, ['kind' => Document::PHOTO], $business);
            }

            return $vehicle;
        });
    }

    public static function detail(Asset $vehicle): VehicleDetail
    {
        return VehicleDetail::query()->withoutGlobalScope('business')->whereKey($vehicle->getKey())->first() ?? (new VehicleDetail)->forceFill(['id' => $vehicle->getKey(), 'business_id' => $vehicle->business_id]);
    }
}
