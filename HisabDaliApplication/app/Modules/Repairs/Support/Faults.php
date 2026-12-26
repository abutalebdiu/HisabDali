<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Repairs\Models\RepairFault;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M63.03 The usual faults a shop picks from: the only writer of repair_faults. A shop without any gets the short list of config('hisabdali.repairs.faults') when the first ticket is opened. Added by hand (batch 38). */
final class Faults
{
    /** @return Collection<int, RepairFault> in use, in the order of the list */
    public static function of(Business $business, bool $all = false): Collection
    {
        return RepairFault::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $all, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('name_bn')->get();
    }

    /** As of(), with the short list made when there is none at all. @return Collection<int, RepairFault> */
    public static function ready(Business $business): Collection
    {
        $list = self::of($business, true);

        if ($list->isEmpty()) {
            DB::transaction(function () use ($business) {
                Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

                if (self::of($business, true)->isEmpty()) {
                    foreach (array_values((array) RepairSettings::get('faults')) as $i => [$bn, $en]) {
                        (new RepairFault)->forceFill(['business_id' => $business->getKey(), 'name_bn' => $bn, 'name_en' => $en, 'sort' => $i + 1])->save();
                    }
                }
            });
            $list = self::of($business, true);
        }

        return $list->where('active', true)->values();
    }

    /** @param array<string, mixed> $data name_bn, name_en, sort @throws RepairException name_used, many_faults */
    public static function save(Business $business, ?RepairFault $fault, array $data): RepairFault
    {
        return DB::transaction(function () use ($business, $fault, $data) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $row = $fault === null ? new RepairFault : RepairFault::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($fault->getKey());

            if (! $row->exists && self::of($business, true)->count() >= ($most = (int) RepairSettings::get('faults_max'))) {
                throw new RepairException('many_faults', ['n' => Display::number($most)], 'name_bn');
            }

            self::nameFree($business, $row, (string) $data['name_bn']);
            $facts = fn () => $row->only(['name_bn', 'name_en', 'sort']);
            $before = $row->exists ? $facts() : null;
            $row->forceFill(['business_id' => $business->getKey(), 'name_bn' => $data['name_bn'], 'name_en' => $data['name_en'] ?? null, 'sort' => (int) ($data['sort'] ?? 0)])->save();
            $changes = $before === null ? [] : Audit::compare($before, $facts());

            if ($before === null || $changes !== []) {
                Audit::record('commerce.phone_shop.repair.fault', $row, summary: __('repairs.audit.fault', ['name' => $row->name_bn], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Take out of use, or into use again. @throws RepairException name_used */
    public static function setActive(RepairFault $fault, bool $on): void
    {
        DB::transaction(function () use ($fault, $on) {
            $business = Business::query()->whereKey($fault->business_id)->lockForUpdate()->firstOrFail();
            $row = RepairFault::query()->withoutGlobalScope('business')->findOrFail($fault->getKey());

            if ($row->active !== $on) {
                $on && self::nameFree($business, $row, (string) $row->name_bn);
                $row->forceFill(['active' => $on])->save();
                Audit::record('commerce.phone_shop.repair.fault', $row, summary: __('repairs.audit.fault_'.($on ? 'on' : 'off'), ['name' => $row->name_bn], 'bn'), business: $business);
            }
        });
    }

    /** @throws RepairException name_used */
    private static function nameFree(Business $business, RepairFault $row, string $name): void
    {
        $taken = self::of($business)->reject(fn (RepairFault $f) => $row->exists && $f->is($row))->contains(fn (RepairFault $f) => Item::normalizeName((string) $f->name_bn) === Item::normalizeName($name));

        if ($taken) {
            throw new RepairException('name_used', ['name' => $name], 'name_bn');
        }
    }
}
