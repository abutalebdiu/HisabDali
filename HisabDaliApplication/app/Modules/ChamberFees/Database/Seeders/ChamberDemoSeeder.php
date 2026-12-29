<?php

namespace App\Modules\ChamberFees\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M76: "নমুনা ডাক্তারের চেম্বার" of রহিম উদ্দিন, without HR: the
 * hours of the week, a list of fees, two weeks of serials by number with
 * their fees (one less, one free, one not taken), rent and tea, one assistant
 * with a month of pay. The gate of names stays shut, so no patient is named
 * and no SMS goes. Every sum is invented. Safe to run again. Added by hand
 * (batch 44).
 */
class ChamberDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা ডাক্তারের চেম্বার';

    private const OWNER = '+8801711000001';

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

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'doctor', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা রোড']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M76'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of a chamber were rolled back: then nothing is written.
            $there = Hours::query($business)->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
            $there || DB::transaction(function () use ($business, $owner) {
                BusinessBooks::setUp($business);
                self::fill($business, (string) $owner->getKey());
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
        Hours::write($b, ['weekdays' => ['sat', 'mon', 'wed'], 'from' => '17:00', 'until' => '21:00', 'max' => 30, 'minutes' => null, 'starts_on' => $start->toDateString()], $by);
        Hours::write($b, ['weekdays' => ['sun', 'tue', 'thu'], 'from' => '10:00', 'until' => '13:00', 'max' => 20, 'minutes' => null, 'starts_on' => $start->toDateString()], $by);
        $fees = ['new' => 700_00, 'old' => 500_00, 'report' => 0];

        foreach ($fees as $kind => $paisa) {
            FeeRates::save($b, null, ['kind' => $kind, 'amount_paisa' => $paisa, 'starts_on' => $start->toDateString()], $by);
        }

        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());
        $n = 0;

        for ($day = $start; $day->lte($today); $day = $day->addDay()) {
            $now = $day->eq($today);

            if (! $now && Hours::on($b, $day->toDateString())->isEmpty()) {
                continue;
            }

            foreach (array_slice(['new', 'old', 'new', 'report', 'old', 'new'], 0, $now ? 5 : 4 + $day->day % 3) as $i => $kind) {
                $serial = Serials::give($b, ['day' => $day->toDateString(), 'kind' => $kind, 'by_phone' => $i % 2 === 1, 'sure' => true, 'form_key' => (string) Str::uuid()], $by);

                // Of today two were seen, one is inside, the others wait.
                foreach ($now && $i > 2 ? [ChamberSerial::WAITING] : [ChamberSerial::WAITING, ChamberSerial::IN, ...($now && $i === 2 ? [] : [ChamberSerial::DONE])] as $state) {
                    $serial = Serials::step($serial, $state, $by);
                }

                if ($account === null || $serial->state !== ChamberSerial::DONE || ++$n === 9) {
                    continue; // the ninth one: seen, and no fee written
                }

                $less = $fees[$kind] === 0 ? 0 : [5 => 200_00, 12 => $fees[$kind]][$n] ?? 0;
                VisitFees::take($b, $serial, ['kind' => $kind, 'paisa' => $fees[$kind], 'less' => $less, 'why' => $less > 0 ? 'poor' : null, 'day' => $day->toDateString(), 'account_id' => $account, 'form_key' => (string) Str::uuid()], $by, true);
            }
        }

        if ($account !== null) {
            foreach ([['5100', 6000_00, $start], ['5290', 180_00, $today->subDay()]] as [$code, $paisa, $on]) {
                $heading = Headings::firstOf($b, [$code, '5290'], []);
                $heading === null || CategoryVouchers::record($b, 'expense', ['voucher_date' => $on->toDateString(), 'notes' => 'নমুনা', 'party_id' => null, 'operation_id' => null, 'asset_id' => null, 'lines' => [['account_id' => $heading, 'amount_paisa' => $paisa, 'description' => null]], 'payments' => [['account_id' => $account, 'amount_paisa' => $paisa]]], $by);
            }

            $last = $today->startOfMonth()->subMonth();
            $staff = Staff::add($b, ['name' => 'নমুনা সহকারী শফিক', 'post' => 'chamber_assistant', 'from' => $last->subMonths(6)->toDateString(), 'monthly' => 8000_00, 'rate_from' => $last->toDateString(), 'pay_day' => 5, 'note' => 'নমুনা তথ্য'], $by);
            Wages::write($b, $last->format('Y-m'), [(string) $staff->getKey() => ['seen' => (int) Wages::reckon($staff->load('rates'), $last->format('Y-m'))['pay']]], ['day' => $last->endOfMonth()->toDateString(), 'key' => (string) Str::uuid()], $by);
            $fifth = $today->startOfMonth()->addDays(4);
            Pays::pay($b, [(string) $staff->getKey() => 5000_00], ['account_id' => $account, 'day' => ($fifth->lte($today) ? $fifth : $today)->toDateString(), 'key' => (string) Str::uuid(), 'note' => 'নমুনা'], $by);
        }
    }
}
