<?php

namespace App\Modules\DiagBills\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagTests\Support\Tests;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M77: "নমুনা ডায়াগনস্টিক সেন্টার" of রহিম উদ্দিন: eight invented
 * tests with invented prices, two weeks of bills by number, some with a
 * discount, some owed, one test left out, rent and tea; then the store and
 * the papers by the seeders of DiagReagents and DiagReady when they are
 * there. Both gates stay shut: no patient is named and no doctor gets money.
 * Safe to run again. Added by hand (batch 45).
 */
class DiagDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ডায়াগনস্টিক সেন্টার';

    private const OWNER = '+8801711000001';

    /** name, short name, group, taka, hours: all invented. */
    private const TESTS = [
        ['নমুনা রক্ত পরীক্ষা ১', 'রক্ত ১', 'blood', 400, 6], ['নমুনা রক্ত পরীক্ষা ২', 'রক্ত ২', 'blood', 150, 3], ['নমুনা রক্ত পরীক্ষা ৩', 'রক্ত ৩', 'blood', 900, 24], ['নমুনা প্রস্রাব পরীক্ষা', 'প্রস্রাব', 'urine_stool', 200, 4],
        ['নমুনা এক্স-রে', null, 'xray', 500, 2], ['নমুনা আলট্রাসাউন্ড', null, 'ultrasound', 1200, 2], ['নমুনা ইসিজি', null, 'ecg_heart', 350, 1], ['নমুনা অন্য টেস্ট', null, 'other', 300, null],
    ];

    /** Calls ::fill(Business, string userId) of the other parts, in this order. */
    private const MORE = ['App\Modules\DiagReagents\Database\Seeders\DiagStoreDemo', 'App\Modules\DiagReady\Database\Seeders\DiagReadyDemo'];

    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', self::OWNER)->select('id'))->first();
    }

    public function run(): void
    {
        $owner = User::query()->where('mobile', self::OWNER)->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'diagnostic', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা রোড']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M77'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of a centre were rolled back: then nothing is written.
            $there = Tests::query($business)->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner) {
                BusinessBooks::setUp($business);
                self::fill($business, (string) $owner->getKey());

                foreach (self::MORE as $more) {
                    class_exists($more) && $more::fill($business, (string) $owner->getKey());
                }
            });
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private static function fill(Business $b, string $by): void
    {
        $today = CarbonImmutable::parse(CarbonImmutable::now('Asia/Dhaka')->toDateString());
        $start = $today->subDays(14);
        $tests = array_map(fn (array $t) => (string) Tests::save($b, null, ['name' => $t[0], 'short_name' => $t[1], 'kind' => $t[2], 'hours' => $t[4], 'price_paisa' => $t[3] * 100, 'starts_on' => $start->toDateString()], $by)->getKey(), self::TESTS);
        $account = (string) (WageBook::defaultPaymentAccount(MoneyAccounts::options()) ?? '');
        $key = fn () => (string) Str::uuid();
        $n = 0;

        foreach (range(0, 14) as $i) {
            $day = $start->addDays($i);

            if ($day->isFriday() && ! $day->eq($today)) {
                continue;
            }

            foreach ([[0, 1], [4], [0, 2, 3], [5], [6, 1]] as $j => $some) {
                if ($j >= 3 + $i % 3) {
                    break;
                }

                $n++;
                $money = $account === '' ? [] : match (true) {
                    $n % 9 === 0 => ['paid' => 100_00, 'account_id' => $account], // some ahead, the rest owed
                    $n % 13 === 0 => [], // pays later
                    default => ['whole' => true, 'account_id' => $account],
                };
                $less = $n % 7 === 0 ? ['less_percent' => 10, 'less_why' => 'poor'] : [];
                $bill = Bills::write($b, ['tests' => array_map(fn (int $x) => $tests[$x], $some), 'day' => $day->toDateString(), 'form_key' => $key()] + $money + $less, $by, true);

                if ($account !== '' && $n === 3) {
                    // One test was not done after all; its money went back.
                    Bills::drop($bill->lines()->get()->last(), ['account_id' => $account, 'form_key' => $key()], $by);
                } elseif ($account !== '' && $n === 9) {
                    Bills::take($bill, ['account_id' => $account, 'form_key' => $key()], $by);
                }
            }
        }

        if ($account !== '') {
            foreach ([['5100', 9000_00, $start], ['5290', 250_00, $today->subDay()]] as [$code, $paisa, $on]) {
                $heading = Headings::firstOf($b, [$code, '5290'], []);
                $heading === null || CategoryVouchers::record($b, 'expense', ['voucher_date' => $on->toDateString(), 'notes' => 'নমুনা', 'party_id' => null, 'operation_id' => null, 'asset_id' => null, 'lines' => [['account_id' => $heading, 'amount_paisa' => $paisa, 'description' => null]], 'payments' => [['account_id' => $account, 'amount_paisa' => $paisa]]], $by);
            }
        }
    }
}
