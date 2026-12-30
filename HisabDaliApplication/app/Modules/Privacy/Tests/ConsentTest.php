<?php

namespace App\Modules\Privacy\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * M26.04 Consents and "আমার সম্মতি" (/account/consents). Written by hand
 * (not run yet: needs routes/site.php to load module route files).
 * AC-M26.04-01 (rows at registration), AC-M26.04-03 (guardian), AC-M26.04-04
 * (guardian's number is the person's own), FR-M26.04-02 (append-only),
 * FR-M26.04-03 (outdated after a new version), the duplicate edge case,
 * AI switch on and off (MSG-M26.04-07, 08).
 */
class ConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Otp::$sent = [];
    }

    private function publish(string $type, string $version): PolicyDocument
    {
        PolicyDocument::query()->where('doc_type', $type)->where('status', PolicyDocument::PUBLISHED)
            ->update(['status' => PolicyDocument::SUPERSEDED, 'superseded_at' => now()]);

        $doc = new PolicyDocument([
            'doc_type' => $type, 'version' => $version,
            'title_bn' => 'নীতি '.$version, 'title_en' => 'Policy '.$version,
            'body_bn' => 'লেখা', 'body_en' => 'Text',
        ]);
        $doc->forceFill(['status' => PolicyDocument::PUBLISHED, 'published_at' => now()])->save();

        return $doc;
    }

    public function test_registration_rows_and_state(): void
    {
        $terms = $this->publish('terms', '1.0');
        $this->publish('privacy', '1.0');
        $rahim = User::factory()->create();

        Consents::recordRegistration($rahim, 'app', false, null);

        $rows = Consent::query()->where('user_id', $rahim->id)->get();
        $this->assertCount(2, $rows);
        $this->assertSame($terms->id, $rows->firstWhere('consent_type', 'terms')->policy_document_id);
        $this->assertTrue($rows->every(fn ($r) => $r->granted && ! $r->by_guardian && $r->policy_version === '1.0' && $r->channel === 'app'));
        $this->assertSame([], Consents::pendingRequired($rahim));

        // "রাজি আছি" twice writes nothing more.
        $this->assertSame(0, Consents::agree($rahim, ['terms', 'privacy'], 'web'));
        $this->assertSame(2, Consent::query()->count());
    }

    public function test_minor_registration_stores_guardian(): void
    {
        $this->publish('terms', '1.0');
        $this->publish('privacy', '1.0');
        $tanvir = User::factory()->create(['mobile' => '+8801711000011']);

        Consents::recordRegistration($tanvir, 'app', true, ['name' => 'মোঃ হাসান আলী', 'mobile' => '+8801711000009', 'relation' => 'father']);

        $this->assertTrue($tanvir->fresh()->is_minor);
        foreach (Consent::query()->where('user_id', $tanvir->id)->get() as $row) {
            $this->assertTrue($row->by_guardian);
            $this->assertSame('father', $row->guardian_relation);
            $this->assertSame('0009', $row->guardian_mobile_last4);
            $this->assertSame('+8801711000009', $row->guardian_mobile_enc);
            $this->assertNotNull($row->guardian_verified_at);
        }
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.guardian.verified')->exists());
    }

    public function test_rows_are_append_only(): void
    {
        $this->publish('terms', '1.0');
        $this->publish('privacy', '1.0');
        $user = User::factory()->create();
        Consents::recordRegistration($user, 'web', false, null);
        $row = Consent::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $row->forceFill(['granted' => false])->save();
    }

    public function test_new_version_makes_privacy_outdated_until_agreed(): void
    {
        $this->publish('terms', '1.0');
        $this->publish('privacy', '1.0');
        $rahim = User::factory()->create();
        Consents::recordRegistration($rahim, 'app', false, null);

        $this->publish('privacy', '1.1');
        $this->assertSame(['privacy'], Consents::pendingRequired($rahim));

        $this->actingAs($rahim)->get(route('account.consents.index'))
            ->assertOk()
            ->assertSee(__('consents.accept_label'));

        $this->post(route('account.consents.agree'), [])->assertSessionHasErrors('accept');
        $this->post(route('account.consents.agree'), ['accept' => '1'])->assertRedirect(route('account.consents.index'));

        $this->assertSame([], Consents::pendingRequired($rahim));
        $this->assertSame('1.1', Consents::states($rahim)['privacy']['agreed_version']);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.consent.reconsented')->exists());
    }

    public function test_ai_switch_on_and_off(): void
    {
        $rahim = User::factory()->create();
        $this->actingAs($rahim);

        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1'])
            ->assertSessionHas('status', __('consents.msg.ai_granted'));
        $this->assertTrue(Consents::allowsAi($rahim));

        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '0'])
            ->assertSessionHas('status', __('consents.msg.ai_withdrawn'));
        $this->assertFalse(Consents::allowsAi($rahim));

        // Off again writes no third row.
        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '0']);
        $this->assertSame(2, Consent::query()->where('consent_type', 'ai_processing')->count());
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.consent.withdrawn')->exists());

        // Terms cannot be switched here.
        $this->post(route('account.consents.optional'), ['type' => 'terms', 'on' => '0'])->assertSessionHasErrors('type');
    }

    /** Batch 49: a list where the form has one value is refused, it does not break the page. */
    public function test_a_list_instead_of_on_or_off_is_refused(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
        $this->from(route('account.consents.index'))->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => ['x' => '1']])
            ->assertRedirect(route('account.consents.index'))->assertSessionHasErrors('on');
    }

    public function test_minor_needs_the_guardians_code_to_switch_ai_on(): void
    {
        $tanvir = User::factory()->create(['mobile' => '+8801711000011']);
        $tanvir->forceFill(['is_minor' => true])->save();
        $this->actingAs($tanvir);

        // AC-M26.04-04: own number as the guardian's → MSG-M26.04-06, no code sent.
        $this->post(route('account.consents.guardian_code'), ['new_guardian' => '1', 'guardian_name' => 'মোঃ হাসান আলী', 'guardian_mobile' => '01711000011', 'guardian_relation' => 'father'])
            ->assertSessionHasErrors(['guardian_mobile' => __('consents.msg.guardian_same_number')]);
        $this->assertSame([], Otp::$sent);

        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1'])->assertSessionHasErrors('code');

        $this->post(route('account.consents.guardian_code'), ['new_guardian' => '1', 'guardian_name' => 'মোঃ হাসান আলী', 'guardian_mobile' => '০১৭১১০০০০০৯', 'guardian_relation' => 'father'])
            ->assertSessionHas('status');
        $code = end(Otp::$sent);
        $this->assertSame(['guardian_consent', '+8801711000009'], [$code['purpose'], $code['mobile']]);

        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1', 'code' => $code['code']])
            ->assertSessionHas('status', __('consents.msg.ai_granted'));

        $row = Consent::query()->where('consent_type', 'ai_processing')->sole();
        $this->assertTrue($row->by_guardian);
        $this->assertSame('0009', $row->guardian_mobile_last4);

        // Switching off needs no code.
        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '0'])->assertSessionHas('status', __('consents.msg.ai_withdrawn'));
    }
}
