<?php

namespace App\Modules\SmsPacks\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Sms\Models\SmsWalletEntry;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsGrant;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M24.12 Free SMS for a business (pilot or promotion): the grant row, the
 * wallet credit with reason "grant" through SmsWallet::credit, the audit
 * entry, and who may give it (SRS R1 Part 7 §7.9, BR-M24.12-04). Written
 * by hand in batch 5; not run yet (no vendor/ in the build box). Needs
 * the Sms module (Agent G) for the wallet.
 */
class SmsGrantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function business(): Business
    {
        $owner = User::factory()->create();
        $business = BusinessSetup::create($owner, ['name' => 'রহিম ট্রেডার্স', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        return $business;
    }

    public function test_a_grant_adds_sms_to_the_balance_and_is_audited(): void
    {
        $business = $this->business();
        $this->signInAdmin(['super']);

        $this->get(route('admin.sms_grants.create', ['find' => 'রহিম']))->assertOk()->assertSee('রহিম ট্রেডার্স');

        $this->post(route('admin.sms_grants.store'), [
            'business_id' => $business->getKey(), 'sms_count' => '৫০', 'reason' => 'পাইলটে যোগ দেওয়ার জন্য',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $grant = SmsGrant::query()->firstOrFail();
        $this->assertSame(50, (int) $grant->sms_count);
        $this->assertSame(50, SmsWallet::balance($business));
        $this->assertSame(50, (int) $grant->balance_after);

        $entry = SmsWalletEntry::withoutGlobalScope('business')->where('business_id', $business->getKey())->firstOrFail();
        $this->assertSame('grant', $entry->reason);
        $this->assertSame(50, (int) $entry->change);
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.sms_grant.created')->exists());
    }

    public function test_a_reason_is_needed_and_a_suspended_business_gets_nothing(): void
    {
        $business = $this->business();
        $this->signInAdmin(['super']);

        $this->post(route('admin.sms_grants.store'), ['business_id' => $business->getKey(), 'sms_count' => '50', 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $business->forceFill(['status' => 'suspended'])->save();
        $this->post(route('admin.sms_grants.store'), ['business_id' => $business->getKey(), 'sms_count' => '50', 'reason' => 'প্রচারের জন্য'])
            ->assertSessionHasErrors('business_id');

        $this->assertSame(0, SmsGrant::query()->count());
    }

    public function test_support_and_finance_cannot_give_sms_until_the_billing_keys_exist(): void
    {
        $business = $this->business();

        // Stand-in key admin.settings.update (super only) until admin.billing.sms_grant.create is added.
        $this->signInAdmin(['finance']);
        $this->post(route('admin.sms_grants.store'), ['business_id' => $business->getKey(), 'sms_count' => '50', 'reason' => 'প্রচারের জন্য'])
            ->assertForbidden();

        $this->signInAdmin(['support']);
        $this->get(route('admin.sms_grants.index'))->assertForbidden();
    }
}
