<?php

namespace App\Modules\Flats\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M50.01 The flats of a building; the only writer of flats. Each is an asset
 * of M33 (type flat, made and put away through AssetRegister), so what a flat
 * pays hangs on the flat and not on who lives there. Who owns or rents it is
 * FlatPeople's.
 *
 * Whoever writes flats, their people or their charges waits for lock().
 * Added by hand (batch 31).
 */
final class Flats
{
    /** Flats in use, by block, floor and number, with the people of now. @return Collection<int, Flat> */
    public static function active(Business $business): Collection
    {
        return self::sorted(self::query($business)->active()->with('peopleNow.party')->get());
    }

    /** Flats put away. @return Collection<int, Flat> */
    public static function away(Business $business): Collection
    {
        return self::sorted(self::query($business)->whereNotNull('archived_at')->with('people.party')->get());
    }

    /** id => "A-3 · রহিম উদ্দিন" for a picker; $keep stays in it although put away. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $all = self::active($business);

        if ($keep !== null && ! $all->contains(fn (Flat $f) => (string) $f->getKey() === $keep) && ($one = self::find($business, $keep)) !== null) {
            $all = $all->push($one);
        }

        return $all->mapWithKeys(fn (Flat $f) => [(string) $f->getKey() => $f->label().(($who = self::owner($f)) === null ? '' : ' · '.$who->name)])->all();
    }

    /** A flat of this business, also one put away, or null. */
    public static function find(Business $business, ?string $id): ?Flat
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->with('peopleNow.party')->find($id) : null;
    }

    /** The owner of now; of two the first one. */
    public static function owner(Flat $flat): ?Party
    {
        return self::who($flat, FlatPerson::OWNER);
    }

    public static function tenant(Flat $flat): ?Party
    {
        return self::who($flat, FlatPerson::TENANT);
    }

    /** Who pays the charge: the tenant where the flat says so and there is one, else the owner. */
    public static function payer(Flat $flat): ?Party
    {
        return ($flat->payer === FlatPerson::TENANT ? self::tenant($flat) : null) ?? self::owner($flat);
    }

    /**
     * Everybody who owns or rents a flat now, in the order of the flats.
     *
     * @return Collection<int, object{flat: Flat, party: Party, kind: string, from: ?CarbonImmutable, sms_ok: bool, row: FlatPerson}>
     */
    public static function people(Business $business): Collection
    {
        return self::active($business)->flatMap(fn (Flat $flat) => $flat->peopleNow->sortBy(fn (FlatPerson $p) => $p->kind)->map(fn (FlatPerson $p) => (object) [
            'flat' => $flat, 'party' => $p->party, 'kind' => (string) $p->kind, 'from' => $p->from_on === null ? null : CarbonImmutable::parse($p->from_on), 'sms_ok' => (bool) $p->sms_ok, 'row' => $p,
        ])->values())->values()->toBase();
    }

    // ------------------------------------------------------------------ writing

    /**
     * @param  array<string, mixed>  $data  block, floor, number, sq_ft, parking, state, payer, note
     *
     * @throws FlatException number, there, too_many
     */
    public static function add(Business $business, array $data, string $userId): Flat
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $flat = self::make($business, $data, $userId);
            self::log('created', $flat);

            return $flat;
        });
    }

    /**
     * Many in one go, all or none. A number that is there already is left out
     * when the form is sent twice; the caller shows how many were made.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, Flat> the new ones
     *
     * @throws FlatException nothing, twice, too_many
     */
    public static function many(Business $business, array $rows, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $rows, $userId) {
            self::lock($business);
            $rows = array_values(array_filter($rows, fn (array $r) => trim((string) ($r['number'] ?? '')) !== ''));
            $rows === [] && throw new FlatException('nothing', [], 'rows');
            $have = self::query($business)->active()->get()->mapWithKeys(fn (Flat $f) => [$f->block_key.'|'.$f->number_key => true])->all();
            $seen = [];
            $made = collect();

            foreach ($rows as $row) {
                $key = self::key($row['block'] ?? null).'|'.self::key($row['number']);
                isset($seen[$key]) && throw new FlatException('twice', ['number' => Display::digits((string) $row['number'])], 'rows');
                $seen[$key] = true;
                isset($have[$key]) || $made->push(self::make($business, $row, $userId));
            }

            $made->isEmpty() || Audit::record('community.building.flat.many', $business, summary: __('flats.audit.many', ['n' => Display::number($made->count())], 'bn'), meta: ['flats' => $made->count()], business: $business);

            return $made;
        });
    }

    /** @param array<string, mixed> $data @throws FlatException number, there, no_tenant */
    public static function update(Flat $flat, array $data): Flat
    {
        return DB::transaction(function () use ($flat, $data) {
            [$business, $row] = self::fresh($flat);
            self::fill($business, $row, $data);
            $fields = array_values(array_diff(array_keys($row->getDirty()), ['block_key', 'number_key']));

            if ($fields === []) {
                return $row;
            }

            $row->save();
            $asset = $row->asset;
            $asset->name === self::assetName($row) || AssetRegister::update($asset, ['name' => self::assetName($row)], $asset->typeAttributes(), $business);
            self::log('updated', $row, ['fields' => $fields]);

            return $row;
        });
    }

    /**
     * Out of the lists: the building has no such flat any more, or it was
     * written by mistake. Only when nothing is owed or paid ahead; its charge
     * and its people end with it.
     *
     * @throws FlatException away, owes, ahead
     */
    public static function putAway(Flat $flat, string $reason, string $userId): Flat
    {
        return DB::transaction(function () use ($flat, $reason, $userId) {
            [$business, $row] = self::fresh($flat);
            $row->isActive() || throw new FlatException('away', ['flat' => $row->label()], 'reason');
            \App\Modules\FlatCharges\Support\Rates::closing($business, $row);

            foreach ($row->peopleNow()->get() as $person) {
                FlatPeople::out($person, FlatSettings::today(), $reason, $userId);
            }

            // First the row: AssetRegister asks holding(), and a flat in use is closed only here.
            $row->forceFill(['archived_at' => now()])->save();
            AssetRegister::changeStatus($row->asset, Asset::ARCHIVED, $reason, FlatSettings::today());
            self::log('put_away', $row, ['reason' => $reason]);

            return $row;
        });
    }

    /** Into use again; owner and charge are written anew. @throws FlatException there */
    public static function back(Flat $flat): Flat
    {
        return DB::transaction(function () use ($flat) {
            [$business, $row] = self::fresh($flat);

            if ($row->isActive()) {
                return $row;
            }

            self::free($business, $row);
            AssetRegister::restore($row->asset);
            $row->forceFill(['archived_at' => null, 'state' => Flat::EMPTY, 'payer' => FlatPerson::OWNER])->save();
            self::log('back', $row);

            return $row;
        });
    }

    /** For AssetRegister::uses(): a flat in use is put away on its own page, not on the page of assets. @return list<string> */
    public static function holding(Asset $asset): array
    {
        return $asset->asset_type === Flat::ASSET && Flat::query()->withoutGlobalScope('business')->active()->whereKey($asset->getKey())->exists() ? [(string) __('flats.asset_in_use')] : [];
    }

    /** One writer at a time in a building; inside the caller's transaction, before any row is locked. */
    public static function lock(Business $business): void
    {
        // The same one as the people: an owner is a member of CommunityPeople.
        People::lock($business);
    }

    /** "A - 3", "a3" and "এ৩"... : letters and digits only, for "is that the same flat". */
    public static function key(mixed $words): string
    {
        return mb_substr(mb_strtolower((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', (string) BanglaInput::digits((string) $words))), 0, 20);
    }

    /** By block, floor and number, as people count: A2 before A10. @param Collection<int, Flat> $flats @return Collection<int, Flat> */
    public static function sorted(Collection $flats): Collection
    {
        return $flats->sort(fn (Flat $a, Flat $b) => strnatcasecmp((string) $a->block, (string) $b->block) ?: ($a->floor ?? 999) <=> ($b->floor ?? 999) ?: strnatcasecmp((string) $a->number, (string) $b->number))->values();
    }

    // ------------------------------------------------------------------ steps

    private static function who(Flat $flat, string $kind): ?Party
    {
        return $flat->peopleNow->first(fn (FlatPerson $p) => $p->kind === $kind)?->party;
    }

    /** @param array<string, mixed> $data */
    private static function make(Business $business, array $data, string $userId): Flat
    {
        $most = (int) FlatSettings::get('flats_max');
        self::query($business)->active()->count() < $most || throw new FlatException('too_many', ['n' => Display::number($most)], 'number');
        $flat = new Flat;
        $flat->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
        self::fill($business, $flat, $data);
        $asset = AssetRegister::create(Flat::ASSET, ['name' => self::assetName($flat), 'ownership' => 'own'], [], $business);
        $flat->forceFill(['asset_id' => (string) $asset->getKey()])->save();

        return $flat->setRelation('asset', $asset);
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, Flat $flat, array $data): void
    {
        $given = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), array_intersect_key($data, array_flip(['block', 'floor', 'number', 'sq_ft', 'parking', 'state', 'payer', 'note'])));

        foreach (['block', 'number'] as $k) {
            isset($given[$k]) && $given[$k] = (string) BanglaInput::digits((string) $given[$k]);
        }

        $flat->forceFill(array_filter($given, fn ($v, $k) => $v !== null || ! in_array($k, ['number', 'state', 'payer'], true), ARRAY_FILTER_USE_BOTH));
        $flat->forceFill(['block_key' => self::key($flat->block), 'number_key' => self::key($flat->number)]);
        $flat->number_key === '' && throw new FlatException('number', [], 'number');
        $flat->isDirty(['block_key', 'number_key']) && self::free($business, $flat);
    }

    private static function free(Business $business, Flat $flat): void
    {
        self::query($business)->active()->where('block_key', $flat->block_key)->where('number_key', $flat->number_key)->when($flat->exists, fn ($q) => $q->whereKeyNot($flat->getKey()))->exists()
            && throw new FlatException('there', ['number' => $flat->label()], 'number');
    }

    private static function assetName(Flat $flat): string
    {
        return mb_substr(__('flats.asset_name', ['flat' => ($flat->block === null ? '' : $flat->block.', ').$flat->number], 'bn'), 0, 120);
    }

    /** @return array{0: Business, 1: Flat} */
    private static function fresh(Flat $flat): array
    {
        $business = Business::query()->findOrFail($flat->business_id);
        self::lock($business);

        return [$business, Flat::query()->withoutGlobalScope('business')->whereKey($flat->getKey())->lockForUpdate()->firstOrFail()];
    }

    private static function query(Business $business): Builder
    {
        return Flat::query()->withoutGlobalScope('business')->where('flats.business_id', $business->getKey());
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, Flat $flat, array $meta = []): void
    {
        Audit::record('community.building.flat.'.$what, $flat, summary: __('flats.audit.'.$what, ['flat' => $flat->label()], 'bn'), meta: $meta, business: (string) $flat->business_id);
    }
}
