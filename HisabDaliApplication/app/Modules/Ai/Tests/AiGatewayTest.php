<?php

namespace App\Modules\Ai\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M36.01 The AI gateway (THE AI CONTRACT): the check order of
 * BR-M36.01-01, masking before anything leaves (only masked text reaches
 * the provider and the log), the replay of a client_request_id, the
 * per-user and business limits of M36.07 with the refund of a failed call.
 * Written by hand with the offline FakeProvider only; not run yet (no
 * vendor/ in the build box).
 */
class AiGatewayTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

    private const SALE = 'করিম মিয়াকে ৫ মণ ধান বেচলাম ১২০০ করে, ০১৭১১০০০০১২';

    private const KINDS = ['sale', 'purchase', 'expense', 'collection', 'income', 'supplier_payment'];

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

    private function draft(array $owner, string $text = self::SALE, array $opts = [])
    {
        return AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft',
            ['text' => $text, 'allowed_kinds' => self::KINDS, 'kind_hint' => null],
            $opts + ['json' => true, 'required_keys' => ['result'], 'names' => ['করিম মিয়া']]);
    }

    private function usage(array $owner): ?AiUsageMonth
    {
        return AiUsageMonth::query()->where('business_id', $owner['business']->getKey())->first();
    }

    public function test_a_draft_is_made_from_masked_text_and_given_back_unmasked(): void
    {
        $owner = $this->aiOwner();

        $r = $this->draft($owner);

        $this->assertTrue($r->ok);
        $this->assertFalse($r->limited);
        $this->assertSame('sale', $r->json['draft_kind']);
        $this->assertSame('করিম মিয়া', $r->json['party']['placeholder'], 'placeholders are turned back into the real words');
        $this->assertSame('entry_draft@1', $r->promptVersion);

        // Only masked text reached the provider.
        $this->assertCount(1, FakeProvider::$calls);
        $sent = json_encode(FakeProvider::$calls[0], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('০১৭১১০০০০১২', $sent);
        $this->assertStringNotContainsString('করিম', $sent);
        $this->assertStringContainsString('[MOBILE_1]', $sent);
        $this->assertStringContainsString('[PERSON_1]', $sent);

        // One ok row, with the hash of the masked input and no personal data.
        $call = AiCall::query()->sole();
        $this->assertSame($r->callId, (string) $call->getKey());
        $this->assertSame(AiCall::OK, $call->status);
        $this->assertSame('[PERSON_1]কে ৫ মণ ধান বেচলাম ১২০০ করে, [MOBILE_1]', $call->masked_input);
        $this->assertSame(hash('sha256', $call->masked_input), $call->masked_input_hash);
        $this->assertSame(['mobile' => 1, 'person' => 1], $call->masked_counts['input']);
        $this->assertGreaterThan(0, $call->input_tokens);

        $stored = json_encode(DB::table('ai_calls')->get(), JSON_UNESCAPED_UNICODE).json_encode(AuditLog::query()->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('০১৭১১০০০০১২', $stored);
        $this->assertStringNotContainsString('করিম', $stored);

        $this->assertSame(1, $this->usage($owner)->requests);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.draft.created')->exists());
    }

    public function test_the_emergency_switch_refuses_before_anything_happens(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['enabled' => false]);

        $r = $this->draft($owner);

        $this->assertFalse($r->ok);
        $this->assertSame('paused', $r->error);
        $this->assertSame(__('ai_gateway.errors.paused'), $r->message);
        $this->assertSame([], FakeProvider::$calls);
        $this->assertSame(0, AiCall::query()->count());
    }

    public function test_module_off_no_consent_and_not_a_member_are_refused(): void
    {
        $owner = $this->aiOwner();

        $this->enableAi($owner['business'], false);
        $this->assertSame('module_disabled', $this->draft($owner)->error);
        $this->enableAi($owner['business']);

        $stranger = User::factory()->create();
        $this->consentAi($stranger);
        $this->assertSame('forbidden', $this->draft(['business' => $owner['business'], 'user' => $stranger])->error);

        $staff = User::factory()->create();
        $this->assertSame('forbidden', AiGateway::complete($owner['business'], $staff, 'entry_draft', 'entry_draft', ['text' => 'সার কিনলাম'])->error);

        \App\Modules\Privacy\Support\Consents::setOptional($owner['user'], 'ai_processing', false, 'web');
        $this->assertSame('consent_required', $this->draft($owner)->error);

        $this->assertSame([], FakeProvider::$calls);
        $this->assertSame(0, AiCall::query()->count());
    }

    public function test_empty_and_too_long_input_are_refused_without_a_row(): void
    {
        $owner = $this->aiOwner();

        $this->assertSame('input_empty', $this->draft($owner, '   ')->error);

        $r = $this->draft($owner, str_repeat('ক', 501));
        $this->assertSame('input_too_long', $r->error);
        $this->assertSame(__('ai_gateway.errors.input_too_long', ['max' => \App\Support\Display::number('500')]), $r->message);

        $this->assertSame(0, AiCall::query()->count());
        $this->assertNull($this->usage($owner));
    }

    public function test_the_same_client_request_id_is_answered_from_the_log(): void
    {
        $owner = $this->aiOwner();
        $id = (string) Str::uuid();

        $first = $this->draft($owner, self::SALE, ['client_request_id' => $id]);
        $again = $this->draft($owner, self::SALE, ['client_request_id' => $id]);

        $this->assertTrue($again->ok);
        $this->assertTrue($again->replayed);
        $this->assertSame($first->callId, $again->callId);
        $this->assertSame($first->json, $again->json);
        $this->assertCount(1, FakeProvider::$calls);
        $this->assertSame(1, AiCall::query()->count());
        $this->assertSame(1, $this->usage($owner)->requests);
    }

    public function test_the_business_month_limit_stops_the_next_call(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['default_monthly_requests' => 1]);

        $this->assertTrue($this->draft($owner)->ok);
        $r = $this->draft($owner);

        $this->assertFalse($r->ok);
        $this->assertTrue($r->limited);
        $this->assertSame('business_limit', $r->error);
        $this->assertStringContainsString(\App\Support\Display::number('1'), $r->message);
        $this->assertCount(1, FakeProvider::$calls);

        $usage = $this->usage($owner);
        $this->assertSame(1, $usage->requests);
        $this->assertSame(1, $usage->requests_blocked);
        $this->assertSame(1, AiCall::query()->where('status', AiCall::BLOCKED)->where('error', 'business_limit')->count());
        $this->assertNotNull($usage->warned_100_at);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.limit.reached')->exists());
    }

    public function test_a_business_limit_of_zero_stops_every_call(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['default_monthly_requests' => 0]);

        $this->assertSame('business_limit', $this->draft($owner)->error);
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_a_failed_call_gives_the_request_back(): void
    {
        $owner = $this->aiOwner();
        FakeProvider::failNext();

        $r = $this->draft($owner);

        $this->assertFalse($r->ok);
        $this->assertFalse($r->limited);
        $this->assertSame('provider_error', $r->error);

        $call = AiCall::query()->sole();
        $this->assertSame(AiCall::FAILED, $call->status);
        $this->assertTrue($call->refunded);

        $usage = $this->usage($owner);
        $this->assertSame(0, $usage->requests);
        $this->assertSame(1, $usage->requests_failed);
    }

    public function test_an_answer_that_is_not_json_is_invalid_output_and_refunded(): void
    {
        $owner = $this->aiOwner();
        FakeProvider::respond(['text' => 'এটা JSON নয়', 'input_tokens' => 10, 'output_tokens' => 3]);

        $r = $this->draft($owner);

        $this->assertSame('invalid_output', $r->error);
        $this->assertSame(0, $this->usage($owner)->requests);
        $this->assertSame(13, (int) $this->usage($owner)->input_tokens + (int) $this->usage($owner)->output_tokens);
    }

    public function test_a_number_the_model_wrote_is_masked_in_the_log(): void
    {
        $owner = $this->aiOwner();
        FakeProvider::respond(['text' => json_encode(['result' => 'draft', 'note' => 'ফোন ০১৯১১২২২৩৩৩'], JSON_UNESCAPED_UNICODE), 'input_tokens' => 5, 'output_tokens' => 5]);

        $r = $this->draft($owner);

        $this->assertTrue($r->ok);
        $call = AiCall::query()->sole();
        $this->assertStringNotContainsString('০১৯১১২২২৩৩৩', (string) $call->masked_output);
        $this->assertSame(['mobile' => 1], $call->masked_counts['output']);
        $this->assertTrue(AuditLog::query()->where('event', 'ai.assistant.masking.anomaly')->exists());
    }

    public function test_the_per_user_minute_and_day_limits(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['max_requests_per_user_minute' => 2]);

        $this->assertTrue($this->draft($owner)->ok);
        $this->assertTrue($this->draft($owner)->ok);
        $minute = $this->draft($owner);
        $this->assertSame('user_minute_limit', $minute->error);
        $this->assertTrue($minute->limited);
        $this->assertSame(2, AiCall::query()->count(), 'the minute limit writes no row');

        $this->travel(2)->minutes();
        AiSettings::fake(['max_requests_per_user_day' => 2]);
        $day = $this->draft($owner);
        $this->assertSame('user_day_limit', $day->error);
        $this->assertSame(1, AiCall::query()->where('error', 'user_day_limit')->count());
        $this->assertSame(2, $this->usage($owner)->requests);
    }

    public function test_the_platform_budget_pauses_every_business(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['platform_monthly_budget_usd' => 2.0]);
        DB::table('ai_usage_monthly')->insert([
            'id' => (string) Str::uuid7(), 'business_id' => $owner['business']->getKey(), 'month' => AiSettings::month(),
            'limit_requests' => 300, 'cost_usd' => 2.5, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $r = $this->draft($owner);

        $this->assertSame('platform_budget', $r->error);
        $this->assertTrue($r->limited);
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_no_active_prompt_is_provider_down_and_refunded(): void
    {
        $owner = $this->aiOwner();
        DB::table('ai_prompts')->update(['status' => 'retired', 'retired_at' => now()]);

        $r = $this->draft($owner);

        $this->assertSame('provider_down', $r->error);
        $this->assertSame(0, $this->usage($owner)->requests);
    }
}
