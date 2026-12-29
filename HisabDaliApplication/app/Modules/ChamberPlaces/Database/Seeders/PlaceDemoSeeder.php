<?php

namespace App\Modules\ChamberPlaces\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ChamberFees\Support\FeeRates;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Support\Hours;
use App\Modules\ChamberSerials\Support\Serials;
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
 * Local demo for M76.04: "নমুনা দুই চেম্বার" of রহিম উদ্দিন: a doctor who sits
 * by the bazar in the evening and on Hospital Road in the morning, a week of
 * serials by number with their fees, and the rent of each. No patient is
 * named and no SMS goes. Every sum is invented. Safe to run again. Added by
 * hand (batch 45).
 */
class PlaceDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা দুই চেম্বার';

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
            $there = Places::on($business) || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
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
        $start = $today->subDays(7);
        Places::add($b, ['now' => 'বাজারের চেম্বার', 'name' => 'হাসপাতাল রোডের চেম্বার'], $by);
        [$bazar, $road] = Places::all($b)->values()->all();
        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());

        foreach ([[$bazar, '17:00', '21:00', 500_00, 4000_00], [$road, '10:00', '13:00', 700_00, 6000_00]] as [$place, $from, $until, $paisa, $rent]) {
            Hours::write($b, ['weekdays' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'], 'from' => $from, 'until' => $until, 'starts_on' => $start->toDateString(), 'place' => $place->getKey()], $by);
            FeeRates::save($b, null, ['kind' => 'new', 'amount_paisa' => $paisa, 'starts_on' => $start->toDateString(), 'place' => $place->getKey()], $by);

            for ($day = $start; $account !== null && $day->lt($today); $day = $day->addDay()) {
                for ($i = 0; $i < 3 && Hours::on($b, $day->toDateString(), (string) $place->getKey())->isNotEmpty(); $i++) {
                    $serial = Serials::step(Serials::give($b, ['day' => $day->toDateString(), 'place' => $place->getKey(), 'kind' => 'new', 'sure' => true, 'form_key' => (string) Str::uuid()], $by), 'done', $by);
                    VisitFees::take($b, $serial, ['kind' => 'new', 'paisa' => $paisa, 'day' => $day->toDateString(), 'account_id' => $account, 'form_key' => (string) Str::uuid()], $by, true);
                }
            }

            $heading = Headings::firstOf($b, ['5100', '5290'], []);
            $account === null || $heading === null || CategoryVouchers::record($b, 'expense', ['voucher_date' => $start->toDateString(), 'notes' => 'নমুনা', 'party_id' => null, 'operation_id' => $place->operation_id, 'asset_id' => null, 'lines' => [['account_id' => $heading, 'amount_paisa' => $rent, 'description' => null]], 'payments' => [['account_id' => $account, 'amount_paisa' => $rent]]], $by);
        }
    }
}
