<?php

namespace App\Modules\Vouchers\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M13.12 voucher list, detail, print and reverse; M13.08 transfer pages.
 * Written by hand in batch 4; not run yet (no vendor/ in the build box).
 * Needs the new permission keys of the batch report (Permissions::rows())
 * merged: until then even the owner is refused on these routes.
 */
class VoucherPagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->business = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($this->business);
        Posting::post($this->business, LedgerReport::today(), ['1010' => ['debit' => 5000000], '3030' => ['credit' => 5000000]], ['type' => 'test', 'id' => 'open'], memo: 'শুরু');
    }

    private function id(string $code): string
    {
        return Account::query()->where('code', $code)->value('id');
    }

    private function postTransfer(array $change = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.transfers.store'), $change + [
            'voucher_date' => LedgerReport::today(),
            'from_account_id' => $this->id('1010'),
            'to_account_id' => $this->id('1030'),
            'amount' => '১০০০',
            'charge_amount' => '১৫',
            'notes' => 'বিকাশে পাঠানো',
            'token' => (string) Str::uuid(),
        ]);
    }

    public function test_the_transfer_form_lists_money_accounts_only(): void
    {
        $this->get(route('panel.transfers.create'))
            ->assertOk()
            ->assertSee(Account::query()->where('code', '1030')->first()->optionLabel())
            ->assertDontSee(Account::query()->where('code', '5100')->first()->optionLabel());
    }

    public function test_a_transfer_is_saved_and_opens_on_the_voucher_page(): void
    {
        $response = $this->postTransfer();

        $voucher = Voucher::query()->ofType('account_transfer')->firstOrFail();
        $response->assertRedirect(route('panel.vouchers.show', $voucher));
        $this->assertSame(100000, (int) $voucher->total_paisa);
        $this->assertSame(1500, $voucher->chargesPaisa());

        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee($voucher->number)->assertSee(__('vouchers.show.ledger'));
        $this->get(route('panel.vouchers.print', $voucher))->assertOk()->assertSee($voucher->number);
        $this->get(route('panel.transfers.index'))->assertOk()->assertSee($voucher->number);
    }

    public function test_pressing_save_twice_saves_once(): void
    {
        $token = (string) Str::uuid();
        $this->postTransfer(['token' => $token]);
        $this->postTransfer(['token' => $token]);

        $this->assertSame(1, Voucher::query()->ofType('account_transfer')->count());
    }

    public function test_the_same_account_on_both_sides_is_refused(): void
    {
        $this->postTransfer(['to_account_id' => $this->id('1010')])->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_the_list_filters_by_type_and_number(): void
    {
        $this->postTransfer();
        $voucher = Voucher::query()->firstOrFail();

        $this->get(route('panel.vouchers.index', ['type' => 'account_transfer']))
            ->assertOk()->assertSee($voucher->number)->assertSee(__('vouchers.totals.note'));
        $this->get(route('panel.vouchers.index', ['q' => 'XX-NOPE']))
            ->assertOk()->assertSee(__('vouchers.list_empty'));
    }

    public function test_the_owner_reverses_with_a_reason(): void
    {
        $this->postTransfer();
        $voucher = Voucher::query()->firstOrFail();

        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');

        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'ভুল হিসাবে পাঠানো হয়েছিল'])
            ->assertRedirect(route('panel.vouchers.show', $voucher));

        $this->assertTrue($voucher->fresh()->isReversed());
    }

    public function test_a_viewer_sees_no_reverse_and_cannot_reverse(): void
    {
        $this->postTransfer();
        $voucher = Voucher::query()->firstOrFail();

        $this->signInStaff($this->business, 'viewer');

        $this->post(route('panel.vouchers.reverse', $voucher), ['reason' => 'ভুল হিসাবে পাঠানো হয়েছিল'])->assertForbidden();
        $this->assertTrue($voucher->fresh()->isPosted());
    }

    public function test_a_voucher_of_another_business_is_not_found(): void
    {
        $this->postTransfer();
        $voucher = Voucher::query()->firstOrFail();

        $this->signInOwner('retail');

        $this->get(route('panel.vouchers.show', $voucher))->assertNotFound();
    }

    public function test_staff_never_see_owner_money_in_the_list(): void
    {
        $this->post(route('panel.owner_money.store'), [
            'direction' => 'out', 'voucher_date' => LedgerReport::today(), 'account_id' => $this->id('1010'),
            'amount' => '500', 'token' => (string) Str::uuid(),
        ])->assertRedirect();
        $number = Voucher::query()->ofType('owner_money')->value('number');
        // The owner sees it; this page also uses up the "saved" message, which names the voucher.
        $this->get(route('panel.vouchers.index', ['date_from' => '2000-01-01']))->assertOk()->assertSee($number);

        $this->signInStaff($this->business, 'manager');

        $this->get(route('panel.vouchers.index', ['date_from' => '2000-01-01']))->assertOk()->assertDontSee($number);
        $this->get(route('panel.owner_money.index'))->assertForbidden();
    }
}
