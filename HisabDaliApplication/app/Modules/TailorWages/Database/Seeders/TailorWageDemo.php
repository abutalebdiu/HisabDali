<?php

namespace App\Modules\TailorWages\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Support\Garments;
use App\Modules\TailorOrders\Models\TailorPiece;
use App\Modules\TailorWages\Models\TailorWageRate;
use App\Modules\TailorWages\Models\TailorWageRun;
use App\Modules\TailorWages\Support\Pays;
use App\Modules\TailorWages\Support\Rates;
use App\Modules\TailorWages\Support\Reckon;
use App\Modules\TailorWages\Support\WageBook;
use App\Modules\TailorWages\Support\WageException;
use App\Modules\TailorWages\Support\WagePeople;
use App\Modules\TailorWork\Support\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M62.04, called by ClothGoods' ClothShopDemoSeeder inside the open shop: two tailors, sample rates, one reckoning with a part of it paid. People and sums are invented. Does nothing when there are rates or reckonings. Added by hand (batch 38). */
final class TailorWageDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $there = fn (string $model) => $model::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
        $garments = Garments::of($business)->keyBy('key');

        if ($there(TailorWageRate::class) || $there(TailorWageRun::class) || $garments->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $garments) {
            [$first, $second] = array_map(fn (array $p) => self::person($business, $p[0], $p[1]), [['করিম দর্জি (নমুনা)', '+8801911000681'], ['রহিম দর্জি (নমুনা)', '+8801911000682']]);

            foreach (['panjabi' => 180, 'shirt' => 150, 'blouse' => 120, 'kameez' => 170, 'salwar' => 90] as $key => $taka) {
                isset($garments[$key]) && Rates::save($business, null, ['garment_id' => (string) $garments[$key]->getKey(), 'part' => 'whole', 'party_id' => null, 'urgent' => false, 'rate_paisa' => $taka * 100, 'starts_on' => WageBook::today(), 'note' => 'নমুনা'], $userId);
            }

            // One sews what is an even number, the other the rest.
            foreach (TailorPiece::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNull('worker_party_id')->orderBy('tag')->get()->groupBy(fn (TailorPiece $p, int $i) => $i % 2) as $odd => $pieces) {
                TailorPiece::query()->withoutGlobalScope('business')->whereIn('id', $pieces->modelKeys())->update(['worker_party_id' => ($odd ? $second : $first)->getKey(), 'worker_name' => ($odd ? $second : $first)->name]);
            }

            $id = (string) $first->getKey();
            $sum = Reckon::plan($business, WageBook::today(), $id)['people'][$id]['sum'];

            // An earlier run may have reckoned these pieces already, or nothing is ready: then there is no reckoning to show.
            if ($sum > 0) {
                Reckon::save($business, WageBook::today(), [$id => ['seen' => $sum, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null]], (string) Str::uuid(), $userId);
                $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
                Pays::pay($business, [$id => intdiv($sum, 200) * 100], ['account_id' => $cash, 'day' => WageBook::today(), 'key' => (string) Str::uuid(), 'ahead' => false, 'note' => 'নমুনা'], $userId);
            }
        });
    }

    /** Him, or the one from an earlier run whose tables were rolled back. */
    private static function person(Business $business, string $name, string $mobile): Party
    {
        try {
            return WagePeople::add($business, ['name' => $name, 'mobile' => $mobile]);
        } catch (WageException) {
            return WagePeople::find($business, (string) Work::staff((string) $business->getKey())->search($name));
        }
    }
}
