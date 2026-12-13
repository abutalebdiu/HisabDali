<?php

namespace App\Modules\Vouchers\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\InterBusiness;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M13.08 opening balances and M13.09 owner money and inter-business pairs.
 * Written by hand in batch 4; not run yet (no vendor/ in the build box).
 * The page tests need the new permission keys of the batch report merged.
 */
class OpeningAndOwnerMoneyTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private \App\Models\User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner('retail');
        BusinessBooks::setUp($this->business);
    }

    private function id(string $code, ?Business $business = null): string
    {
        return Account::withoutGlobalScope('business')->where('business_id', ($business ?? $this->business)->getKey())->where('code', $code)->value('id');
    }

    private function balance(string $code, ?Business $business = null): int
    {
        return Account::withoutGlobalScope('business')->find($this->id($code, $business))->balance();
    }

    public function test_opening_posts_only_the_difference_against_opening_equity(): void
    {
        $date = OpeningBalances::defaultDate();
        Posting::post($this->business, $date, ['1010' => ['debit' => 300000], '4010' => ['credit' => 300000]], ['type' => 'test', 'id' => 's'], memo: 'বিক্রি');

        [$voucher, $same] = OpeningBalances::save($this->business, $date, [
            ['account_id' => $this->id('1010'), 'actual_side' => 'debit', 'actual_paisa' => 1000000, 'book_seen_paisa' => 300000],
            ['account_id' => $this->id('1030'), 'actual_side' => 'debit', 'actual_paisa' => 0, 'book_seen_paisa' => 0],
        ], null, $this->owner->getKey());

        $this->assertStringStartsWith('OB-', $voucher->number);
        $this->assertSame(1, $same);
        $this->assertSame(1000000, $this->balance('1010'));
        $this->assertSame(700000, $this->balance('3030'));
        $this->assertSame(700000, OpeningBalances::equity($voucher->load('lines')));
    }

    public function test_opening_is_refused_when_the_books_changed_after_the_page_opened(): void
    {
        $date = OpeningBalances::defaultDate();

        try {
            OpeningBalances::save($this->business, $date, [
                ['account_id' => $this->id('1010'), 'actual_side' => 'debit', 'actual_paisa' => 1000000, 'book_seen_paisa' => 12345],
            ]);
            $this->fail('stale book accepted');
        } catch (VoucherException $e) {
            $this->assertSame('book_changed', $e->codeKey);
        }
    }

    public function test_cash_cannot_be_owed_at_opening(): void
    {
        $this->expectException(VoucherException::class);

        OpeningBalances::save($this->business, OpeningBalances::defaultDate(), [
            ['account_id' => $this->id('1010'), 'actual_side' => 'credit', 'actual_paisa' => 5000, 'book_seen_paisa' => 0],
        ]);
    }

    public function test_the_opening_page_saves_from_the_form(): void
    {
        $date = OpeningBalances::defaultDate();

        $this->get(route('panel.opening_balances.create', ['date' => $date]))->assertOk()->assertSee(__('opening_balances.table.book'));

        $this->post(route('panel.opening_balances.store'), [
            'voucher_date' => $date,
            'rows' => [['account_id' => $this->id('1010'), 'actual_side' => 'debit', 'actual_amount' => '৫০০০০', 'book_seen_paisa' => 0]],
        ])->assertRedirect();

        $this->assertSame(5000000, $this->balance('1010'));
    }

    public function test_owner_money_pages_put_money_in(): void
    {
        $this->get(route('panel.owner_money.create'))->assertOk();

        $this->post(route('panel.owner_money.store'), [
            'direction' => 'in', 'voucher_date' => LedgerReport::today(), 'account_id' => $this->id('1010'),
            'amount' => '২০০০', 'token' => (string) Str::uuid(),
        ])->assertRedirect();

        $this->assertSame(200000, $this->balance('1010'));
        $this->assertSame(200000, $this->balance('3010'));
        $this->get(route('panel.owner_money.index'))->assertOk()->assertSee('২,০০০');
    }

    private function secondBusiness(): Business
    {
        $farm = BusinessSetup::create($this->owner, ['name' => 'পরীক্ষার খামার', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        BusinessBooks::setUp($farm);

        return $farm;
    }

    public function test_inter_business_writes_a_pair_in_both_books(): void
    {
        Posting::post($this->business, LedgerReport::today(), ['1010' => ['debit' => 1000000], '3030' => ['credit' => 1000000]], ['type' => 'test', 'id' => 'o'], memo: 'শুরু');
        $farm = $this->secondBusiness();

        [$sent, $received] = InterBusiness::send($this->business, $farm->getKey(), $this->owner->getKey(), LedgerReport::today(), 400000, $this->id('1010'), $this->id('1010', $farm));

        $this->assertSame($sent->pair_id, $received->pair_id);
        $this->assertSame($farm->getKey(), $sent->counterpart_business_id);
        $this->assertSame($this->business->getKey(), $received->counterpart_business_id);
        $this->assertSame(600000, $this->balance('1010'));
        $this->assertSame(400000, $this->balance('1010', $farm));
        $this->assertSame([$farm->getKey() => 400000], InterBusiness::netByCounterpart($this->business->getKey()));

        // Reversing one half reverses both.
        Vouchers::reverse($sent, 'ভুল ব্যবসায় পাঠানো হয়েছিল', $this->owner->getKey());
        $this->assertTrue($received->fresh()->isReversed());
        $this->assertSame(0, $this->balance('1010', $farm));
    }

    public function test_inter_business_needs_the_same_owner(): void
    {
        $stranger = $this->signInOwner('retail');
        BusinessBooks::setUp($stranger['business']);

        try {
            InterBusiness::send($this->business, $stranger['business']->getKey(), $this->owner->getKey(), LedgerReport::today(), 100, $this->id('1010'), $this->id('1010', $stranger['business']));
            $this->fail('another owner accepted');
        } catch (VoucherException $e) {
            $this->assertSame('not_owner_of_both', $e->codeKey);
        }

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->ofType('inter_business')->count());
    }

    public function test_inter_business_is_refused_when_either_book_is_closed(): void
    {
        $farm = $this->secondBusiness();
        $farm->forceFill(['lock_date' => LedgerReport::today()])->save();

        $this->expectException(VoucherException::class);

        InterBusiness::send($this->business, $farm->getKey(), $this->owner->getKey(), LedgerReport::today(), 100, $this->id('1010'), $this->id('1010', $farm));
    }
}
