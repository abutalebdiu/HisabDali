<?php

namespace App\Modules\Profile\Tests;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M01.04 Multi-role and role switch (SRS R1 Part 2a M01.04): every active
 * membership with its role (AC-M01.04-01), switching only to one's own
 * businesses and remembering it, the role of the opened business applies,
 * the combined summary hides figures without core.report.summary.view and
 * adds only own businesses to the total (AC-M01.04-02), no audit for a
 * switch (§11). Added by hand.
 */
class MyBusinessesTest extends TestCase
{
    use RefreshDatabase;

    /** রহিম owns রহিম খামার and is Data entry in করিম এগ্রো (the SRS story). */
    private function story(): array
    {
        $rahim = User::factory()->create(['name' => 'রহিম উদ্দিন']);
        $karim = User::factory()->create(['name' => 'করিম মিয়া']);
        $farm = BusinessSetup::create($rahim, ['name' => 'রহিম খামার', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $agro = BusinessSetup::create($karim, ['name' => 'করিম এগ্রো', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        $role = Role::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('key', 'data_entry')->firstOrFail();
        $m = new Membership(['name' => $rahim->name, 'mobile' => $rahim->mobile, 'role_id' => $role->getKey()]);
        $m->forceFill(['business_id' => $agro->getKey(), 'user_id' => $rahim->getKey(), 'status' => Membership::ACTIVE, 'joined_at' => now()])->save();

        $this->actingAs($rahim)->withSession([CurrentBusiness::SESSION_KEY => $farm->getKey()]);
        $this->freshAccess();

        return compact('rahim', 'karim', 'farm', 'agro');
    }

    public function test_the_list_shows_both_businesses_with_their_roles(): void
    {
        ['farm' => $farm, 'agro' => $agro] = $this->story();

        $json = $this->getJson(route('account.api.businesses'))->assertOk()->json();
        $rows = collect($json['data'])->keyBy('id');

        $this->assertSame('owner', $rows[(string) $farm->getKey()]['role_key']);
        $this->assertSame('data_entry', $rows[(string) $agro->getKey()]['role_key']);
        $this->assertSame('ডাটা এন্ট্রি', $rows[(string) $agro->getKey()]['role_name_bn']);
        $this->assertMatchesRegularExpression('/^m-[0-9a-f]{16}$/', (string) $rows[(string) $agro->getKey()]['menu_version']);
        $this->assertSame(2, $json['meta']['total']);

        $this->get(route('account.businesses.index'))->assertOk()->assertSee('রহিম খামার')->assertSee('করিম এগ্রো');
    }

    public function test_switching_opens_the_other_business_with_its_own_role_and_is_remembered(): void
    {
        ['rahim' => $rahim, 'agro' => $agro] = $this->story();

        $this->post(route('panel.switch'), ['business_id' => $agro->getKey()])
            ->assertRedirect(route('panel.home'))
            ->assertSessionHas(CurrentBusiness::SESSION_KEY, $agro->getKey())
            ->assertSessionHas('success', 'এখন দেখছেন: করিম এগ্রো');

        $this->assertSame((string) $agro->getKey(), (string) $rahim->fresh()->last_business_id);
        $this->assertSame(0, AuditLog::query()->where('event', 'core.account.business.switched')->count());

        // The Data entry role applies: the staff page is closed to him there.
        $this->freshAccess();
        $this->get(route('panel.staff.index'))->assertForbidden();
    }

    public function test_switching_twice_changes_nothing_and_a_stranger_business_is_not_found(): void
    {
        ['agro' => $agro] = $this->story();
        $stranger = BusinessSetup::create(User::factory()->create(), ['name' => 'অন্যের দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        $this->postJson(route('panel.switch'), ['business_id' => $agro->getKey()])->assertOk()->assertJsonPath('business.id', (string) $agro->getKey());
        $this->postJson(route('panel.switch'), ['business_id' => $agro->getKey()])->assertOk();
        $this->post(route('panel.switch'), ['business_id' => $stranger->getKey()])->assertNotFound();
        $this->post(route('panel.switch'), ['business_id' => 'not-a-uuid'])->assertNotFound();
    }

    public function test_a_removed_membership_is_not_listed_or_opened(): void
    {
        ['rahim' => $rahim, 'agro' => $agro] = $this->story();
        Membership::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('user_id', $rahim->getKey())
            ->update(['status' => Membership::REMOVED]);

        $this->assertSame(1, $this->getJson(route('account.api.businesses'))->json('meta.total'));
        $this->post(route('panel.switch'), ['business_id' => $agro->getKey()])->assertNotFound();
    }

    public function test_summary_hides_figures_without_the_key_and_adds_only_own_businesses(): void
    {
        ['farm' => $farm, 'agro' => $agro] = $this->story();

        $json = $this->getJson(route('account.api.summary'))->assertOk()->json();
        $rows = collect($json['businesses'])->keyBy('id');

        $this->assertSame('0.00', $rows[(string) $farm->getKey()]['cash_bank']);
        $this->assertTrue($rows[(string) $farm->getKey()]['in_owner_total']);
        $this->assertNull($rows[(string) $agro->getKey()]['cash_bank']);
        $this->assertFalse($rows[(string) $agro->getKey()]['in_owner_total']);
        $this->assertSame(1, $json['owner_total']['businesses']);
        $this->assertSame('0.00', $json['owner_total']['profit']);
        $this->assertTrue($json['inter_business']['matched']);
        $this->assertSame(now('Asia/Dhaka')->startOfMonth()->toDateString(), $json['period']['from']);

        $this->get(route('account.businesses.summary'))->assertOk()->assertSee('এটি শুধু দেখার জন্য। প্রতিটি ব্যবসার হিসাব আলাদা।');
    }

    public function test_a_manager_with_the_key_sees_figures_but_the_business_stays_out_of_the_total(): void
    {
        ['agro' => $agro, 'rahim' => $rahim] = $this->story();
        $manager = Role::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('key', 'manager')->firstOrFail();
        $manager->permissions()->firstOrCreate(['permission' => 'core.report.summary.view']);
        Membership::withoutGlobalScope('business')->where('business_id', $agro->getKey())->where('user_id', $rahim->getKey())
            ->update(['role_id' => $manager->getKey()]);

        $json = $this->getJson(route('account.api.summary'))->assertOk()->json();
        $row = collect($json['businesses'])->firstWhere('id', (string) $agro->getKey());

        $this->assertSame('0.00', $row['cash_bank']);
        $this->assertFalse($row['in_owner_total']);
        $this->assertSame(1, $json['owner_total']['businesses']);
    }

    public function test_a_custom_period_in_the_future_is_refused(): void
    {
        $this->story();

        $this->getJson(route('account.api.summary', ['period' => 'custom', 'from' => now()->toDateString(), 'to' => now()->addDays(5)->toDateString()]))
            ->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_a_person_with_no_business_gets_an_empty_list(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson(route('account.api.businesses'))->assertOk()->assertJsonPath('meta.total', 0);
        $this->get(route('account.businesses.index'))->assertOk()->assertSee(__('my_businesses.empty'));
    }
}
