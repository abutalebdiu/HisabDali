<?php

namespace App\Modules\FishCycles\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M85: "নমুনা মৎস্য খামার" of রহিম উদ্দিন with four ponds (one
 * on a lease), three cycles, two months of feed and sample weights, sales at
 * an arot and one round of a hatchery. Every number and name is invented and
 * marked নমুনা: no advice on how many fish or how much feed. Safe to run
 * again. Added by hand (batch 47).
 */
class FishDemoSeeder extends Seeder
{
    public const BUSINESS = 'নমুনা মৎস্য খামার';

    public function run(): void
    {
        $owner = User::query()->where('mobile', '+8801711000001')->first();

        if ($owner === null) {
            return;
        }

        $business = self::business() ?? BusinessSetup::create($owner, ['name' => self::BUSINESS, 'type' => 'fish', 'district' => 'mymensingh', 'upazila' => 'ত্রিশাল', 'address' => 'নমুনা গ্রাম']);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M85'], ['enabled' => true]);
        CurrentBusiness::set($business, Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $owner->getKey())->first());
        Auth::setUser($owner);

        try {
            $by = (string) $owner->getKey();
            Cycles::all($business)->isNotEmpty() || DB::transaction(fn () => self::fill($business, $by));

            // The sales at the arot (M85.04) a round of the hatchery (M85.05), and a cycle that is over with all its costs (M85.06).
            foreach (['App\\Modules\\FishSales\\Database\\Seeders\\FishSalesDemo', 'App\\Modules\\Hatchery\\Database\\Seeders\\HatcheryDemo', 'App\\Modules\\FishProfit\\Database\\Seeders\\FishProfitDemo'] as $more) {
                class_exists($more) && $more::fill($business, $by);
            }
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    /** The demo farm, or null before this seeder ran. */
    public static function business(): ?Business
    {
        return Business::query()->where('name', self::BUSINESS)->where('status', 'active')->whereIn('owner_id', User::query()->where('mobile', '+8801711000001')->select('id'))->first();
    }

    private static function fill(Business $farm, string $by): void
    {
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '1010')->value('id');
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => ['form_key' => (string) Str::uuid()];
        $money = ['pay' => 'now', 'payment_account_id' => $cash];
        $pond = fn (string $name, float $size, array $data = []): LivestockUnit => Ponds::create($farm, $data + $key() + ['name' => $name, 'size' => $size, 'size_unit' => 'decimal', 'notes' => 'নমুনা তথ্য'], $by);
        $big = $pond('বড় পুকুর (নমুনা)', 66, ['depth_ft' => 6, 'water' => 'বৃষ্টি ও নলকূপ']);
        $north = $pond('উত্তর পুকুর (নমুনা)', 33, ['depth_ft' => 5]);
        $south = $pond('দক্ষিণ পুকুর (নমুনা)', 40);
        $nursery = $pond('নার্সারি পুকুর (নমুনা)', 10, ['use' => 'nursery']);

        $lease = Leases::create($farm, $key() + ['ponds' => [(string) $big->getKey()], 'party_name' => 'জমির মালিক (নমুনা)', 'from_on' => $day(400), 'to_on' => CarbonImmutable::parse($day(400))->addYears(2)->subDay()->toDateString(), 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 3300000, 'note' => 'নমুনা'], $by);
        $years = array_values(array_filter(Leases::days($lease), fn (string $d) => $d <= $day(0)));
        Leases::pay($lease, $key() + $money + ['due' => $years[0], 'day' => $day(65), 'amount_paisa' => 3300000, 'note' => 'নমুনা'], $by);
        isset($years[1]) && Leases::pay($lease, $key() + $money + ['due' => $years[1], 'day' => $day(30), 'amount_paisa' => 2000000, 'note' => 'নমুনা'], $by);

        $write = fn (LivestockUnit $u, ?LivestockBatch $b, string $kind, int $ago, array $data) => Records::write($u, $b, $kind, $data + $key() + ['done_on' => $day($ago)], $by);
        $write($big, null, 'water', 65, ['work' => 'lime', 'name' => 'চুন (নমুনা)', 'source' => 'bought', 'cost_paisa' => 90000] + $money);
        $write($south, null, 'water', 4, ['work' => 'lime', 'name' => 'চুন (নমুনা)', 'source' => 'bought', 'cost_paisa' => 60000] + $money);

        $start = fn (LivestockUnit $u, int $ago, array $rows, array $data = []): LivestockBatch => Cycles::start($farm, $data + $key() + $money + ['unit_id' => (string) $u->getKey(), 'starts_on' => $day($ago), 'origin' => 'bought', 'party_name' => 'পোনার হ্যাচারি (নমুনা)', 'note' => 'নমুনা তথ্য', 'rows' => $rows], $by);
        $carp = $start($big, 60, [['name' => 'রুই', 'heads' => 900, 'size' => '৪ ইঞ্চি', 'dead' => 6, 'amount_paisa' => 720000], ['name' => 'কাতলা', 'heads' => 400, 'size' => '৫ ইঞ্চি', 'amount_paisa' => 480000], ['name' => 'মৃগেল', 'heads' => 500, 'size' => '৪ ইঞ্চি', 'amount_paisa' => 300000]], ['target_g' => 1000, 'transport_paisa' => 80000]);
        $pangas = $start($north, 56, [['name' => 'পাঙাশ', 'kg' => 40, 'per_kg' => 30, 'amount_paisa' => 840000]], ['pay' => 'part', 'paid_paisa' => 500000, 'target_g' => 900]);
        $fry = $start($nursery, 20, [['name' => 'রুই', 'kg' => 3, 'per_kg' => 1000, 'size' => 'ধানি', 'amount_paisa' => 450000]]);

        // Feed of every second day; what was bought once a week carries the price.
        foreach (range(59, 1, -2) as $ago) {
            $n = 60 - $ago;
            $priced = fn (float $kg, int $rate) => $n % 7 === 0 ? ['source' => 'bought', 'cost_paisa' => (int) round($kg * $rate * 100)] + $money : ['source' => 'none'];
            $kg = round(8 + 0.35 * $n, 1);
            $write($big, $carp, 'feed', $ago, ['name' => 'মাছের খাবার (নমুনা)', 'qty' => $kg, 'unit' => 'kg', 'kg' => $kg] + $priced($kg, 52));
            $ago <= 55 && $write($north, $pangas, 'feed', $ago, ['name' => 'ভাসমান খাবার (নমুনা)', 'qty' => round($kg * 1.2, 1), 'unit' => 'kg', 'kg' => round($kg * 1.2, 1)] + $priced(round($kg * 1.2, 1), 68));
        }

        $kind = fn (LivestockBatch $b, string $name) => (string) $b->kinds()->where('name', $name)->value('id');
        foreach ([[45, 0.18, 0.3, 0.15], [30, 0.26, 0.42, 0.22], [14, 0.37, 0.58, 0.3]] as [$ago, $rui, $catla, $mrigel]) {
            foreach (['রুই' => $rui, 'কাতলা' => $catla, 'মৃগেল' => $mrigel] as $name => $w) {
                $write($big, $carp, 'weight', $ago, ['qty' => $w, 'sample' => 20, 'kind_id' => $kind($carp, $name)]);
            }

            $write($north, $pangas, 'weight', $ago, ['qty' => round($rui * 1.3, 3), 'sample' => 25]);
        }

        $write($big, $carp, 'death', 33, ['heads' => 7, 'cause' => 'জানা নেই']);
        $write($north, $pangas, 'death', 3, ['heads' => 5, 'cause' => 'জানা নেই']);
        $write($nursery, $fry, 'feed', 2, ['name' => 'নার্সারি খাবার (নমুনা)', 'qty' => 2, 'unit' => 'kg', 'kg' => 2, 'source' => 'none']);
    }
}
