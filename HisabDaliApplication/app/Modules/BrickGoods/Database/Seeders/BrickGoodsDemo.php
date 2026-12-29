<?php

namespace App\Modules\BrickGoods\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\BrickGoods\Models\BrickGood;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSales\Support\BrickSales;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local demo for M72.04 in "নমুনা ইটভাটা": the usual classes with rates, one sorting and two trucks, one paid and one half owed. Called by BrickDemoSeeder with the kiln open; every name, rate and number is invented. Safe to run again. Added by hand (batch 43). */
final class BrickGoodsDemo
{
    public static function fill(Business $b, string $by): void
    {
        $season = Seasons::running($b);

        // Its papers may be there from an earlier run whose tables were rolled back.
        if ($season === null || BrickGood::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->exists() || Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'brick_stock')->exists()) {
            return;
        }

        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $b->getKey(), 'module' => 'M12'], ['enabled' => true]);
        ModuleCatalog::flush();
        ModuleSwitch::flush();
        DB::transaction(function () use ($b, $by, $season) {
            $day = fn (int $ago) => CarbonImmutable::now('Asia/Dhaka')->subDays($ago)->toDateString();
            Classes::usual($b, $by);

            foreach (Classes::all($b) as $class) {
                Classes::change($b, $class, ['grade' => $class->grade, 'rate' => ['one' => '11000', 'two' => '9000', 'picket' => '10000', 'broken' => '3000'][$class->grade]]);
            }

            $id = Classes::all($b)->mapWithKeys(fn (BrickGood $g, string $id) => [$g->grade => $id])->all();
            Sortings::write($b, $season, ['form_key' => (string) Str::uuid(), 'day' => $day(2), 'classes' => [$id['one'] => 40000, $id['two'] => 15000, $id['picket'] => 5000, $id['broken'] => 2000], 'words' => 'নমুনা'], $by);
            $truck = fn (array $more) => BrickSales::write($b, $more + ['form_key' => (string) Str::uuid(), 'words' => 'নমুনা', 'driver' => 'নমুনা চালক'], $by);
            $truck(['day' => $day(1), 'rows' => [$id['one'] => ['pieces' => 3000, 'rate' => '11000']], 'truck' => 'নমুনা ট্রাক ১', 'place' => 'নমুনা বাজার', 'pay' => 'now']);
            $truck(['day' => $day(0), 'rows' => [$id['one'] => ['pieces' => 2000, 'rate' => '11000'], $id['two'] => ['pieces' => 1000, 'rate' => '8800']], 'new_party_name' => 'নমুনা ঠিকাদার', 'hire' => '1500', 'truck' => 'নমুনা ট্রাক ২', 'place' => 'নমুনা সাইট', 'pay' => 'part', 'paid' => '15000']);
        });
    }
}
