<?php

namespace App\Modules\ModuleRegistry\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Fields\CustomFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The owner's switch for the extra parts M35 and M79 (/panel/modules). Added by hand (batch 18). */
class BusinessModulesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        $this->business = $this->signInOwner()['business'];
    }

    /** @return list<string> */
    private function on(): array
    {
        return CustomFields::modulesOn($this->business->fresh());
    }

    public function test_the_owner_switches_hr_on_and_off_and_nothing_is_lost(): void
    {
        $this->assertNotContains('M79', $this->on());
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.modules.index'))->assertDontSee('কর্মচারীর হাজিরা');
        $this->get(route('panel.employees.index'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('HR ও বেতন')->assertSee('চালু করুন');

        $this->put(route('panel.modules.update', 'M79'), ['on' => 'x'])->assertSessionHasErrors('on');
        $this->put(route('panel.modules.update', 'M79'), ['on' => '1'])->assertSessionHas('success');
        $this->assertContains('M79', $this->on());
        $this->get(route('panel.home'))->assertOk()->assertSee('কর্মচারীর হাজিরা');
        $this->post(route('panel.employees.store'), ['name' => 'করিম মিয়া', 'joined_on' => now('Asia/Dhaka')->toDateString(), 'pay_kind' => 'monthly'])->assertSessionHasNoErrors();

        $this->put(route('panel.modules.update', 'M79'), ['on' => '0'])->assertSessionHas('success');
        $this->assertSame([false, 1], [in_array('M79', $this->on(), true), DB::table('employees')->count()]);
        $this->get(route('panel.employees.index'))->assertRedirect(route('panel.home'));
        $this->assertSame(['core.registry.module.enabled', 'core.registry.module.disabled'], AuditLog::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('event', 'like', 'core.registry.module.%abled')->orderBy('created_at')->orderBy('id')->pluck('event')->all());
    }

    public function test_what_a_part_needs_comes_with_it_and_a_missing_one_stops_it(): void
    {
        BusinessModule::query()->where('business_id', $this->business->id)->whereIn('module', ['M33', 'M34', 'M35'])->update(['enabled' => false]);
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('এর সাথে এগুলোও চালু হবে');
        PlatformModule::query()->where('key', 'M33')->update(['rollout' => 'off']);
        ModuleCatalog::flush();
        $this->put(route('panel.modules.update', 'M35'), ['on' => '1'])->assertSessionHas('error');
        $this->assertNotContains('M35', $this->on());

        PlatformModule::query()->where('key', 'M33')->update(['rollout' => 'all']);
        ModuleCatalog::flush();
        // Batch 49: the list first, and nothing happens until the owner said yes to it.
        $this->put(route('panel.modules.update', 'M35'), ['on' => '1'])->assertRedirect(route('panel.modules.ask', 'M35'));
        $this->assertSame([], array_intersect(['M33', 'M34', 'M35'], $this->on()));
        $this->get(route('panel.modules.ask', 'M35'))->assertOk()->assertSee('এগুলোও চালু হবে')->assertSee('কাগজপত্র ও মেয়াদ')->assertSee('name="confirm_dependencies"', false);
        $this->put(route('panel.modules.update', 'M35'), ['on' => '1', 'confirm_dependencies' => '1'])->assertSessionHas('success');
        $this->assertSame([], array_diff(['M33', 'M34', 'M35'], $this->on()));
        $this->put(route('panel.modules.update', 'M35'), ['on' => '0'])->assertSessionHas('success');
        $this->assertSame(['M33', 'M34'], array_values(array_intersect(['M33', 'M34', 'M35'], $this->on())));
    }

    /** M37.05 (batch 24): a transport business starts without stock and may switch it on for its parts. */
    public function test_a_transport_business_may_keep_parts_in_stock(): void
    {
        $this->business->forceFill(['type' => 'transport'])->save();
        BusinessModule::query()->where('business_id', $this->business->id)->where('module', 'M09')->update(['enabled' => false]);
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('নিজের কেনা parts');
        $this->get(route('panel.home'))->assertOk()->assertDontSee('Parts ও মালের তালিকা');
        $this->put(route('panel.modules.update', 'M09'), ['on' => '1'])->assertSessionHas('success');
        $this->assertContains('M09', $this->on());
        $this->get(route('panel.home'))->assertOk()->assertSee('Parts ও মালের তালিকা');
        $this->get(route('panel.items.index'))->assertOk();
    }

    public function test_only_the_owner_and_only_the_parts_of_the_type(): void
    {
        // Always on, a part of the online shop (M15), another type's own part, not known.
        foreach (['M13', 'M17', 'M42', 'M99'] as $code) {
            $this->put('/panel/modules/'.$code, ['on' => '0'])->assertNotFound();
            $this->get('/panel/modules/'.$code)->assertNotFound();
        }
        // Not offered where the admin has not opened it.
        PlatformModule::query()->where('key', 'M79')->update(['rollout' => 'pilot', 'pilot_districts' => json_encode(['sylhet'])]);
        ModuleCatalog::flush();
        $this->put(route('panel.modules.update', 'M79'), ['on' => '1'])->assertNotFound();

        $this->signInStaff($this->business, 'manager');
        // Batch 49 (FR-M31.03-01): a manager looks, the others do not.
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('শুধু ব্যবসার মালিক')->assertDontSee('চালু করুন')->assertDontSee('/panel/modules/M', false);
        $this->get(route('panel.modules.ask', 'M35'))->assertForbidden();
        $this->put(route('panel.modules.update', 'M35'), ['on' => '1'])->assertForbidden();
        $this->get(route('panel.modules.settings', 'M09'))->assertForbidden();
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.modules.index'))->assertForbidden();
    }
}
