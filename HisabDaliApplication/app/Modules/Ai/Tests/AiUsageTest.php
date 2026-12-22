<?php

namespace App\Modules\Ai\Tests;

use App\Modules\Ai\Models\AiLimitOverride;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M36.07 AI usage and monthly limit per business (AiUsage: the contract's
 * remaining, canUse and monthTotals; overrides; warnings once a month;
 * the owner's page). Written by hand with the FakeProvider only; not run
 * yet (no vendor/ in the build box).
 */
class AiUsageTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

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

    private function askAi(array $owner): void
    {
        AiGateway::complete($owner['business'], $owner['user'], 'entry_draft', 'entry_draft', ['text' => 'সার কিনলাম ২ বস্তা ১৫০০ টাকা করে'], ['json' => true]);
    }

    private function override(array $owner, int $n, string $from, ?string $until = null, array $more = []): AiLimitOverride
    {
        $o = new AiLimitOverride(['business_id' => $owner['business']->getKey(), 'monthly_requests' => $n, 'valid_from' => $from, 'valid_until' => $until, 'reason' => 'পাইলট ব্যবসার জন্য বেশি']);
        $o->forceFill($more)->save();

        return $o;
    }

    public function test_month_totals_remaining_and_can_use(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['default_monthly_requests' => 10]);
        $this->travelTo(now()->setTimezone('Asia/Dhaka')->setDate(2027, 1, 15)->setTime(10, 0));

        $this->askAi($owner);
        $this->askAi($owner);

        $t = AiUsage::monthTotals($owner['business']);
        $this->assertSame('2027-01', $t['month']);
        $this->assertSame(2, $t['used']);
        $this->assertSame(10, $t['limit']);
        $this->assertSame(8, $t['remaining']);
        $this->assertSame('2027-02-01', $t['resets_on']);
        $this->assertSame('ok', $t['state']);
        $this->assertSame(8, AiUsage::remaining($owner['business']));
        $this->assertTrue(AiUsage::canUse($owner['business'], 'entry_draft'));

        AiSettings::fake(['default_monthly_requests' => 10, 'features' => ['entry_draft' => false]]);
        $this->assertFalse(AiUsage::canUse($owner['business'], 'entry_draft'));

        $this->enableAi($owner['business'], false);
        AiSettings::fake(['default_monthly_requests' => 10]);
        $this->assertFalse(AiUsage::canUse($owner['business'], 'entry_draft'));

        // Last month is its own row.
        $this->assertSame(0, AiUsage::monthTotals($owner['business'], '2026-12')['used']);
    }

    public function test_an_override_covering_the_month_replaces_the_default(): void
    {
        $owner = $this->aiOwner();
        $month = AiSettings::now()->startOfMonth();

        $this->override($owner, 1000, $month->toDateString(), $month->addMonthsNoOverflow(2)->endOfMonth()->toDateString());
        $this->assertSame(1000, AiUsage::limitFor($owner['business']));

        // Not yet in force, ended, or revoked: the default applies.
        DB::table('ai_limit_overrides')->delete();
        $this->override($owner, 50, $month->addMonthNoOverflow()->toDateString());
        $this->assertSame(300, AiUsage::limitFor($owner['business']));
        $this->assertSame(50, AiUsage::limitFor($owner['business'], $month->addMonthNoOverflow()->format('Y-m')));

        DB::table('ai_limit_overrides')->delete();
        $this->override($owner, 50, $month->toDateString(), null, ['revoked_at' => now()]);
        $this->assertSame(300, AiUsage::limitFor($owner['business']));
    }

    public function test_the_warnings_come_once_at_eighty_and_once_at_a_hundred_percent(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['default_monthly_requests' => 5, 'warn_percent' => 80]);

        for ($i = 0; $i < 3; $i++) {
            $this->askAi($owner);
        }
        $row = AiUsage::row($owner['business']);
        $this->assertNull($row->warned_80_at);

        $this->askAi($owner); // 4 of 5 = 80%
        $row = AiUsage::row($owner['business']);
        $this->assertNotNull($row->warned_80_at);
        $this->assertNull($row->warned_100_at);
        $first = $row->warned_80_at;

        $this->askAi($owner); // 5 of 5
        $row = AiUsage::row($owner['business']);
        $this->assertEquals($first, $row->warned_80_at, 'the 80% notice is not sent again');
        $this->assertNotNull($row->warned_100_at);
        $this->assertSame('reached', AiUsage::monthTotals($owner['business'])['state']);
        $this->assertSame(1, \App\Models\AuditLog::query()->where('event', 'ai.assistant.limit.reached')->count());
    }

    public function test_failed_calls_do_not_use_the_limit(): void
    {
        $owner = $this->aiOwner();
        \App\Modules\Ai\Support\FakeProvider::failNext();
        \App\Modules\Ai\Support\FakeProvider::failNext();

        $this->askAi($owner);
        $this->askAi($owner);
        $this->askAi($owner);

        $t = AiUsage::monthTotals($owner['business']);
        $this->assertSame(1, $t['used']);
        $this->assertSame(2, $t['failed']);
    }

    public function test_the_owner_sees_the_month_on_the_usage_page(): void
    {
        $owner = $this->aiOwner();
        AiSettings::fake(['default_monthly_requests' => 10]);
        $this->askAi($owner);

        $this->get(route('panel.ai_usage.show'))
            ->assertOk()
            ->assertSee(__('ai_usage.remaining', ['n' => \App\Support\Display::number('9')]))
            ->assertSee(__('ai_usage.members_title'));

        $this->getJson(route('panel.ai_usage.json'))
            ->assertOk()
            ->assertJson(['used' => '1', 'limit' => '10', 'remaining' => '9', 'state' => 'ok']);
    }

    public function test_the_page_says_so_when_ai_is_off_for_the_business(): void
    {
        $owner = $this->signInOwner();

        $this->get(route('panel.ai_usage.show'))->assertOk()->assertSee(__('ai_usage.module_off'));
        $this->getJson(route('panel.ai_usage.json'))->assertStatus(403)->assertJsonPath('error.code', 'MODULE_DISABLED');
    }

    public function test_a_viewer_without_the_key_cannot_open_the_page(): void
    {
        $owner = $this->aiOwner();
        $this->signInStaff($owner['business'], 'viewer');

        $this->get(route('panel.ai_usage.show'))->assertForbidden();
    }
}
