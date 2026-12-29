<?php

namespace App\Modules\BakerWages\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\BakeBatches\Models\BakeBatch;
use App\Modules\BakerWages\Models\BakerWageRate;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Pays;
use App\Modules\BakerWages\Support\Rates;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\BakerWages\Support\WageException;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M67.05, called by BakeGoods' BakeryDemoSeeder inside the open shop: HR on, two makers, sample rates, one reckoning with a part of it paid. People and sums are invented. Does nothing when there are rates or reckonings, or no batches. Added by hand (batch 40). */
final class BakerWageDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $there = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();

        if ($there(BakerWageRate::class) || $there(BakerWageRun::class) || ! $there(BakeBatch::class)) {
            return;
        }

        DB::transaction(function () use ($business, $userId) {
            // Makers and their wages come only with HR.
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M79'], ['enabled' => true]);
            $business = $business->fresh();
            [$first, $second] = array_map(fn (string $name) => self::person($business, $name), ['নিতাই কারিগর (নমুনা)', 'সুবল কারিগর (নমুনা)']);
            $batches = BakeBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', BakeBatch::DONE)->whereNull('maker_party_id')->orderBy('day')->orderBy('id')->get();
            $from = ($batches->min('day') ?? now('Asia/Dhaka'))->format('Y-m-d');
            Rates::save($business, null, ['item_id' => null, 'party_id' => null, 'basis' => 'batch', 'per_qty' => null, 'rate_paisa' => 120_00, 'starts_on' => $from, 'note' => 'নমুনা'], $userId);
            Rates::save($business, null, ['item_id' => null, 'party_id' => (string) $second->getKey(), 'basis' => 'day', 'per_qty' => null, 'rate_paisa' => 700_00, 'starts_on' => $from, 'note' => 'নমুনা'], $userId);

            // One makes every second batch, the other the rest; the last stays without a name, as on the list to fill.
            foreach ($batches->slice(0, -1)->values() as $i => $batch) {
                $batch->forceFill(['maker_party_id' => ($i % 2 === 0 ? $first : $second)->getKey()])->save();
            }

            $id = (string) $first->getKey();
            $sum = Reckon::plan($business, WageBook::today(), $id)['people'][$id]['sum'];

            if ($sum > 0) {
                Reckon::save($business, WageBook::today(), [$id => ['seen' => $sum, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null]], (string) Str::uuid(), $userId);
                $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
                Pays::pay($business, [$id => intdiv($sum, 200) * 100], ['account_id' => $cash, 'day' => WageBook::today(), 'key' => (string) Str::uuid(), 'ahead' => false, 'note' => 'নমুনা'], $userId);
            }
        });
    }

    /** Him, or the one from an earlier run whose tables were rolled back. */
    private static function person(Business $business, string $name): Party
    {
        try {
            return Makers::add($business, ['name' => $name]);
        } catch (WageException) {
            return Makers::find($business, (string) array_search($name, Makers::options($business), true));
        }
    }
}
