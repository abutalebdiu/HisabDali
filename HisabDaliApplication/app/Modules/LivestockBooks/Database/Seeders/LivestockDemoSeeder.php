<?php

namespace App\Modules\LivestockBooks\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\Trades;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M30.02 Local only: two cows, a batch of chickens and a pond of রহিম খামার
 * with feed, milk, weights, purchases and sales. All of it goes the way the
 * pages go and is invented (নমুনা); no dose anywhere. Running it again adds
 * nothing. Added by hand (batch 25).
 */
class LivestockDemoSeeder extends Seeder
{
    public function run(): void
    {
        $farm = app()->environment('local', 'testing') ? Business::query()->where('name', 'রহিম খামার')->where('status', 'active')->first() : null;
        $farm === null ? $this->command?->warn('LivestockDemoSeeder: রহিম খামার is missing; no demo animals.') : self::fill($farm);
    }

    public static function fill(Business $farm): void
    {
        $by = (string) $farm->owner_id;
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '1010')->value('id');

        if ($cash === '' || LivestockUnit::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $farm->getKey(), 'module' => 'M30'], ['enabled' => true]);
        $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
        $key = fn () => ['form_key' => (string) Str::uuid()];
        $unit = fn (string $form, string $kind, string $name, int $ago, array $more = []) => Units::create($farm, $more + $key() + ['form' => $form, 'kind' => $kind, 'name' => $name, 'got' => 'had', 'got_on' => $day($ago), 'notes' => 'নমুনা তথ্য'], $by);
        $record = fn (array $of, string $kind, int $ago, array $data) => Records::write($of[0], $of[1] ?? null, $kind, $data + $key() + ['done_on' => $day($ago), 'note' => 'নমুনা'], $by);
        $feed = fn (array $of, int $ago, string $name, float $kg, int $taka) => $record($of, 'feed', $ago, ['name' => $name, 'qty' => $kg, 'unit' => 'kg', 'source' => 'bought', 'cost_paisa' => $taka * 100, 'pay' => 'now', 'payment_account_id' => $cash]);
        $trade = fn (string $kind, array $of, int $ago, array $lines, array $more = []): LivestockTrade => Trades::write($farm, $of[1] ?? $of[0] ?? null, $more + $key() + ['kind' => $kind, 'what' => 'heads', 'done_on' => $day($ago), 'lines' => $lines, 'pay' => 'now', 'payment_account_id' => $cash, 'note' => 'নমুনা'], $by);

        // A cow for milk and one to fatten.
        $milk = [$unit('animal', 'cow', 'লালী', 60, ['sex' => 'female', 'breed' => 'সংকর', 'colour' => 'লাল'])];
        $ox = [$unit('animal', 'cow', 'কালা মানিক', 50, ['sex' => 'male', 'breed' => 'দেশি', 'colour' => 'কালো', 'got' => 'bought'])];
        $trade('buy', $ox, 50, [['heads' => 1, 'qty' => '140', 'amount_paisa' => 6500000]], ['pay' => 'part', 'paid_paisa' => 5500000, 'party_name' => 'হাটের বেপারি (নমুনা)', 'transport_paisa' => 80000]);
        $feed($ox, 40, 'গমের ভুসি', 120, 6000);
        $feed($milk, 20, 'গমের ভুসি', 60, 3000);
        $record($ox, 'weight', 5, ['qty' => 172, 'sample' => 1]);

        foreach (range(6, 0) as $ago) {
            $record($milk, 'milk', $ago, ['morning' => 5, 'evening' => 3]);
        }

        $trade('sale', $milk, 1, [['qty' => '45', 'amount_paisa' => 337500]], ['what' => 'milk', 'pay' => 'due', 'party_name' => 'মিষ্টির দোকান (নমুনা)']);

        // A batch of chickens: bought, fed, some died, part of them sold.
        $house = $unit('group', 'chicken', 'মুরগির ঘর', 45);
        $flock = [$house, Batches::open($house, $key() + ['title' => 'সোনালি, প্রথম ব্যাচ', 'starts_on' => $day(42), 'breed' => 'সোনালি', 'age_days' => 1, 'source' => 'হ্যাচারি (নমুনা)', 'why' => 'bought', 'rows' => [['heads' => 200, 'kg' => 8]]], $by)];
        $trade('buy', $flock, 42, [['heads' => 200, 'qty' => '8', 'amount_paisa' => 600000]], ['counted' => true]);
        $feed($flock, 30, 'মুরগির ফিড', 380, 21000);
        $record($flock, 'death', 25, ['heads' => 4, 'cause' => 'জানা নেই']);
        $record($flock, 'weight', 3, ['qty' => 0.8, 'sample' => 10]);
        $trade('sale', $flock, 2, [['heads' => 60, 'qty' => '48', 'amount_paisa' => 1440000]], ['commission_paisa' => 40000]);
        $trade('home', $flock, 1, [['heads' => 1, 'qty' => '0.8']]);

        // A pond with two kinds of fish.
        $pond = $unit('pond', 'fish', 'পূর্ব পুকুর', 100, ['ownership' => 'own', 'water_area' => 30, 'depth_ft' => 5]);
        $cycle = [$pond, Batches::open($pond, $key() + ['title' => 'রুই-কাতলা', 'starts_on' => $day(95), 'why' => 'bought', 'rows' => [['name' => 'রুই', 'heads' => 500, 'kg' => 10], ['name' => 'কাতলা', 'heads' => 200, 'kg' => 6]]], $by)];
        [$rui, $katla] = $cycle[1]->kinds()->orderBy('sort')->get()->all();
        $trade('buy', $cycle, 95, [['kind_id' => $rui->getKey(), 'heads' => 500, 'qty' => '10', 'amount_paisa' => 250000], ['kind_id' => $katla->getKey(), 'heads' => 200, 'qty' => '6', 'amount_paisa' => 160000]], ['counted' => true]);
        $feed($cycle, 60, 'খৈল ও কুঁড়া', 100, 4500);
        $record($cycle, 'weight', 4, ['qty' => 0.25, 'sample' => 8, 'kind_id' => $rui->getKey()]);
        $record($cycle, 'weight', 4, ['qty' => 0.4, 'sample' => 5, 'kind_id' => $katla->getKey()]);
        $trade('sale', $cycle, 3, [['kind_id' => $rui->getKey(), 'heads' => 60, 'qty' => '15', 'amount_paisa' => 330000]]);

        // Wages for the poultry house, through the expense form.
        $wages = Account::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '5140')->value('id');
        $wages === null || CategoryVouchers::record($farm, 'expense', ['voucher_date' => $day(10), 'operation_id' => $flock[1]->operation_id, 'notes' => 'মুরগির ঘর পরিষ্কার (নমুনা)', 'lines' => [['account_id' => (string) $wages, 'amount_paisa' => 80000]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 80000]]], $by);
    }
}
