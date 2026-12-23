<?php

namespace App\Modules\ConBills\Database\Seeders;

use App\Models\Business;
use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\ConBills\Support\Securities;
use App\Modules\ConProjects\Database\Seeders\ContractorDemoSeeder;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M45.05, called by ContractorDemoSeeder: an advance, a bill
 * paid with VAT and tax taken off, one the client looks at, security money
 * and a bank guarantee of the school; a bill of the house with money still
 * due. All of it invented and marked নমুনা. Safe to run again. Added by hand
 * (batch 28).
 */
final class ConBillDemo
{
    public static function fill(Business $business): void
    {
        $school = ContractorDemoSeeder::project($business, ContractorDemoSeeder::SCHOOL);
        $house = ContractorDemoSeeder::project($business, ContractorDemoSeeder::HOUSE);

        if ($school === null || $house === null || ConBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        $by = (string) $business->owner_id;
        $today = CarbonImmutable::now('Asia/Dhaka');
        $day = fn (int $ago) => $today->subDays($ago)->toDateString();
        $cash = SalesBook::cashAccountId($business);
        $key = fn () => ['form_key' => (string) Str::uuid(), 'note' => 'নমুনা'];
        $bill = fn (ConProject $of, int $ago, int $taka) => Bills::make($of, $key() + ['billed_on' => $day($ago), 'this' => $taka * 100], $by);
        $pass = fn (ConBill $b, int $ago, int $advance = 0) => Bills::certify($b, ['day' => $day($ago), 'retention' => null, 'advance' => $advance * 100, 'other' => 0], $by);
        $take = fn (ConProject $of, string $kind, int $ago, array $sums) => ClientMoney::receive($of, $key() + ['kind' => $kind, 'day' => $day($ago), 'account_id' => $cash] + $sums, $by);

        $take($school, 'advance', 28, ['cash' => 20000000]);
        Securities::give($school, $key() + ['kind' => 'performance', 'form' => 'guarantee', 'amount' => 25000000, 'given_on' => $day(29), 'ends_on' => $today->addDays(25)->toDateString(), 'bank' => 'নমুনা ব্যাংক', 'number' => 'DEMO-BG-1'], $by);
        Securities::give($school, $key() + ['kind' => 'tender', 'form' => 'money', 'amount' => 5000000, 'given_on' => $day(27), 'account_id' => $cash], $by);
        $first = $pass($bill($school, 20, 600000), 16, 100000);
        $take($school, 'bill', 9, ['cash' => (int) ($first->payable() - 3000000), 'vat' => 2000000, 'tax' => 1000000, 'papers' => ['vat' => ['no' => 'DEMO-6.6-1', 'on' => $day(9), 'got' => true]]]);
        Bills::send($bill($school, 3, 450000), $day(2));

        $pass($bill($house, 7, 150000), 6);
        $take($house, 'bill', 2, ['cash' => 9000000]);
    }
}
