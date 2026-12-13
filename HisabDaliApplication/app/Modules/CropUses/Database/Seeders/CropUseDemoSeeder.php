<?php

namespace App\Modules\CropUses\Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\CropUses\Support\CropUses;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\Ledger\Support\Posting;
use Illuminate\Database\Seeder;

/**
 * Local demo other uses of crop (M08.05): for each business with a posted
 * main-crop harvest of at least 2 মণ still in its store and no OU yet,
 * 20 কেজি own use (Dr 3020 / Cr 1210) and 10 কেজি kept as seed (Dr 1200 /
 * Cr 1210, the seed item "{crop} (বীজ)" made on the way); a borga cycle
 * also gets 10 কেজি of the landlord's share (Dr 5175 on the cycle).
 *
 * Run after HarvestDemoSeeder (and LotDemoSeeder). Needs the
 * crop_other_use voucher type in config hisabdali.vouchers.types (batch 8
 * report). With nothing to use it only prints a note. Safe to run again.
 */
class CropUseDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('hisabdali.vouchers.types.crop_other_use')) {
            $this->command?->warn('CropUseDemoSeeder: register the crop_other_use voucher type first.');

            return;
        }

        $kg = (string) Unit::where('key', 'kg')->value('id');
        $done = 0;

        $harvests = Harvest::withoutGlobalScope('business')->where('line_role', Harvest::MAIN)->where('status', 'posted')
            ->orderBy('harvested_on')->get()->unique('business_id');

        foreach ($harvests as $harvest) {
            $business = Business::find($harvest->business_id);

            if (! $business || $business->status !== 'active' || ! $harvest->stock_location_id
                || Voucher::withoutGlobalScope('business')->where('business_id', $business->id)->where('voucher_type', 'crop_other_use')->exists()
                || \App\Modules\Stock\Support\StockService::onHand((string) $harvest->item_id, (string) $harvest->stock_location_id) < 80000) {
                continue;
            }

            $date = now('Asia/Dhaka')->toDateString();
            $line = fn (string $qty) => ['item_id' => (string) $harvest->item_id, 'stock_location_id' => (string) $harvest->stock_location_id, 'qty' => $qty, 'unit_id' => $kg];
            $user = $harvest->created_by ? (string) $harvest->created_by : null;

            CropUses::record($business, ['use_kind' => 'own_use', 'voucher_date' => $date, 'notes' => 'বাড়ির খাওয়ার জন্য', 'lines' => [$line('20')]], $user, Posting::SYSTEM, 'system');
            CropUses::record($business, ['use_kind' => 'seed_kept', 'voucher_date' => $date, 'lines' => [$line('10') + ['seed_item_id' => 'new']]], $user, Posting::SYSTEM, 'system');

            $cycle = \App\Models\Operation::withoutGlobalScope('business')->find($harvest->operation_id);
            if ($cycle && $cycle->party_id) {
                CropUses::record($business, ['use_kind' => 'landlord_share', 'voucher_date' => $date, 'operation_id' => (string) $cycle->id, 'lines' => [$line('10')]], $user, Posting::SYSTEM, 'system');
            }

            $done++;
        }

        if ($done === 0) {
            $this->command?->warn('CropUseDemoSeeder: no business with harvested crop in stock; no demo other use.');
        }
    }
}
