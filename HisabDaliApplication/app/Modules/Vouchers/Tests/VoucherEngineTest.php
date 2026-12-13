<?php

namespace App\Modules\Vouchers\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M13.12 voucher engine (Vouchers::create / reverse) through the types of
 * this module: numbers, totals, posting, replay, refusals, reversal.
 * Written by hand in batch 4; not run yet (no vendor/ in the build box).
 */
class VoucherEngineTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        ['user' => $user, 'business' => $this->business] = $this->signInOwner('retail');
        $this->userId = $user->getKey();
        BusinessBooks::setUp($this->business);

        // Some money in cash to move around.
        Posting::post($this->business, LedgerReport::today(), ['1010' => ['debit' => 5000000], '3030' => ['credit' => 5000000]], ['type' => 'test', 'id' => 'open'], memo: 'শুরু');
    }

    private function id(string $code): string
    {
        return Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    private function transfer(int $amount, int $charge = 0, array $header = []): Voucher
    {
        $lines = [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $this->id('1030'), 'amount_paisa' => $amount],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => $amount],
        ];
        if ($charge > 0) {
            $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => $this->id('5220'), 'paid_from_account_id' => $this->id('1010'), 'amount_paisa' => $charge];
        }

        return Vouchers::create($this->business, 'account_transfer', $header + ['voucher_date' => LedgerReport::today()], $lines, $this->userId);
    }

    public function test_a_transfer_gets_a_number_totals_and_a_balanced_entry(): void
    {
        $voucher = $this->transfer(1000000, 2500);

        $this->assertMatchesRegularExpression('/^TR-\d{2}-SRV0-0001$/', $voucher->number);
        $this->assertSame(1000000, (int) $voucher->subtotal_paisa);
        $this->assertSame(1000000, (int) $voucher->total_paisa);
        $this->assertSame(1000000, (int) $voucher->paid_paisa);
        $this->assertSame(2500, $voucher->chargesPaisa());

        $entry = JournalEntry::withoutGlobalScope('business')->findOrFail($voucher->journal_entry_id);
        $this->assertSame((int) $entry->lines->sum('debit'), (int) $entry->lines->sum('credit'));
        $this->assertSame(1000000, (int) $entry->lines->firstWhere('account_id', $this->id('1030'))->debit);
        $this->assertSame(1002500, (int) $entry->lines->where('account_id', $this->id('1010'))->sum('credit'));
        $this->assertSame(2500, (int) $entry->lines->firstWhere('account_id', $this->id('5220'))->debit);
        $this->assertSame('account_transfer.v1', $entry->posting_rule);
    }

    public function test_numbers_go_up_one_by_one(): void
    {
        $first = $this->transfer(10000);
        $second = $this->transfer(20000);

        $this->assertStringEndsWith('-0001', $first->number);
        $this->assertStringEndsWith('-0002', $second->number);
    }

    public function test_the_same_client_uuid_saves_once(): void
    {
        $uuid = (string) Str::uuid();
        $first = $this->transfer(10000, header: ['client_uuid' => $uuid]);
        $again = $this->transfer(10000, header: ['client_uuid' => $uuid]);

        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertSame(1, Voucher::withoutGlobalScope('business')->ofType('account_transfer')->count());
    }

    public function test_a_transfer_to_the_same_account_is_refused(): void
    {
        try {
            Vouchers::create($this->business, 'account_transfer', ['voucher_date' => LedgerReport::today()], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $this->id('1010'), 'amount_paisa' => 100],
                ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 100],
            ], $this->userId);
            $this->fail('same account accepted');
        } catch (VoucherException $e) {
            $this->assertSame('same_account', $e->codeKey);
        }

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count(), 'nothing is saved when refused');
    }

    public function test_a_non_money_account_is_refused_on_a_transfer(): void
    {
        $this->expectException(VoucherException::class);

        Vouchers::create($this->business, 'account_transfer', ['voucher_date' => LedgerReport::today()], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $this->id('5100'), 'amount_paisa' => 100],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 100],
        ], $this->userId);
    }

    public function test_a_future_date_is_refused(): void
    {
        $this->expectException(VoucherException::class);

        $this->transfer(100, header: ['voucher_date' => now('Asia/Dhaka')->addDay()->toDateString()]);
    }

    public function test_an_unknown_type_is_refused(): void
    {
        try {
            Vouchers::create($this->business, 'no_such_type', ['voucher_date' => LedgerReport::today()], [], $this->userId);
            $this->fail('unknown type accepted');
        } catch (VoucherException $e) {
            $this->assertSame('unknown_type', $e->codeKey);
        }
    }

    public function test_an_account_of_another_business_is_refused(): void
    {
        $other = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($other);
        $foreign = Account::withoutGlobalScope('business')->where('business_id', $other->getKey())->where('code', '1030')->value('id');

        $this->expectException(VoucherException::class);

        Vouchers::create($this->business, 'account_transfer', ['voucher_date' => LedgerReport::today()], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $foreign, 'amount_paisa' => 100],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 100],
        ], $this->userId);
    }

    public function test_reversal_posts_an_opposite_entry_and_marks_the_voucher(): void
    {
        $voucher = $this->transfer(300000, 1000);
        $cashBefore = Account::withoutGlobalScope('business')->find($this->id('1010'))->balance();

        $reversed = Vouchers::reverse($voucher, 'ভুল হিসাবে লেখা হয়েছিল', $this->userId);

        $this->assertTrue($reversed->isReversed());
        $this->assertSame('ভুল হিসাবে লেখা হয়েছিল', $reversed->reversal_reason);
        $this->assertNotNull(JournalEntry::withoutGlobalScope('business')->where('reverses_entry_id', $voucher->journal_entry_id)->first());
        $this->assertSame($cashBefore + 301000, Account::withoutGlobalScope('business')->find($this->id('1010'))->balance());

        $this->expectException(VoucherException::class);
        Vouchers::reverse($reversed->fresh(), 'আবার বাতিলের চেষ্টা', $this->userId);
    }

    public function test_a_short_reason_is_refused(): void
    {
        $voucher = $this->transfer(100);
        [$min] = VoucherSettings::range('reason');

        $this->expectException(VoucherException::class);
        Vouchers::reverse($voucher, str_repeat('ক', $min - 1), $this->userId);
    }

    public function test_owner_money_in_and_out_post_to_capital_and_drawings(): void
    {
        $in = Vouchers::create($this->business, 'owner_money', ['voucher_date' => LedgerReport::today(), 'meta' => ['direction' => 'in']], [
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 500000],
        ], $this->userId);
        $out = Vouchers::create($this->business, 'owner_money', ['voucher_date' => LedgerReport::today(), 'meta' => ['direction' => 'out']], [
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 200000],
        ], $this->userId);

        $this->assertStringStartsWith('OC-', $in->number);
        $this->assertStringStartsWith('OD-', $out->number);

        $inEntry = JournalEntry::withoutGlobalScope('business')->findOrFail($in->journal_entry_id);
        $outEntry = JournalEntry::withoutGlobalScope('business')->findOrFail($out->journal_entry_id);
        $this->assertSame(500000, (int) $inEntry->lines->firstWhere('account_id', $this->id('3010'))->credit);
        $this->assertSame(200000, (int) $outEntry->lines->firstWhere('account_id', $this->id('3020'))->debit);
        $this->assertSame('owner_contribution.v1', $inEntry->posting_rule);
        $this->assertSame('owner_drawing.v1', $outEntry->posting_rule);
    }

    public function test_owner_money_without_a_direction_is_refused(): void
    {
        $this->expectException(VoucherException::class);

        Vouchers::create($this->business, 'owner_money', ['voucher_date' => LedgerReport::today()], [
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $this->id('1010'), 'amount_paisa' => 100],
        ], $this->userId);
    }

    public function test_a_closed_period_is_refused_by_posting_and_nothing_is_saved(): void
    {
        $this->business->forceFill(['lock_date' => LedgerReport::today()])->save();

        try {
            $this->transfer(100);
            $this->fail('closed period accepted');
        } catch (\Throwable $e) {
            $this->assertNotNull(Vouchers::message($e));
        }

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count());
    }
}
