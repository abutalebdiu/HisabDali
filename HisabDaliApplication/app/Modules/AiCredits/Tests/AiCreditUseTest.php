<?php

namespace App\Modules\AiCredits\Tests;

use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiCredits\Models\AiCreditEntry;
use App\Modules\AiCredits\Models\AiCreditWalletAccount;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Support\AiCreditWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M32.07 Using AI credit: the free drafts of the month go first, then
 * credit; a failed draft gives back what it took, once; never below 0; the
 * low and used-up notices once each; one business never uses another's
 * credit. Written by hand in batch 11; not run yet (no vendor/ in the build
 * box).
 */
class AiCreditUseTest extends TestCase
{
    use AiCreditTestSetup;
    use AiTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aiSetUp();
        AiCreditSettings::fake([]);
        AiSettings::fake(['default_monthly_requests' => 1]);
    }

    protected function tearDown(): void
    {
        AiCreditSettings::flush();
        $this->aiTearDown();
        parent::tearDown();
    }

    private function month(): string
    {
        return now('Asia/Dhaka')->startOfMonth()->toDateString();
    }

    public function test_free_drafts_go_first_then_credit_then_refused(): void
    {
        ['business' => $business, 'user' => $user] = $this->aiOwner();
        $this->credit($business, 2);

        $free = AiUsage::reserve($business, $this->month(), 'entry_draft', $user);
        $this->assertTrue($free['ok']);
        $this->assertFalse($free['credit']);
        $this->assertSame(2, AiCreditWallet::balance($business));

        $this->assertTrue(AiUsage::canUse($business, 'entry_draft'));
        $paid = AiUsage::reserve($business, $this->month(), 'entry_draft', $user);
        $this->assertTrue($paid['ok']);
        $this->assertTrue($paid['credit']);
        $this->assertSame(1, AiCreditWallet::balance($business));

        AiUsage::reserve($business, $this->month(), 'entry_draft', $user);
        $this->assertSame(0, AiCreditWallet::balance($business));
        $this->assertFalse(AiUsage::reserve($business, $this->month(), 'entry_draft', $user)['ok']);
        $this->assertFalse(AiUsage::canUse($business, 'entry_draft'));

        $totals = AiUsage::monthTotals($business);
        $this->assertSame(1, $totals['used']);
        $this->assertSame(2, $totals['credit_drafts']);
    }

    public function test_a_failed_draft_gives_back_what_it_took(): void
    {
        ['business' => $business, 'user' => $user] = $this->aiOwner();
        $this->credit($business, 5);

        AiUsage::reserve($business, $this->month(), 'entry_draft', $user);
        AiUsage::reserve($business, $this->month(), 'entry_draft', $user);
        AiUsage::settle($business, $this->month(), false, 0, 0, 0.0, 0);

        $this->assertSame(5, AiCreditWallet::balance($business));
        $row = AiUsageMonth::query()->withoutGlobalScopes()->where('business_id', $business->getKey())->sole();
        $this->assertSame(1, (int) $row->requests);
        $this->assertSame(0, (int) $row->credit_requests);
        $this->assertSame(1, (int) $row->requests_failed);
    }

    public function test_credit_is_given_back_only_once(): void
    {
        ['business' => $business, 'user' => $user] = $this->aiOwner();
        $this->credit($business, 5);

        $entry = AiCreditWallet::spend($business, 'entry_draft', (string) $user->getKey());
        $this->assertTrue(AiCreditWallet::giveBack((string) $entry->getKey()));
        $this->assertFalse(AiCreditWallet::giveBack((string) $entry->getKey()));
        $this->assertSame(5, AiCreditWallet::balance($business));
    }

    public function test_the_cost_map_is_used_and_the_balance_never_goes_below_zero(): void
    {
        ['business' => $business] = $this->aiOwner();
        AiCreditSettings::fake(['costs' => ['photo_draft' => 3]]);
        $this->credit($business, 4);

        $this->assertSame(-3, (int) AiCreditWallet::spend($business, 'photo_draft')->change);
        $this->assertNull(AiCreditWallet::spend($business, 'photo_draft'));
        $this->assertSame(1, AiCreditWallet::balance($business));
        $this->assertNotNull(AiCreditWallet::spend($business, 'entry_draft'));
        $this->assertSame(0, AiCreditWallet::balance($business));
    }

    public function test_the_low_and_empty_notices_are_marked_once(): void
    {
        ['business' => $business] = $this->aiOwner();
        AiCreditSettings::fake(['low_balance_alert' => 2]);
        $this->credit($business, 4);

        $level = fn () => AiCreditWalletAccount::withoutGlobalScope('business')->where('business_id', $business->getKey())->value('alert_level');

        AiCreditWallet::spend($business, 'entry_draft');
        $this->assertNull($level());
        AiCreditWallet::spend($business, 'entry_draft');
        $this->assertSame(AiCreditWalletAccount::LOW, $level());
        AiCreditWallet::spend($business, 'entry_draft');
        $this->assertSame(AiCreditWalletAccount::LOW, $level());
        AiCreditWallet::spend($business, 'entry_draft');
        $this->assertSame(AiCreditWalletAccount::EMPTY, $level());

        // New credit: the next low balance is news again.
        $this->credit($business, 50);
        $this->assertNull($level());
    }

    public function test_one_business_never_uses_the_credit_of_another(): void
    {
        ['business' => $rich] = $this->aiOwner();
        $this->credit($rich, 10);
        ['business' => $poor] = $this->aiOwner();

        $this->assertNull(AiCreditWallet::spend($poor, 'entry_draft'));
        $this->assertSame(10, AiCreditWallet::balance($rich));
        $this->assertSame(0, AiCreditEntry::withoutGlobalScope('business')->where('business_id', $poor->getKey())->count());
    }

    public function test_the_usage_page_shows_the_credit(): void
    {
        ['business' => $business] = $this->aiOwner();
        $this->credit($business, 7);

        $this->get(route('panel.ai_usage.show'))->assertOk()->assertSee(route('panel.ai_credits.index'));
        $this->get(route('panel.ai_credits.index'))->assertOk()->assertSee(__('ai_credits.packs_title'));
        $this->get(route('panel.ai_credits.book'))->assertOk()->assertSee(__('ai_credits.reasons.grant'));
    }
}
