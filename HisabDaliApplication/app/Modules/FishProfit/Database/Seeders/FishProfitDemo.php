<?php

namespace App\Modules\FishProfit\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\PondCosts;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\FishProfit\Support\Counted;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Support\FishSales;
use App\Modules\FishSales\Support\Slips;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Records;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.06 Part of the demo of a fish farm (FishDemoSeeder): one cycle that is
 * over and shows every line of the page of its profit (lease, costs before
 * and after, fish of a nursery, fry of his own, a sale at an arot, one
 * without a slip, fish eaten at home). Everything is invented and marked
 * নমুনা; no figure to go by. Once only. Added by hand (batch 48).
 */
final class FishProfitDemo
{
    private const NURSERY = 'আগের নার্সারি (নমুনা)';

    public static function fill(Business $farm, string $by): void
    {
        $pond = Ponds::all($farm)->first(fn (LivestockUnit $u) => $u->asset->name === 'দক্ষিণ পুকুর (নমুনা)');

        if ($pond === null || Cycles::in($pond) !== null || Ponds::all($farm, true)->contains(fn (LivestockUnit $u) => $u->asset->name === self::NURSERY)) {
            return;
        }

        DB::transaction(function () use ($farm, $by, $pond) {
            $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $farm->getKey())->where('code', '1010')->value('id');
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            $key = fn () => ['form_key' => (string) Str::uuid()];
            $money = ['pay' => 'now', 'payment_account_id' => $cash];
            $bought = fn (int $paisa) => ['source' => 'bought', 'cost_paisa' => $paisa] + $money;
            $write = fn (LivestockUnit $u, ?LivestockBatch $b, string $kind, int $ago, array $data) => Records::write($u, $b, $kind, $data + $key() + ['done_on' => $day($ago)], $by);
            $feed = fn (LivestockBatch $b, int $ago, float $kg, int $paisa) => $write($b->unit, $b, 'feed', $ago, ['name' => 'মাছের খাবার (নমুনা)', 'qty' => $kg, 'unit' => 'kg', 'kg' => $kg] + $bought($paisa));
            $now = fn (LivestockBatch $b) => Cycles::find($farm, (string) $b->getKey());

            Leases::create($farm, $key() + ['ponds' => [(string) $pond->getKey()], 'party_name' => 'দক্ষিণের জমির মালিক (নমুনা)', 'from_on' => $day(300), 'to_on' => CarbonImmutable::parse($day(300))->addYears(2)->subDay()->toDateString(), 'freq' => 'yearly', 'timing' => 'in_arrears', 'amount_paisa' => 1825000, 'note' => 'নমুনা'], $by);
            $write($pond, null, 'water', 245, ['work' => 'lime', 'name' => 'চুন (নমুনা)'] + $bought(70000));

            $small = Ponds::create($farm, $key() + ['name' => self::NURSERY, 'size' => 8, 'size_unit' => 'decimal', 'use' => 'nursery', 'notes' => 'নমুনা তথ্য'], $by);
            $fry = Cycles::start($farm, $key() + $money + ['unit_id' => (string) $small->getKey(), 'starts_on' => $day(260), 'origin' => 'bought', 'note' => 'নমুনা তথ্য', 'rows' => [['name' => 'রুই', 'heads' => 2000, 'kg' => 4, 'amount_paisa' => 300000]]], $by);
            $feed($fry, 250, 40, 240000);

            $old = Cycles::start($farm, $key() + ['unit_id' => (string) $pond->getKey(), 'starts_on' => $day(240), 'origin' => 'had', 'before_paisa' => 350000, 'note' => 'নমুনা তথ্য', 'rows' => [['name' => 'কাতলা', 'heads' => 150, 'kg' => 15]]], $by);
            BeforeFish::join($old, $by);
            Cycles::stock($old, $key() + ['done_on' => $day(238), 'origin' => 'own', 'rows' => [['name' => 'মৃগেল', 'heads' => 300, 'kg' => 6, 'own_value_paisa' => 90000]]], $by);
            Cycles::stock($old, $key() + $money + ['done_on' => $day(236), 'origin' => 'bought', 'transport_paisa' => 20000, 'rows' => [['name' => 'সিলভার কার্প', 'heads' => 100, 'kg' => 5, 'amount_paisa' => 80000]]], $by);
            Moves::write($now($fry), $key() + ['to_unit_id' => (string) $pond->getKey(), 'done_on' => $day(235), 'note' => 'নমুনা', 'rows' => [['kind_id' => (string) $fry->kinds()->value('id'), 'heads' => 800, 'kg' => 16]]], $by);
            Cycles::finish($now($fry), $day(230), ['left_reason' => 'বাকি পোনা অন্য কাজে (নমুনা)'], $by);

            foreach ([[220, 90, 470000], [190, 150, 780000], [160, 190, 990000]] as [$ago, $kg, $paisa]) {
                $feed($old, $ago, $kg, $paisa);
            }

            $write($pond, $old, 'treatment', 200, ['name' => 'মাছের ঔষধ (নমুনা)'] + $bought(45000));
            $write($pond, $old, 'water', 198, ['work' => 'lime', 'name' => 'চুন (নমুনা)'] + $bought(30000));
            $write($pond, $old, 'death', 195, ['heads' => 40, 'cause' => 'জানা নেই']);
            PondCosts::write($farm, $key() + $money + ['done_on' => $day(180), 'kind' => 'guard', 'words' => 'নমুনা', 'cost_paisa' => 300000, 'ponds' => [(string) $pond->getKey()]], $by);

            $kind = fn (string $name) => (string) $old->kinds()->where('name', $name)->value('id');
            $row = fn (string $name, string $kg, int $pieces, array $price = []) => ['batch_id' => (string) $old->getKey(), 'kind_id' => $kind($name), 'kg' => $kg, 'pieces' => $pieces] + $price;
            $sell = fn (string $what, int $ago, array $rows, array $data = []) => FishSales::write($farm, $key() + ['kind' => $what, 'done_on' => $day($ago), 'rows' => $rows, 'note' => 'নমুনা'] + $data, $by);
            $arot = ['party_name' => 'হারুন আড়তদার (নমুনা)', 'crates' => 6];
            $sent = $sell(FishSale::AROT, 142, [$row('রুই', '170', 400), $row('কাতলা', '95', 130)], $arot + ['costs' => ['net' => 60000, 'labour' => 150000, 'carriage' => 90000], 'cost_account_id' => $cash]);
            $ids = $sent->rows()->orderBy('line_no')->pluck('id');
            Slips::write($sent, $key() + ['sold_on' => $day(141), 'slip_no' => '৮৪', 'rows' => [(string) $ids[0] => ['kg' => '167', 'rate_paisa' => 21500, 'rate_by' => 'kg'], (string) $ids[1] => ['kg' => '94', 'rate_paisa' => 24000, 'rate_by' => 'kg']], 'commission_pct' => '3', 'kept' => ['ice' => 25000, 'toll' => 15000], 'pay' => 'now', 'payment_account_id' => $cash, 'note' => 'নমুনা'], $by);
            $sell(FishSale::RETAIL, 141, [$row('মৃগেল', '60', 200, ['rate_paisa' => 18000, 'rate_by' => 'kg']), $row('সিলভার কার্প', '70', 95, ['rate_paisa' => 14000, 'rate_by' => 'kg'])], $money);
            $sell(FishSale::HOME, 141, [$row('রুই', '6', 14)]);
            $sell(FishSale::AROT, 141, [$row('রুই', '45', 110)], $arot);
            Cycles::finish($now($old), $day(140), ['left_reason' => 'পুকুর শুকিয়ে শেষ মাছ ধরা (নমুনা)'], $by);
            $bill = PondCosts::write($farm, $key() + $money + ['done_on' => $day(126), 'kind' => 'power', 'words' => 'নমুনা', 'cost_paisa' => 110000, 'ponds' => [(string) $pond->getKey()]], $by);
            BeforeFish::say($now($old), [], [(string) $bill->getKey()], $by);
            Counted::save($now($old), ['lease' => true, 'linked' => true, 'before' => true, 'own' => true], $by);
        });
    }
}
