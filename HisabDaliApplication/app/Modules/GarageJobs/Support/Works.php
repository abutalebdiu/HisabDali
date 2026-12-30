<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Modules\GarageJobs\Models\GarageWork;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\Items\Models\Item;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M84.02 The usual work of a garage: the only writer of garage_works. No price is ever proposed; the names of lang garage_jobs.usual are only put in when somebody presses them. Added by hand (batch 47). */
final class Works
{
    /** @return Collection<int, GarageWork> by name; those in use, or all */
    public static function of(Business $business, ?string $kind = null, bool $all = false): Collection
    {
        return GarageWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->when(! $all, fn ($q) => $q->where('active', true))->orderBy('name')->get()->filter(fn (GarageWork $w) => $w->fits($kind))->values();
    }

    /** @param array<string, mixed> $data name, price_paisa, kinds @throws GarageJobException name_used, many_works, price */
    public static function save(Business $business, ?GarageWork $work, array $data): GarageWork
    {
        return DB::transaction(function () use ($business, $work, $data) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['garage.work:'.$business->getKey()]);
            $query = fn () => GarageWork::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
            $row = $work === null ? new GarageWork : $query()->findOrFail($work->getKey());
            $name = mb_substr(trim((string) $data['name']), 0, 80);
            $key = Item::normalizeName($name);

            if (! $row->exists && $query()->count() >= ($most = (int) Settings::get('works_max'))) {
                throw new GarageJobException('many_works', ['n' => Display::number($most)], 'name');
            }
            if ($query()->where('name_key', $key)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists()) {
                throw new GarageJobException('name_used', ['name' => $name], 'name');
            }

            $price = $data['price_paisa'] ?? null;

            if ($price !== null && ($price < 0 || $price > 100 * (int) Settings::get('price_max_taka'))) {
                throw new GarageJobException('price', [], 'price');
            }

            $facts = fn () => ['name' => $row->name, 'price_paisa' => $row->price_paisa, 'kinds' => implode(', ', (array) $row->kinds)];
            $before = $row->exists ? $facts() : null;
            $row->forceFill(['business_id' => $business->getKey(), 'name' => $name, 'name_key' => $key, 'price_paisa' => $price, 'kinds' => array_values(array_intersect(GarageVehicle::KINDS, (array) ($data['kinds'] ?? [])))])->save();
            $changes = $before === null ? [] : Audit::compare($before, $facts());

            if ($before === null || $changes !== []) {
                Audit::record('service.garage.job.work', $row, summary: __('garage_jobs.audit.work', ['name' => $row->name], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Out of use, or in use again. */
    public static function turn(GarageWork $work, bool $on): void
    {
        DB::transaction(function () use ($work, $on) {
            $row = GarageWork::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($work->getKey());

            if ($row->active !== $on) {
                $row->forceFill(['active' => $on])->save();
                Audit::record('service.garage.job.work', $row, summary: __('garage_jobs.audit.work_'.($on ? 'on' : 'off'), ['name' => $row->name], 'bn'), business: $row->business_id);
            }
        });
    }

    /** Usual names that are not in the list yet, to add with one press. @return list<string> */
    public static function usual(Business $business): array
    {
        $there = self::of($business, null, true)->pluck('name_key')->all();

        return array_values(array_filter((array) __('garage_jobs.usual'), fn ($n) => ! in_array(Item::normalizeName((string) $n), $there, true)));
    }
}
