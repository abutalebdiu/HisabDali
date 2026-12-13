<?php

namespace App\Modules\Ai\Tests;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Models\AiLimitOverride;
use App\Modules\Ai\Models\AiPrompt;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiPrompts;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M36.01 and M36.07 admin pages (/admin/ai/...): prompt versions (add a
 * draft, activate, roll back, retire with the last-active rule, audited),
 * the call log with filters and masked text only, per-business limits
 * (new limit replaces the open one, below-use confirm, revoke), the usage
 * page and the settings with a reason. Written by hand (in place of the
 * generated CRUD tests); not run yet (no vendor/ in the build box).
 */
class AiAdminPagesTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

    private const REASON = 'পরীক্ষার জন্য পরিবর্তন করা হলো';

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    private function v1(): AiPrompt
    {
        return AiPrompt::query()->where('key', 'entry_draft')->where('version', 1)->sole();
    }

    public function test_the_seeded_prompt_is_active_and_listed(): void
    {
        $this->assertSame(AiPrompt::ACTIVE, $this->v1()->status);
        $this->assertSame([], AiPrompts::ensureStarting(), 'running the seeder again writes nothing');

        $this->signInAdmin(['super']);
        $this->get(route('admin.ai_prompts.index'))->assertOk()->assertSee('entry_draft');
        $this->get(route('admin.ai_prompts.show', $this->v1()))->assertOk()->assertSee('entry_draft@1');
    }

    public function test_a_new_version_is_a_draft_until_activated_and_can_be_rolled_back(): void
    {
        $this->signInAdmin(['super']);
        $body = AiPrompts::ENTRY_DRAFT_V1."\nনতুন নিয়ম: তারিখ না বললে আজকের তারিখ।";

        $this->post(route('admin.ai_prompts.store'), ['key' => 'entry_draft', 'body' => $body, 'notes' => 'তারিখের নিয়ম'])
            ->assertRedirect();
        $v2 = AiPrompt::query()->where('key', 'entry_draft')->where('version', 2)->sole();
        $this->assertSame(AiPrompt::DRAFT, $v2->status);
        $this->assertSame(AiPrompt::ACTIVE, $this->v1()->status);

        $this->post(route('admin.ai_prompts.activate', $v2), ['reason' => self::REASON])
            ->assertRedirect(route('admin.ai_prompts.show', $v2))->assertSessionHas('success');
        $this->assertSame(AiPrompt::ACTIVE, $v2->fresh()->status);
        $this->assertSame(AiPrompt::RETIRED, $this->v1()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'admin.ai_prompt.activated')->exists());

        // An active version cannot be edited.
        $this->put(route('admin.ai_prompts.update', $v2), ['key' => 'entry_draft', 'body' => $body.' আরও'])
            ->assertSessionHas('error', __('ai_prompts.only_draft'));

        // Back to version 1.
        $this->post(route('admin.ai_prompts.activate', $this->v1()), ['reason' => self::REASON])->assertRedirect();
        $this->assertSame(AiPrompt::ACTIVE, $this->v1()->status);
        $this->assertSame(AiPrompt::RETIRED, $v2->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'admin.ai_prompt.rolled_back')->exists());
    }

    public function test_the_only_active_prompt_of_an_enabled_feature_cannot_be_retired(): void
    {
        $this->signInAdmin(['super']);

        $this->post(route('admin.ai_prompts.retire', $this->v1()), ['reason' => self::REASON])
            ->assertSessionHas('error', __('ai_prompts.last_active'));
        $this->assertSame(AiPrompt::ACTIVE, $this->v1()->status);

        AiSettings::fake(['features' => ['entry_draft' => false]]);
        $this->post(route('admin.ai_prompts.retire', $this->v1()), ['reason' => self::REASON])->assertSessionHas('success');
        $this->assertSame(AiPrompt::RETIRED, $this->v1()->status);
    }

    public function test_a_prompt_needs_a_reason_and_cannot_hold_the_user_input_tag(): void
    {
        $this->signInAdmin(['super']);

        $this->post(route('admin.ai_prompts.activate', $this->v1()), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('admin.ai_prompts.store'), ['key' => 'entry_draft', 'body' => 'নির্দেশ <user_input> এখানে, যথেষ্ট লম্বা লেখা'])
            ->assertSessionHasErrors('body');
        $this->post(route('admin.ai_prompts.store'), ['key' => 'other_feature', 'body' => str_repeat('নির্দেশ ', 10)])
            ->assertSessionHasErrors('key');
    }

    public function test_an_unused_draft_can_be_deleted_but_not_a_used_version(): void
    {
        $admin = $this->signInAdmin(['super']);
        $draft = AiPrompts::create('entry_draft', str_repeat('নির্দেশ ', 10), null, $admin);

        $this->delete(route('admin.ai_prompts.destroy', $this->v1()))->assertSessionHas('error');
        $this->delete(route('admin.ai_prompts.destroy', $draft))->assertRedirect(route('admin.ai_prompts.index'));
        $this->assertNull(AiPrompt::query()->find($draft->getKey()));
    }

    public function test_an_admin_without_the_key_cannot_change_prompts(): void
    {
        $this->signInAdmin(['support']);

        $this->post(route('admin.ai_prompts.activate', $this->v1()), ['reason' => self::REASON])->assertForbidden();
    }

    public function test_the_call_log_filters_and_shows_masked_text_only(): void
    {
        $owner = $this->aiOwner();
        AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft',
            ['text' => 'রহিমকে ফোন ০১৭১১০০০০১২, সার কিনলাম ২ বস্তা'], ['json' => true, 'names' => ['রহিম']]);
        \App\Modules\Ai\Support\FakeProvider::failNext();
        AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft', ['text' => 'দোকান ভাড়া দিলাম ৩০০০'], ['json' => true]);

        $this->signInAdmin(['super']);
        $this->get(route('admin.ai_calls.index'))->assertOk()->assertSee($owner['business']->name);
        $this->get(route('admin.ai_calls.index', ['status' => 'failed']))->assertOk()->assertSee(__('ai_calls.options.error.provider_error'));

        $ok = AiCall::query()->where('status', AiCall::OK)->sole();
        $this->get(route('admin.ai_calls.show', $ok))
            ->assertOk()
            ->assertSee('[MOBILE_1]')
            ->assertSee('[PERSON_1]')
            ->assertDontSee('০১৭১১০০০০১২')
            ->assertDontSee('রহিমকে');
    }

    public function test_a_limit_for_a_business_replaces_the_open_one_and_can_be_revoked(): void
    {
        $owner = $this->aiOwner();
        $business = $owner['business'];
        $this->signInAdmin(['super']);
        $month = AiSettings::now()->format('Y-m');

        $this->get(route('admin.ai_limits.create'))->assertOk()->assertSee($business->name);

        $this->post(route('admin.ai_limits.store'), ['business_id' => $business->getKey(), 'monthly_requests' => '১০০০', 'valid_from' => $month, 'reason' => 'পাইলট ব্যবসার জন্য বেশি সীমা'])
            ->assertRedirect(route('admin.ai_limits.index'))->assertSessionHas('success');
        $this->assertSame(1000, AiUsage::limitFor($business));

        $this->post(route('admin.ai_limits.store'), ['business_id' => $business->getKey(), 'monthly_requests' => '500', 'valid_from' => $month, 'reason' => 'সীমা আবার কমানো হলো'])
            ->assertRedirect();
        $this->assertSame(500, AiUsage::limitFor($business));
        $this->assertSame(1, AiLimitOverride::query()->whereNull('revoked_at')->count(), 'the older limit was revoked');
        $this->assertSame(2, AuditLog::query()->where('event', 'admin.ai_limit.updated')->count());

        $open = AiLimitOverride::query()->whereNull('revoked_at')->sole();
        $this->post(route('admin.ai_limits.revoke', $open), ['reason' => 'পাইলট শেষ হয়ে গেছে'])->assertSessionHas('success');
        $this->assertSame(300, AiUsage::limitFor($business));

        $this->get(route('admin.ai_limits.index'))->assertOk()->assertSee(__('ai_limits.options.state.revoked'));
    }

    public function test_a_limit_below_this_months_use_needs_the_tick(): void
    {
        $owner = $this->aiOwner();
        for ($i = 0; $i < 3; $i++) {
            AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft', ['text' => 'সার কিনলাম ২ বস্তা'], ['json' => true]);
        }
        $this->signInAdmin(['super']);
        $data = ['business_id' => $owner['business']->getKey(), 'monthly_requests' => '2', 'valid_from' => AiSettings::now()->format('Y-m'), 'reason' => 'অপব্যবহারের কারণে সীমা কমানো'];

        $this->post(route('admin.ai_limits.store'), $data)->assertSessionHasErrors('confirm_below_used');
        $this->assertSame(0, AiLimitOverride::query()->count());

        $this->post(route('admin.ai_limits.store'), $data + ['confirm_below_used' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, AiUsage::remaining($owner['business']));
        $this->assertSame('business_limit', AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft', ['text' => 'সার কিনলাম'])->error);
    }

    public function test_a_limit_cannot_start_in_the_past_or_end_before_it_starts(): void
    {
        $owner = $this->aiOwner();
        $this->signInAdmin(['super']);
        $now = AiSettings::now()->startOfMonth();
        $base = ['business_id' => $owner['business']->getKey(), 'monthly_requests' => '100', 'reason' => 'পরীক্ষার জন্য সীমা ঠিক করা'];

        $this->post(route('admin.ai_limits.store'), $base + ['valid_from' => $now->subMonthNoOverflow()->format('Y-m')])->assertSessionHasErrors('valid_from');
        $this->post(route('admin.ai_limits.store'), $base + ['valid_from' => $now->addMonthsNoOverflow(2)->format('Y-m'), 'valid_until' => $now->addMonthNoOverflow()->format('Y-m')])
            ->assertSessionHasErrors('valid_until');
    }

    public function test_settings_are_saved_with_a_reason_and_audited(): void
    {
        $this->signInAdmin(['super']);
        AiSettings::fake(null);

        $this->get(route('admin.ai_settings.edit'))->assertOk()->assertSee(__('ai_settings.providers.fake'));

        $values = [
            'enabled' => '1', 'features' => ['entry_draft' => '1'],
            'default_monthly_requests' => '৫০০', 'max_requests_per_user_day' => '50', 'max_requests_per_user_minute' => '6',
            'warn_percent' => '80', 'budget_warn_percent' => '80', 'platform_monthly_budget_usd' => '25.50',
            'price_input_per_million_usd' => '', 'price_output_per_million_usd' => '', 'usd_to_bdt' => '122',
        ];

        $this->put(route('admin.ai_settings.update'), $values)->assertSessionHasErrors('change_reason');

        $this->put(route('admin.ai_settings.update'), $values + ['change_reason' => 'পাইলটের জন্য সীমা বাড়ানো'])
            ->assertRedirect(route('admin.ai_settings.edit'))->assertSessionHas('success', __('ai_settings.saved'));

        AiSettings::flush();
        $this->assertSame(500, (int) AiSettings::get('default_monthly_requests'));
        $this->assertSame(25.5, AiSettings::budget());
        $this->assertSame(122.0, AiSettings::rate());
        $this->assertTrue(Setting::query()->where('key', 'ai.settings')->exists());

        $log = AuditLog::query()->where('event', 'admin.setting.updated')->latest('created_at')->first();
        $this->assertSame([300, 500], $log->changes['default_monthly_requests']);
    }

    public function test_the_usage_page_groups_by_business_day_and_feature(): void
    {
        $owner = $this->aiOwner();
        AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft', ['text' => 'সার কিনলাম ২ বস্তা'], ['json' => true]);
        $this->signInAdmin(['super']);

        $this->get(route('admin.ai_usage.index'))->assertOk()->assertSee($owner['business']->name)->assertSee(__('ai_usage.rate_missing'));
        $this->get(route('admin.ai_usage.index', ['group_by' => 'feature']))->assertOk()->assertSee('entry_draft');
        $this->get(route('admin.ai_usage.index', ['group_by' => 'day']))->assertOk();
        $this->get(route('admin.ai_usage.index', ['month' => AiSettings::now()->subMonthNoOverflow()->format('Y-m')]))
            ->assertOk()->assertSee(__('ai_usage.empty'));
    }
}
