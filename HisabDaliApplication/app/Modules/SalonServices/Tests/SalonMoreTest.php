<?php

namespace App\Modules\SalonServices\Tests;

use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\SalonServices\Database\Seeders\SalonDemoSeeder;
use App\Modules\SalonServices\Support\Services;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M42.01 The price list behind the salon's QR code (M35.02), the data copy, the local demo. Added by hand (batch 26). */
class SalonMoreTest extends TestCase
{
    use RefreshDatabase;
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSalon();
    }

    public function test_the_price_list_is_public_only_when_the_owner_switches_it_on(): void
    {
        $this->salonModule('M35');
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->service('ওয়াক্সিং', 'skin', 45, null);
        $code = QrCodes::make($this->salon, $this->salon, (string) $this->salonOwner->getKey());
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertSee('সেবা ও দামের তালিকা');
        $this->stranger($code->url())->assertOk()->assertDontSee('ফেসিয়াল');

        $this->asSalonOwner();
        $this->put(route('panel.qr_codes.update', $code), ['shows' => ['area', 'salon_prices']])->assertSessionHasNoErrors();
        $html = $this->stranger($code->url())->assertOk()->assertSee('ফেসিয়াল: ৳১,০০০')->assertDontSee('ওয়াক্সিং')->getContent();
        $this->assertStringNotContainsString('মিতু', $html);
        $this->assertStringNotContainsString('1811223355', $html);

        $this->salonModule('M42', false);
        $this->stranger($code->url())->assertOk()->assertDontSee('ফেসিয়াল');
    }

    private function stranger(string $url)
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        $this->flushSession();

        return $this->get($url);
    }

    public function test_a_shop_is_not_offered_the_list(): void
    {
        ['business' => $shop, 'user' => $user] = $this->signInOwner('retail');
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $shop->getKey(), 'module' => 'M35'], ['enabled' => true]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $code = QrCodes::make($shop, $shop, (string) $user->getKey());
        $this->get(route('panel.qr_codes.show', $code))->assertOk()->assertDontSee('সেবা ও দামের তালিকা');
        $this->assertFalse(Services::hasPublicList($shop));
    }

    public function test_the_data_copy_holds_the_salon_of_this_business_only(): void
    {
        Staff::change($this->mitu, ['name' => 'মিতু রানী', 'mobile' => '+8801811223355', 'all_services' => false, 'services' => [(string) $this->haircut->getKey()]]);
        $sets = collect(ExportSets::business($this->salon)['sets'] ?? ExportSets::business($this->salon))->keyBy('key');
        $rows = fn (string $key) => $sets[$key]['query']?->count() ?? \Illuminate\Support\Facades\DB::table($sets[$key]['table'])->where('business_id', $this->salon->getKey())->count();
        $this->assertSame([3, 2, 2, 1], array_map($rows, ['salon_services', 'salon_service_parts', 'salon_staff', 'salon_staff_services']));
    }

    public function test_the_demo_salon_can_be_seeded_twice(): void
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(SalonDemoSeeder::class);
        $this->seed(SalonDemoSeeder::class);
        $business = SalonDemoSeeder::business();
        $this->assertSame('salon', $business->type);
        $this->assertCount(11, Services::active($business));
        $staff = Staff::active($business);
        $this->assertCount(3, $staff);
        $this->assertSame([], Staff::times($staff->firstWhere('name', 'শিউলি আক্তার'), '2026-12-22'));
        $this->assertCount(2, Staff::times($staff->firstWhere('name', 'মুন্নি খাতুন'), '2026-12-22'));
        $this->assertNull(CurrentBusiness::get());
    }
}
