<?php

namespace App\Modules\DiagReferrers\Tests;

use App\Models\AuditLog;
use App\Modules\DiagReferrers\Models\DiagReferralGate;
use App\Modules\DiagReferrers\Support\ReferralGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M77.03 The switch of /admin/referral_fees: shut at the start, opened only by a super admin with a lawyer's opinion. Added by hand (batch 45). */
class ReferralGateTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    private const OPINION = ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    public function test_a_super_admin_opens_it_with_the_opinion_and_shuts_it_with_a_reason(): void
    {
        $this->assertFalse(ReferralGate::open($this->centre));
        $this->refused('shut', fn () => ReferralGate::assertOpen($this->centre));
        $this->signInAdmin();
        $this->whole($this->get(route('admin.referral_fees.index')))->assertSee('আইনজীবীর কোনো মত লেখা নেই')->assertSee('৪.৩.১')->assertSee(ReferralGate::SOURCE)->assertSee('ঢাকা ট্রিবিউন');
        $this->whole($this->withSession(['locale' => 'en'])->get(route('admin.referral_fees.index')))->assertSee('No opinion of a lawyer')->assertSee('Dhaka Tribune');
        $this->withSession(['locale' => 'bn']);

        foreach (array_keys(self::OPINION) as $box) {
            $this->post(route('admin.referral_fees.open'), [$box => ''] + self::OPINION)->assertSessionHasErrors($box);
        }

        $this->post(route('admin.referral_fees.open'), ['opinion_on' => '2027-01-13'] + self::OPINION)->assertSessionHasErrors('opinion_on');
        $this->assertSame(0, DiagReferralGate::query()->count());

        $this->post(route('admin.referral_fees.open'), self::OPINION)->assertSessionHasNoErrors()->assertRedirect(route('admin.referral_fees.index'));
        $this->assertTrue(ReferralGate::open($this->centre));
        $this->whole($this->get(route('admin.referral_fees.index')))->assertSee('অ্যাডভোকেট নমুনা');

        // A new opinion takes the place of the old one.
        $this->travel(5)->minutes();
        $this->post(route('admin.referral_fees.open'), self::OPINION);
        $this->assertSame([2, 1], [DiagReferralGate::query()->count(), DiagReferralGate::query()->notShut()->count()]);
        $now = DiagReferralGate::query()->notShut()->sole();
        $this->post(route('admin.referral_fees.shut', $now), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.referral_fees.shut', $now), ['reason' => 'নতুন মত এসেছে'])->assertSessionHasNoErrors();
        $this->assertFalse(ReferralGate::open($this->centre->fresh()));
        $this->whole($this->get(route('admin.referral_fees.index')))->assertSee('নতুন মত এসেছে');
        $this->assertSame(3, AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'admin.referral_fee.%')->count());
    }

    public function test_others_look_or_stay_out(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(route('admin.referral_fees.index'))->assertOk()->assertDontSee('name="lawyer"', false);
        $this->post(route('admin.referral_fees.open'), self::OPINION)->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.referral_fees.index'))->assertForbidden();
        $this->assertSame(0, DiagReferralGate::query()->count());
    }

    public function test_only_for_a_diagnostic_centre(): void
    {
        $this->openFees();
        $this->assertTrue(ReferralGate::open($this->centre));
        ['business' => $shop] = $this->signInOwner('retail');
        $this->assertFalse(ReferralGate::open($shop));
        $this->get(route('panel.diag_referrers.index'))->assertRedirect();
    }
}
