<?php

namespace App\Modules\Harvests\Database\Seeders;

use App\Models\Business;
use App\Models\Operation;
use App\Models\Unit;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Harvests\Support\HarvestService;
use App\Modules\Ledger\Support\Posting;
use Illuminate\Database\Seeder;

/**
 * Local demo harvests (M08.01, M08.03, M13.07): for each business that has
 * an open crop cycle with a crop and no harvest yet, one main-crop harvest
 * of 20 মণ kept in the main store "বাড়ি" (valued by the crop cost
 * estimate, Dr 1210 / Cr 5900) and 1,500 কেজি of straw left in the field
 * (by-product, valued 0; the "মাঠ" store is made on first use).
 *
 * No farm demo existed when this was written; run it after the crop cycle
 * demo seeder. With no crop cycle it only prints a note. Safe to run again.
 */
class HarvestDemoSeeder extends Seeder
{
    public function run(): void
    {
        $today = now('Asia/Dhaka')->toDateString();

        $cycles = Operation::withoutGlobalScope('business')
            ->where('operation_type', Operation::CROP_CYCLE)
            ->whereNotNull('crop_id')
            ->whereNotIn('status', HarvestService::closedStatuses())
            ->whereDate('starts_on', '<=', $today)
            ->orderBy('starts_on')
            ->get()
            ->unique('business_id');

        if ($cycles->isEmpty()) {
            $this->command?->warn('HarvestDemoSeeder: no open crop cycle with a crop; no demo harvest.');

            return;
        }

        $maund = (string) Unit::where('key', 'maund')->value('id');
        $kg = (string) Unit::where('key', 'kg')->value('id');

        foreach ($cycles as $cycle) {
            $business = Business::find($cycle->business_id);

            if (! $business || $business->status !== 'active' || Harvest::withoutGlobalScope('business')->where('operation_id', $cycle->id)->exists()) {
                continue;
            }

            $date = max($cycle->starts_on->toDateString(), now('Asia/Dhaka')->subDays(2)->toDateString());
            $owner = $cycle->created_by;

            HarvestService::create($business, [
                'operation_id' => $cycle->id, 'line_role' => Harvest::MAIN, 'qty' => '20', 'unit_id' => $maund,
                'harvested_on' => $date, 'attributes' => ['grade' => 'a', 'moisture_pct' => 14.5],
                'notes' => 'প্রথম দিনের কাটা',
            ], Posting::SYSTEM, $owner);

            HarvestService::create($business, [
                'operation_id' => $cycle->id, 'line_role' => Harvest::BY_PRODUCT, 'item_name' => 'খড়', 'qty' => '1500', 'unit_id' => $kg,
                'to_field' => true, 'harvested_on' => $date,
            ], Posting::SYSTEM, $owner);
        }
    }
}
