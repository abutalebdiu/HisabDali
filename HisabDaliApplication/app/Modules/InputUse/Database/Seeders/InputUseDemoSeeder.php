<?php

namespace App\Modules\InputUse\Database\Seeders;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\InputUse\Support\InputUses;
use App\Modules\InputUse\Support\InputUseSettings;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Operations\Support\Operations;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockService;
use App\Modules\Stock\Support\Stores;
use Illuminate\Database\Seeder;

/**
 * Local demo input use (M06.03): for each business with an open crop cycle
 * that has a fertilizer, pesticide or irrigation activity without inputs,
 * records 5 of the first input item with at least 10 in the main store on
 * that activity (stock out at average cost, Dr the input heading on the
 * cycle, Cr input stock 1200).
 *
 * Run after the crop cycle, activity and stock demo seeders. Needs the
 * input_use voucher type in config hisabdali.vouchers.types (batch 8
 * report). With nothing to use it only prints a note. Safe to run again:
 * an activity that already has inputs is left alone.
 */
class InputUseDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! InputUses::ready() || ! config('hisabdali.vouchers.types.input_use')) {
            $this->command?->warn('InputUseDemoSeeder: run the migrations and register the input_use voucher type first.');

            return;
        }

        $done = 0;

        $cycles = Operation::withoutGlobalScope('business')->where('operation_type', Operation::CROP_CYCLE)->orderBy('starts_on')->get();

        foreach ($cycles as $cycle) {
            if (Operations::isClosed($cycle)) {
                continue;
            }

            $business = Business::find($cycle->business_id);

            if (! $business || $business->status !== 'active') {
                continue;
            }

            $activity = Activity::withoutGlobalScope('business')->where('operation_id', $cycle->id)
                ->where('status', Activity::DONE)->whereNull('input_voucher_id')
                ->whereIn('activity_type', ['fertilizer', 'pesticide', 'irrigation'])
                ->orderBy('done_on')->first();

            if (! $activity || ! InputUseSettings::takesInputs((string) $activity->activity_type)) {
                continue;
            }

            $store = Stores::ensureDefault($business);
            $item = Item::withoutGlobalScope('business')->where('business_id', $business->id)
                ->where('item_type', 'input')->where('track_stock', true)->where('status', Item::ACTIVE)
                ->orderBy('name')->get()
                ->first(fn (Item $i) => StockAccounts::kindOf($i) === 'input' && StockService::onHand((string) $i->id, (string) $store->id) >= 10000);

            if (! $item) {
                continue;
            }

            InputUses::save($activity, [[
                'item_id' => (string) $item->id, 'qty' => '5', 'unit_id' => null,
                'stock_location_id' => (string) $store->id, 'lot_id' => null,
            ]], $activity->created_by, Posting::SYSTEM, 'system');
            $done++;
        }

        if ($done === 0) {
            $this->command?->warn('InputUseDemoSeeder: no open cycle with an input activity and an input in stock; no demo input use.');
        }
    }
}
