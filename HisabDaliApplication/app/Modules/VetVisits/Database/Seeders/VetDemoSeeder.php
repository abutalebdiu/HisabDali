<?php

namespace App\Modules\VetVisits\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetFees\Support\VetFees;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VetSettings;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M78: "নমুনা পশু চিকিৎসালয়" of রহিম উদ্দিন: six owners, ten
 * animals, two weeks of visits with bills (one at a farm, one owed, one
 * without charge, one not billed yet), a booking, and the medicine and
 * vaccines of VetStoreDemo. Every name and sum is invented; no medicine and
 * no dose is written as advice. Safe to run again. Added by hand (batch 45).
 */
class VetDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা পশু চিকিৎসালয়';

    private const OWNER = '+8801711000001';

    /** owner => animals: species, name, count, about so old (years) */
    private const ANIMALS = [
        'নমুনা মালিক কাশেম' => [['cow', 'লালি', 1, 3], ['cow', 'কালু', 1, 2]],
        'নমুনা মালিক রাবেয়া' => [['goat', null, 4, 1], ['chicken', null, 60, null]],
        'নমুনা মালিক জহির' => [['dog', 'টমি', 1, 4]],
        'নমুনা মালিক শিউলি' => [['cat', 'মিনি', 1, 2], ['rabbit', null, 2, 1]],
        'নমুনা মালিক আলম' => [['buffalo', 'রাজা', 1, 5], ['cow', 'সাদা গাই', 1, 6]],
        'নমুনা মালিক সেলিম' => [['pigeon', null, 20, null]],
    ];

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

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'vet', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'address' => 'নমুনা বাজার']);

        foreach (['M78', 'M09', 'M12', 'M14'] as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $module], ['enabled' => true]);
        }

        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            // Vouchers of an earlier run stand even when the tables of the clinic were rolled back: then nothing is written.
            $there = Animals::query($business)->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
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
        $today = CarbonImmutable::parse(Animals::today());
        $day = fn (int $back) => $today->subDays($back)->toDateString();
        VetSettings::save($b, ['vet_name' => 'ডা. নমুনা চিকিৎসক']);

        foreach ([['clinic', 300, null], ['again', 100, null], ['farm', 800, null], ['further', 100, null], ['way', 20, null], ['clinic', 500, 'dog'], ['work', 400, null]] as [$kind, $taka, $species]) {
            VetFees::save($b, null, ['kind' => $kind, 'name' => $kind === 'work' ? 'ড্রেসিং (নমুনা)' : null, 'species' => $species, 'amount_paisa' => $taka * 100, 'starts_on' => $day(30), 'within_days' => $kind === 'again' ? 7 : null], $by);
        }

        $animals = [];

        foreach (self::ANIMALS as $owner => $rows) {
            $party = null;

            foreach ($rows as $i => [$species, $name, $count, $age]) {
                $animal = Animals::save($b, null, ['party_id' => $party, 'owner_name' => $owner, 'species' => $species, 'name' => $name, 'count' => $count, 'age_n' => $age, 'age_unit' => 'year', 'tag' => $species === 'buffalo' ? 'নমুনা-১২' : null, 'note' => 'নমুনা'], $by);
                $party = (string) $animal->party_id;
                $animals[$owner][$i] = (string) $animal->getKey();
            }
        }

        // Medicine and vaccines (M78.03, M78.04), when that part is there.
        $store = 'App\\Modules\\VetVaccines\\Database\\Seeders\\VetStoreDemo';
        class_exists($store) && $store::fill($b, $by);

        [$kashem, $rabeya, $johir, $shiuli, $alom, $selim] = array_values($animals);
        // days ago, animals, place, kilometres, bill: now | part | due | free | none (not billed yet)
        foreach ([[13, [$kashem[0]], 'clinic', null, 'now'], [11, $rabeya, 'farm', '6', 'now'], [9, [$johir[0]], 'clinic', null, 'now'], [8, [$kashem[0]], 'clinic', null, 'now'], [6, [$shiuli[0]], 'clinic', null, 'part'], [5, $alom, 'farm', '12.5', 'due'], [3, [$selim[0]], 'clinic', null, 'free'], [2, [$shiuli[1]], 'clinic', null, 'now'], [1, [$kashem[1]], 'clinic', null, 'none']] as $n => [$back, $ids, $place, $km, $pay]) {
            $visit = Visits::save($b, null, ['day' => $day($back), 'place' => $place, 'km' => $km, 'animals' => $ids, 'done' => true, 'vet_name' => 'ডা. নমুনা চিকিৎসক', 'says' => 'নমুনা', 'found' => 'নমুনা লেখা', 'treatment' => 'নমুনা লেখা', 'come_on' => $n === 7 ? $today->addDay()->toDateString() : null], $by);

            if ($pay === 'free') {
                Visits::free($visit);
            } elseif ($pay !== 'none') {
                $visit = Visits::find($b, (string) $visit->getKey());
                $fees = VisitBills::proposal($visit)['fees'];
                $n === 2 && $fees[] = ['kind' => 'work', 'name' => 'ড্রেসিং (নমুনা)', 'qty' => '1', 'paisa' => 400_00];
                VisitBills::write($visit, ['form_key' => (string) Str::uuid(), 'day' => $day($back), 'fees' => $fees, 'pay' => $pay, 'amount' => '100'], $by);
            }
        }

        Visits::save($b, null, ['day' => $today->toDateString(), 'place' => 'clinic', 'animals' => [$johir[0]], 'says' => 'নমুনা'], $by);
        Visits::save($b, null, ['day' => $today->addDays(2)->toDateString(), 'place' => VetVisit::FARM, 'km' => '4', 'animals' => $alom], $by);
    }
}
