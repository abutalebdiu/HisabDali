<?php

namespace App\Modules\ModuleRegistry\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\BusinessTypes\Database\Seeders\BusinessTypeSeeder;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Models\ModulePilotBusiness;
use App\Modules\ModuleRegistry\Models\ModuleRolloutChange;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Sync\Support\SyncGate;
use App\Support\Business\BusinessSetup;
use App\Support\Fields\CustomFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M24.10 A module goes to chosen districts and businesses first, and what happens when that gets smaller. Added by hand (batch 49). */
class PilotBusinessesTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'আগে কয়েকটা ব্যবসায় দেখে নিতে চাই';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PlatformModuleSeeder::class);
        $this->seed(BusinessTypeSeeder::class);
        $this->flush();
        $this->signInAdmin(['rollout']);
    }

    private function flush(): void
    {
        ModuleCatalog::flush();
        BusinessTypeCatalog::flush();
    }

    private function set(string $code, array $values): void
    {
        PlatformModule::where('key', $code)->firstOrFail()->forceFill($values)->save();
        $this->flush();
    }

    private function business(string $name, string $district = 'dhaka', string $type = 'retail', array $on = []): Business
    {
        $business = BusinessSetup::create(User::factory()->create(), ['name' => $name, 'type' => $type, 'district' => $district, 'upazila' => $district === 'dhaka' ? 'সাভার' : 'শ্রীপুর']);

        foreach ($on as $code) {
            BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => $code], ['enabled' => true]);
        }

        return $business;
    }

    private function isOn(Business $business, string $code): bool
    {
        return (bool) BusinessModule::query()->where('business_id', $business->getKey())->where('module', $code)->value('enabled');
    }

    private function roll(string $code, array $data)
    {
        $this->flush();

        return $this->put(route('admin.modules.rollout.update', $code), $data + ['reason' => self::REASON]);
    }

    private function add(string $code, Business $business, ?string $note = null)
    {
        $this->flush();

        return $this->post(route('admin.modules.pilots.store', $code), ['business' => $business->getKey(), 'note' => $note]);
    }

    /** @return list<string> titles told to the owner */
    private function told(Business $business): array
    {
        return DB::table('notifications')->where('user_id', $business->owner_id)->where('channel', 'in_app')->orderBy('created_at')->orderBy('id')->pluck('title')->all();
    }

    public function test_a_chosen_business_outside_the_district_gets_the_module_and_loses_it_again(): void
    {
        $chosen = $this->business('করিম স্টোর', 'gazipur');
        $other = $this->business('রহিম স্টোর', 'gazipur');
        $this->set('M36', ['rollout' => 'pilot', 'pilot_districts' => ['sylhet']]);

        $this->get(route('admin.modules.pilots.index', ['module' => 'M36', 'q' => 'করিম']))->assertOk()->assertSee('করিম স্টোর')->assertSee('গাজীপুর')->assertDontSee('রহিম স্টোর')
            ->assertDontSee($chosen->owner->localMobile());
        $this->get(route('admin.modules.pilots.index', ['module' => 'M36', 'q' => \App\Support\Display::digits($chosen->owner->localMobile())]))->assertOk()->assertSee('করিম স্টোর');
        $this->add('M36', $chosen, 'উপজেলার প্রথম দোকান')->assertSessionHas('success');
        $this->add('M36', $chosen)->assertSessionHas('success', __('modules.pilots.there_already', ['business' => 'করিম স্টোর']));
        $this->assertSame(1, ModulePilotBusiness::count());
        $this->flush();

        $this->assertTrue(ModuleCatalog::reachesBusiness('M36', $chosen));
        $this->assertFalse(ModuleCatalog::reachesBusiness('M36', $other));
        $this->assertFalse($this->isOn($chosen, 'M36'));   // the owner switches it on, never the platform
        $this->assertSame([__('modules.notice.pilot_offered.title', ['module' => 'AI সহকারী'], 'bn')], $this->told($chosen));
        $this->get(route('admin.modules.show', 'M36'))->assertOk()->assertSee(route('admin.modules.pilots.index', 'M36'));

        BusinessModule::query()->whereIn('business_id', [$chosen->id, $other->id])->where('module', 'M36')->update(['enabled' => true]);
        $this->assertContains('M36', CustomFields::modulesOn($chosen->fresh()));
        $this->assertTrue(SyncGate::moduleOn($chosen->fresh(), 'M36'));
        $this->assertNotContains('M36', CustomFields::modulesOn($other->fresh()));

        $this->get(route('admin.modules.pilots.index', 'M36'))->assertOk()->assertSee('উপজেলার প্রথম দোকান')->assertSee('মডিউল চালু')->assertSee('সরালে বন্ধ হয়ে যাবে');
        $this->delete(route('admin.modules.pilots.destroy', ['M36', $chosen->id]), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->flush();
        $this->delete(route('admin.modules.pilots.destroy', ['M36', $chosen->id]), ['reason' => self::REASON])->assertSessionHas('success', __('modules.pilots.removed_off', ['business' => 'করিম স্টোর']));

        $row = BusinessModule::query()->where('business_id', $chosen->id)->where('module', 'M36')->firstOrFail();
        $this->assertSame([false, 'rollout_removed'], [$row->enabled, $row->off_reason]);
        $this->assertSame(0, ModulePilotBusiness::count());
        $this->assertSame(__('modules.notice.rollout_removed.title', ['module' => 'AI সহকারী'], 'bn'), $this->told($chosen)[1]);
        $this->assertGreaterThan(1, (int) $chosen->fresh()->config_version);
        $this->assertSame(['admin.module.pilot_added', 'admin.module.pilot_removed', 'core.registry.module.disabled'],
            AuditLog::query()->withoutGlobalScopes()->where('business_id', $chosen->id)->where('event', 'like', '%module.%')->orderBy('id')->pluck('event')->all());
        $this->delete(route('admin.modules.pilots.destroy', ['M36', $chosen->id]), ['reason' => self::REASON])->assertSessionHas('error', __('modules.errors.not_on_list'));
    }

    public function test_who_cannot_be_chosen(): void
    {
        $shop = $this->business('করিম স্টোর');
        $mess = $this->business('ছাত্র মেস', 'dhaka', 'mess');
        $this->add('M15', $shop)->assertSessionHas('error');                                   // for everybody
        $this->set('M15', ['rollout' => 'pilot', 'pilot_districts' => ['sylhet']]);
        $this->add('M15', $mess)->assertSessionHas('error', 'ছাত্র মেস: '.__('modules.errors.type_has_it_not'));
        $this->add('M20', $shop)->assertSessionHas('error', 'করিম স্টোর: '.__('modules.errors.not_built'));
        $shop->forceFill(['status' => 'suspended'])->save();
        $this->add('M15', $shop)->assertSessionHas('error', 'করিম স্টোর: '.__('modules.errors.business_stopped'));
        $shop->forceFill(['status' => 'active'])->save();
        $this->set('M34', ['rollout' => 'pilot', 'pilot_districts' => ['sylhet']]);             // M15 needs M34
        $this->add('M15', $shop)->assertSessionHas('error', 'করিম স্টোর: '.__('modules.errors.needs_there', ['modules' => 'M34 · কাগজপত্র ও মেয়াদ']));
        $this->post(route('admin.modules.pilots.store', 'M15'), ['business' => 'x'])->assertSessionHasErrors('business');
        $this->assertSame(0, ModulePilotBusiness::count());

        $this->signInAdmin(['support']);
        $this->get(route('admin.modules.pilots.index', 'M15'))->assertForbidden();
        $this->add('M15', $shop)->assertForbidden();
    }

    public function test_a_smaller_rollout_says_who_loses_it_and_asks_for_the_number(): void
    {
        $dhaka = $this->business('ঢাকার দোকান', 'dhaka', 'retail', ['M79']);
        $gazipur = $this->business('গাজীপুরের দোকান', 'gazipur', 'retail', ['M79']);
        $chosen = $this->business('বাছাই দোকান', 'gazipur', 'retail', ['M79']);
        (new ModulePilotBusiness)->forceFill(['module_id' => PlatformModule::where('key', 'M79')->value('id'), 'business_id' => $chosen->id])->save();
        $data = ['rollout' => 'pilot', 'districts' => ['dhaka']];

        // Looking changes nothing.
        $this->followingRedirects()->from(route('admin.modules.rollout.edit', 'M79'))
            ->put(route('admin.modules.rollout.update', 'M79'), $data + ['look' => '1', 'reason' => ''])->assertOk()
            ->assertSee('এই বদলে যা হবে')->assertSee('গাজীপুরের দোকান')->assertDontSee('ঢাকার দোকান')->assertDontSee('বাছাই দোকান')->assertSee('name="confirm_count"', false);
        $this->assertSame([0, 'all'], [ModuleRolloutChange::count(), PlatformModule::where('key', 'M79')->value('rollout')]);

        $this->roll('M79', $data)->assertSessionHasErrors(['confirm_count' => __('modules.impact.confirm_wrong', ['count' => '১'])]);
        $this->roll('M79', $data + ['confirm_count' => '২'])->assertSessionHasErrors('confirm_count');
        $this->assertTrue($this->isOn($gazipur, 'M79'));
        $this->roll('M79', $data + ['confirm_count' => '১'])->assertSessionHasNoErrors();

        $this->assertSame([true, false, true], [$this->isOn($dhaka, 'M79'), $this->isOn($gazipur, 'M79'), $this->isOn($chosen, 'M79')]);
        $this->assertSame([1, 1, 0], [ModuleRolloutChange::sole()->switched_off, count($this->told($gazipur)), count($this->told($dhaka))]);
        $this->get(route('admin.modules.show', 'M79'))->assertOk()->assertSee(__('modules.impact.switched_off', ['count' => '১']));

        // The same page a second time, opened before the change above.
        $this->roll('M79', ['rollout' => 'off', 'expected' => 'somethingelse'])->assertSessionHasErrors(['rollout' => __('modules.errors.changed_meanwhile')]);

        // Wider again: it is not switched on by itself, the list stays.
        $this->roll('M79', ['rollout' => 'all'])->assertSessionHasNoErrors();
        $this->assertFalse($this->isOn($gazipur, 'M79'));
        $this->assertSame(1, ModulePilotBusiness::count());
    }

    public function test_a_pilot_may_stand_on_chosen_businesses_alone_and_its_needs_must_reach_them(): void
    {
        $shop = $this->business('করিম স্টোর', 'gazipur');
        $this->set('M15', ['rollout' => 'off']);
        $this->roll('M15', ['rollout' => 'pilot'])->assertSessionHasErrors('districts');
        $this->add('M15', $shop)->assertSessionHas('success');
        $this->assertSame([], $this->told($shop));                                             // off: kept for later, nobody is told

        $this->set('M34', ['rollout' => 'pilot', 'pilot_districts' => ['dhaka']]);
        $this->roll('M15', ['rollout' => 'pilot', 'districts' => ['dhaka']])->assertSessionHasErrors('rollout');
        $this->set('M34', ['rollout' => 'all', 'pilot_districts' => []]);
        $this->roll('M15', ['rollout' => 'pilot'])->assertSessionHasNoErrors();
        $this->flush();
        $this->assertTrue(ModuleCatalog::reachesBusiness('M15', $shop));
    }

    public function test_another_part_that_needs_it_stops_the_change(): void
    {
        $farm = $this->business('সবুজ খামার', 'gazipur', 'farm', ['M30', 'M05']);
        // Animals (M30) stand on the farm (M05). They are off for all, but this farm still has them on from before.
        foreach (['M06', 'M07', 'M08', 'M28', 'M57', 'M58', 'M85', 'M27', 'M30'] as $code) {
            $this->set($code, ['rollout' => 'off']);
        }
        BusinessModule::query()->where('business_id', $farm->id)->whereIn('module', ['M06', 'M07', 'M08'])->update(['enabled' => false]);
        $this->roll('M05', ['rollout' => 'pilot', 'districts' => ['dhaka'], 'confirm_count' => 1])->assertSessionHasErrors('rollout');
        $this->assertTrue($this->isOn($farm, 'M05'));
        $this->assertSame('all', PlatformModule::where('key', 'M05')->value('rollout'));
        $this->followingRedirects()->put(route('admin.modules.rollout.update', 'M05'), ['rollout' => 'pilot', 'districts' => ['dhaka'], 'look' => '1'])
            ->assertOk()->assertSee(__('modules.impact.stuck'))->assertSee('সবুজ খামার: গবাদি পশু');

        BusinessModule::query()->where('business_id', $farm->id)->where('module', 'M30')->update(['enabled' => false]);
        $this->roll('M05', ['rollout' => 'pilot', 'districts' => ['dhaka'], 'confirm_count' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($this->isOn($farm, 'M05'));
    }

    public function test_a_chosen_new_owner_finds_it_on_the_page_of_modules_and_english_pages(): void
    {
        $this->set('M79', ['rollout' => 'pilot', 'pilot_districts' => ['sylhet']]);
        ['business' => $business] = $this->signInOwner();
        $this->get(route('panel.modules.index'))->assertOk()->assertDontSee('HR ও বেতন');
        (new ModulePilotBusiness)->forceFill(['module_id' => PlatformModule::where('key', 'M79')->value('id'), 'business_id' => $business->id])->save();
        $this->flush();
        $this->get(route('panel.modules.index'))->assertOk()->assertSee('HR ও বেতন');

        $this->signInAdmin();
        $this->withSession(['locale' => 'en'])->get(route('admin.modules.pilots.index', ['module' => 'M79', 'q' => 'পরীক্ষার']))->assertOk()->assertSee('Chosen businesses')->assertSee('On the list')->assertDontSee('modules.pilots');
        $this->withSession(['locale' => 'en'])->get(route('admin.modules.rollout.edit', 'M79'))->assertOk()->assertSee('See what happens')->assertDontSee('modules.impact');
    }
}
