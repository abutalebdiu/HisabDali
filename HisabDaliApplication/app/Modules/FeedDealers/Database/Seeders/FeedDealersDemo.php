<?php

namespace App\Modules\FeedDealers\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\FeedDealers\Support\Dealers;
use App\Modules\FeedDealers\Support\FeedOnCredit;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Loans\Support\Loans;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\SetOffs\Support\SetOffs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M57.06 Part of the demo of a poultry farm (PoultryDemoSeeder): a dealer with feed on credit, a dadon, birds he took and one setting off. Everything is invented. Added by hand (batch 35). */
final class FeedDealersDemo
{
    public static function fill(Business $business, string $userId): void
    {
        $flock = Flocks::running($business)->first(fn (LivestockBatch $b) => Flocks::use($b) === 'broiler');

        if ($flock === null || FeedDealer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $userId, $flock) {
            $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->value('id');
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            $key = fn () => ['form_key' => (string) Str::uuid(), 'note' => 'নমুনা'];
            $dealer = Dealers::add($business, ['party_name' => 'করিম ফিড হাউস (নমুনা)', 'terms' => 'ব্যাচ বিক্রির পর হিসাব (নমুনা)', 'takes_birds' => true, 'credit_limit_paisa' => 15000000], $userId);
            $party = (string) $dealer->party_id;
            FeedOnCredit::write($business, $dealer, $key() + ['to' => 'store', 'kind' => 'feed', 'item_name' => 'ব্রয়লার গ্রোয়ার (নমুনা)', 'bags' => '12', 'bag_kg' => '50', 'rate' => '3300', 'done_on' => $day(18)], $userId);
            $loan = Loans::create($business, ['loan_kind' => 'dadan_taken', 'party_id' => $party, 'started_on' => $day(15), 'amount_paisa' => 3000000, 'account_id' => $cash, 'notes' => 'নমুনা'], $userId);
            Trades::write($business, $flock, $key() + ['kind' => LivestockTrade::SALE, 'what' => 'heads', 'done_on' => $day(2), 'lines' => [['heads' => 150, 'qty' => '165', 'amount_paisa' => 2805000]], 'pay' => 'due', 'party_id' => $party], $userId);
            SetOffs::write($business, $party, $key() + ['done_on' => $day(1), 'goods_paisa' => 2000000, 'loans' => [(string) $loan->operation_id => 500000]], $userId);
        });
    }
}
