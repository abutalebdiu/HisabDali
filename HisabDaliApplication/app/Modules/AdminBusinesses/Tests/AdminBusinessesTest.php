<?php

namespace App\Modules\AdminBusinesses\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M24.02 Businesses (PG-D05): list, filters, details without books,
 * suspend and restore with a reason and an audit entry the owner also
 * sees (SRS FR-M24.02-06, -07, -09, -10, -12; AC-M24.02-05). Written by
 * hand: the module has no add or edit form.
 */
class AdminBusinessesTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'অপব্যবহারের অভিযোগ, তদন্ত চলছে';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function business(string $name = 'রহিম খামার', string $type = 'farm', string $district = 'bogura', string $mobile = '+8801711000001'): Business
    {
        $owner = User::factory()->create(['name' => 'রহিম উদ্দিন', 'mobile' => $mobile]);
        $business = BusinessSetup::create($owner, ['name' => $name, 'type' => $type, 'district' => $district, 'upazila' => 'শিবগঞ্জ']);
        CurrentBusiness::clear();

        return $business;
    }

    public function test_list_filters_by_type_status_and_district_and_masks_the_owner(): void
    {
        $farm = $this->business();
        $shop = $this->business('করিম স্টোর', 'retail', 'dhaka', '+8801811000002');
        $shop->forceFill(['trial_ends_on' => now()->subDays(3)->toDateString()])->save();
        $this->signInAdmin(['support']);

        $this->get(route('admin.businesses.index'))->assertOk()->assertSee('রহিম খামার')->assertSee('করিম স্টোর')
            ->assertSee('•••••••০০০১')->assertDontSee('01711000001');
        $this->get(route('admin.businesses.index', ['type' => 'farm']))->assertOk()->assertSee('রহিম খামার')->assertDontSee('করিম স্টোর');
        $this->get(route('admin.businesses.index', ['district' => 'dhaka']))->assertOk()->assertSee('করিম স্টোর')->assertDontSee('রহিম খামার');
        $this->get(route('admin.businesses.index', ['status' => 'trial']))->assertOk()->assertSee('রহিম খামার')->assertDontSee('করিম স্টোর');
        $this->get(route('admin.businesses.index', ['status' => 'active']))->assertOk()->assertSee('করিম স্টোর')->assertDontSee('রহিম খামার');
        $this->get(route('admin.businesses.index', ['q' => '০১৮১১০০০০০২']))->assertOk()->assertSee('করিম স্টোর')->assertDontSee('রহিম খামার');
        $this->get(route('admin.businesses.show', $farm))->assertOk()->assertSee('রহিম খামার')->assertSee(__('businesses.count.staff'));
    }

    public function test_support_admin_cannot_suspend(): void
    {
        $business = $this->business();
        $this->signInAdmin(['support']);

        $this->post(route('admin.businesses.suspend', $business), ['reason' => self::REASON])->assertForbidden();
        $this->assertSame('active', $business->fresh()->status);
    }

    public function test_suspend_and_restore_are_audited_in_the_business_log(): void
    {
        $business = $this->business();
        $admin = $this->signInAdmin(['operations']);

        $this->post(route('admin.businesses.suspend', $business), ['reason' => self::REASON])
            ->assertRedirect(route('admin.businesses.show', $business))
            ->assertSessionHas('success');

        $business->refresh();
        $this->assertSame('suspended', $business->status);
        $this->assertSame(self::REASON, $business->suspended_reason);

        // A second click finds it already suspended: no change, still one event (§9 duplicates).
        $this->post(route('admin.businesses.suspend', $business), ['reason' => self::REASON])->assertSessionHas('error');

        $log = AuditLog::query()->where('event', 'like', 'admin.%')->sole();
        $this->assertSame('admin.business.suspended', $log->event);
        $this->assertSame($business->getKey(), $log->business_id);
        $this->assertSame($admin->getKey(), $log->actor_user_id);
        $this->assertSame(self::REASON, $log->meta['reason']);

        $this->post(route('admin.businesses.restore', $business), ['reason' => 'তদন্ত শেষ, কোনো সমস্যা পাওয়া যায়নি'])->assertSessionHas('success');
        $this->assertSame('active', $business->fresh()->status);
        $this->assertNull($business->fresh()->suspended_reason);
        $this->assertSame(2, AuditLog::query()->where('business_id', $business->getKey())->where('event', 'like', 'admin.%')->count());
    }

    public function test_reason_is_required(): void
    {
        $business = $this->business();
        $this->signInAdmin(['operations']);

        $this->post(route('admin.businesses.suspend', $business), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame('active', $business->fresh()->status);
    }

    public function test_a_closed_business_is_read_only(): void
    {
        $business = $this->business();
        $business->forceFill(['status' => 'closed'])->save();
        $this->signInAdmin(['operations']);

        $this->post(route('admin.businesses.suspend', $business), ['reason' => self::REASON])->assertSessionHas('error', __('businesses.closed_read_only'));
        $this->post(route('admin.businesses.restore', $business), ['reason' => self::REASON])->assertSessionHas('error', __('businesses.closed_read_only'));
        $this->assertSame('closed', $business->fresh()->status);
        $this->assertSame(0, AuditLog::query()->where('event', 'like', 'admin.%')->count());
    }

    public function test_admins_without_the_view_key_get_403(): void
    {
        $business = $this->business();
        $this->signInAdmin(['content']);

        $this->get(route('admin.businesses.index'))->assertForbidden();
        $this->get(route('admin.businesses.show', $business))->assertForbidden();
    }
}
