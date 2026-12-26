<?php

namespace App\Modules\UsedPhones\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\PhoneGoods\Database\Seeders\PhoneShopDemoSeeder;
use App\Modules\SalePlans\Database\Seeders\SalePlanDemo;
use App\Modules\SalePlans\Models\SalePlan;
use App\Modules\SalePlans\Support\PlanMoney;
use App\Modules\SalePlans\Support\SalePlans;
use App\Modules\Serials\Support\Serials;
use App\Modules\UsedPhones\Database\Seeders\UsedPhoneDemo;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Support\SellerPapers;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Modules\UsedPhones\Support\UsedFigures;
use App\Modules\UsedPhones\Support\UsedSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M63.04, M63.05 The demo rows can be made twice; the own copy of the data tells no NID; what is personal goes with a closed shop. Added by hand (batch 38). */
class PhoneShopDemoTest extends TestCase
{
    use PhoneShopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPhones();
    }

    public function test_the_demo_twice(): void
    {
        DB::table('serial_numbers')->where('number', $this->imei(1))->update(['number' => PhoneShopDemoSeeder::imei(103)]);
        DB::table('serial_units')->where('number', $this->imei(1))->update(['number' => PhoneShopDemoSeeder::imei(103)]);

        foreach ([1, 2] as $run) {
            UsedPhoneDemo::fill($this->shop, $this->by);
            SalePlanDemo::fill($this->shop, $this->by);
            $this->assertSame(3, UsedPhone::query()->count());
            $this->assertSame(1, SalePlan::query()->count());
        }

        $f = collect(UsedFigures::of($this->shop, UsedPhone::query()->with(['voucher'])->get()));
        $this->assertSame([2, 1], [$f->where('state', 'here')->count(), $f->where('state', 'sold')->count()]);
        $this->assertSame(95000, $f->firstWhere('state', 'sold')['profit']);
        $m = PlanMoney::of(SalePlan::query()->with(['sale', 'rows'])->get());
        $this->assertSame([1, 750000], [reset($m)['late_n'], reset($m)['open']]);
        $this->booksBalance();
    }

    public function test_the_own_copy_and_a_closed_shop(): void
    {
        UsedSettings::save($this->shop, ['ask_paper' => true]);
        $phone = UsedBook::buy($this->shop, $this->used(11, ['nid' => '1987654321', 'told' => true, 'note' => 'ফোনটা রফিকের']), $this->by);
        SalePlans::make($this->shop, ['form_key' => (string) Str::uuid(), 'party_id' => (string) $this->kamal->getKey(), 'items' => [['number' => $this->imei(1), 'price' => '15000']], 'rows' => [['due_on' => '2027-01-26', 'paisa' => 1500000]], 'note' => 'ভাই জামিন', 'guarantor' => ['name' => 'হাবিব']], $this->by);
        $seen = [];

        foreach (ExportSets::business($this->shop)['sets'] as $set) {
            if (in_array($set['key'], ['used_phones', 'used_phone_papers', 'used_phone_exchanges', 'sale_plans', 'sale_plan_rows', 'sale_plan_changes'], true)) {
                $seen[] = $set['key'];
                $set['key'] === 'used_phone_papers' && $this->assertStringNotContainsString('nid', json_encode($set['columns']).json_encode($set['query']->get()));
            }
        }

        $this->assertCount(6, $seen);
        DB::table('businesses')->where('id', $this->shop->getKey())->update(['status' => 'closed']);
        SellerPapers::forget($this->by);
        SalePlans::forget($this->by);
        $this->assertSame(0, DB::table('used_phone_papers')->count());
        $this->assertNull(DB::table('used_phones')->where('id', $phone->getKey())->value('note'));
        $this->assertSame([null, null], array_values((array) DB::table('sale_plans')->first(['note', 'guarantor_id'])));
        $this->assertNotNull(Serials::find($this->shop, $this->imei(11)));
    }
}
