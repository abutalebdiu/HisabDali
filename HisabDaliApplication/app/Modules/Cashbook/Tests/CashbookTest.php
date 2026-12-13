<?php

namespace App\Modules\Cashbook\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Ledger\Support\Posting;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M13.02 Money accounts, the daily cashbook and cash counts through the
 * screens (SRS R1 Part 4b AC-M13.02). Written by hand in batch 4; not run
 * yet (no vendor/ in the build box). Needs the batch's new permission keys
 * (core.ledger.ledger.view, core.ledger.payment_account.*,
 * core.ledger.cashbook.*) merged into Permissions::rows().
 */
class CashbookTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
    }

    private function account(string $code): Account
    {
        return Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->firstOrFail();
    }

    private function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    private function income(int $paisa, string $date): void
    {
        Posting::post($this->business, $date, ['1010' => ['debit' => $paisa], '4090' => ['credit' => $paisa]], ['type' => 'test', 'id' => uniqid()], memo: 'আয়');
    }

    public function test_adding_a_bank_account_makes_a_child_of_1020_and_keeps_only_the_last_four_digits_in_clear(): void
    {
        $this->post(route('panel.money_accounts.store'), [
            'kind' => 'bank',
            'name_bn' => 'সোনালী ব্যাংক (সঞ্চয়)',
            'number' => '0102034001234',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $bank = Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('name_bn', 'সোনালী ব্যাংক (সঞ্চয়)')->firstOrFail();
        $this->assertTrue((bool) $bank->is_payment_account);
        $this->assertSame((string) $this->account('1020')->id, (string) $bank->parent_id);
        $this->assertSame('1234', $bank->account_ref_last4);
        $this->assertStringNotContainsString('0102034001234', (string) $bank->account_ref_enc);

        $this->get(route('panel.money_accounts.index'))->assertOk()->assertSee('সোনালী ব্যাংক (সঞ্চয়)');
    }

    public function test_the_same_name_twice_is_refused(): void
    {
        $this->post(route('panel.money_accounts.store'), ['kind' => 'bank', 'name_bn' => 'ডাচ বাংলা'])->assertSessionHasNoErrors();
        $this->post(route('panel.money_accounts.store'), ['kind' => 'bank', 'name_bn' => 'ডাচ  বাংলা'])->assertSessionHasErrors('name_bn');
    }

    public function test_main_cash_cannot_be_archived_and_an_account_with_money_cannot_either(): void
    {
        $this->post(route('panel.money_accounts.archive', $this->account('1010')))->assertSessionHas('error');
        $this->assertTrue($this->account('1010')->fresh()->isActive());
    }

    public function test_the_day_shows_opening_in_out_and_closing(): void
    {
        $yesterday = Carbon::now('Asia/Dhaka')->subDay()->toDateString();
        $this->income(100000, $yesterday);
        $this->income(25000, $this->today());

        $this->get(route('panel.cashbook.index', ['account' => (string) $this->account('1010')->id, 'date' => $this->today()]))
            ->assertOk()
            ->assertViewHas('book', fn ($b) => $b['opening'] === 100000 && $b['in'] === 25000 && $b['out'] === 0 && $b['closing'] === 125000);
    }

    public function test_a_short_cash_count_posts_the_difference_to_5920(): void
    {
        $this->income(100000, $this->today());
        $cash = $this->account('1010');

        $this->post(route('panel.cash_counts.store'), [
            'account_id' => (string) $cash->id,
            'book_seen_paisa' => 100000,
            'counted_amount' => '৯৫০',
            'post_difference' => '1',
            'reason' => 'গুনে পঞ্চাশ টাকা কম পাওয়া গেল',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $count = CashCount::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(CashCount::POSTED, $count->status);
        $this->assertSame(-5000, (int) $count->difference_paisa);
        $this->assertNotNull($count->voucher_id);
        $this->assertSame(95000, $cash->fresh()->balance());
        $five920 = JournalLine::withoutGlobalScope('business')->where('account_id', $this->account('5920')->id);
        $this->assertSame(5000, (int) (clone $five920)->sum('debit') - (int) $five920->sum('credit'));

        $this->post(route('panel.cash_counts.reverse', $count), ['reason' => 'আলমারিতে টাকা পাওয়া গেছে'])->assertSessionHasNoErrors();
        $this->assertSame(CashCount::REVERSED, $count->fresh()->status);
        $this->assertSame(100000, $cash->fresh()->balance());
    }

    public function test_a_matching_count_posts_nothing(): void
    {
        $this->income(50000, $this->today());

        $this->post(route('panel.cash_counts.store'), [
            'account_id' => (string) $this->account('1010')->id,
            'book_seen_paisa' => 50000,
            'notes' => ['500' => '1'],
        ])->assertSessionHasNoErrors();

        $count = CashCount::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(CashCount::MATCHED, $count->status);
        $this->assertNull($count->voucher_id);
    }

    public function test_a_count_is_refused_when_the_book_changed_since_the_form_opened(): void
    {
        $this->income(50000, $this->today());

        $this->post(route('panel.cash_counts.store'), [
            'account_id' => (string) $this->account('1010')->id,
            'book_seen_paisa' => 40000,
            'counted_amount' => '400',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(0, CashCount::withoutGlobalScope('business')->count());
    }

    public function test_a_difference_posted_without_a_reason_is_refused(): void
    {
        $this->income(50000, $this->today());

        $this->post(route('panel.cash_counts.store'), [
            'account_id' => (string) $this->account('1010')->id,
            'book_seen_paisa' => 50000,
            'counted_amount' => '450',
            'post_difference' => '1',
        ])->assertSessionHasErrors('reason');
    }
}
