<?php

namespace App\Modules\RentBills\Tests;

use App\Models\Voucher;
use App\Modules\Ledger\Support\Posting;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\RentDues;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.03 Money of a tenant and the common page for collecting dues. Added by hand (batch 51). */
class RentGeneralMoneyTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    /** As it stood before this batch, or from a phone without internet. */
    private function general(int $taka): Voucher
    {
        return SalesService::createCollection($this->rent, ['party_id' => (string) $this->tenancy->party_id, 'voucher_date' => '2026-12-20', 'payments' => [['account_id' => $this->cash(), 'amount' => (string) $taka]]], $this->rentUserId, 'app', Posting::SYNC);
    }

    public function test_the_common_page_leads_a_tenant_to_the_page_of_rents(): void
    {
        $this->billFor('2026-12');
        $party = (string) $this->tenancy->party_id;
        $take = route('panel.rent_bills.take', ['tenancy' => $this->tenancy->getKey()]);
        $this->get(route('panel.collections.create', ['party' => $party]))->assertRedirect($take);
        $this->get(route('panel.collections.create'))->assertOk();
        $n = Voucher::query()->count();
        $this->post(route('panel.collections.store'), ['party_id' => $party, 'voucher_date' => '2026-12-20', 'payments' => [['account_id' => $this->cash(), 'amount' => '৫০০০']]])->assertSessionHas('error')->assertSessionHas('error_link.url', $take);
        $this->assertSame($n, Voucher::query()->count());
        // Another person is no matter of the rents.
        $other = \App\Modules\Parties\Models\Party::query()->create(['name' => 'রহিম', 'roles' => ['customer']]);
        $this->get(route('panel.collections.create', ['party' => $other->getKey()]))->assertOk();
    }

    public function test_money_already_there_is_set_against_the_oldest_bill(): void
    {
        $this->billFor('2026-11');
        $this->billFor('2026-12');
        $paid = $this->general(15000);
        $this->assertSame([24000_00, -15000_00], [RentBooks::due($this->tenancy), RentDues::loose($this->rent)[(string) $this->tenancy->party_id]]);
        $url = route('panel.rent_dues.show', $this->tenancy);
        $this->get($url)->assertOk()->assertSee('৳১৫,০০০ এই ইউনিটের বিলে ধরুন');
        $cash = Vouchers::balance($this->cash());
        $key = (string) Str::uuid();
        $this->post(route('panel.rent_dues.place', $this->tenancy), ['form_key' => $key])->assertRedirect($url)->assertSessionHas('success');
        $this->post(route('panel.rent_dues.place', $this->tenancy), ['form_key' => $key])->assertRedirect($url);
        $account = RentBills::account($this->tenancy);
        // November is paid, 3,000 of December too; no taka moved.
        $this->assertSame([9000_00, ['2026-12'], 9000_00], [$account['due'], array_column($account['open'], 'month'), $account['open'][0]['left']]);
        $this->assertSame([$cash, []], [Vouchers::balance($this->cash()), RentDues::loose($this->rent)]);
        $this->get($url)->assertOk()->assertSee('সাধারণ পাতার জমা এখানে ধরা হলো')->assertDontSee('বিলে ধরুন');
        // The money itself is not taken back while it stands on a bill.
        $this->assertThrows(fn () => Vouchers::reverse($paid, 'ভুল করে লেখা হয়েছিল', $this->rentUserId), \App\Modules\Vouchers\Support\VoucherException::class);
        $placed = Voucher::query()->where('voucher_type', 'rent_move')->sole();
        $this->post(route('panel.rent_dues.place.undo', [$this->tenancy, $placed]))->assertSessionHas('success');
        $this->assertSame([24000_00, -15000_00], [RentBooks::due($this->tenancy), RentDues::loose($this->rent)[(string) $this->tenancy->party_id]]);
        Vouchers::reverse($paid, 'ভুল করে লেখা হয়েছিল', $this->rentUserId);
        $this->assertSame([], RentDues::loose($this->rent));
    }

    public function test_more_than_is_there_is_refused_and_the_rest_is_paid_ahead(): void
    {
        $this->billFor('2026-12');
        $this->general(20000);
        $this->refused('more_than_general', fn () => RentEntries::place($this->tenancy, 20000_01, [], $this->rentUserId));
        $this->post(route('panel.rent_dues.place', $this->tenancy), ['form_key' => (string) Str::uuid()])->assertSessionHas('success');
        $this->assertSame(-8000_00, RentBooks::due($this->tenancy));
        // Nothing left: a second press says so.
        $this->post(route('panel.rent_dues.place', $this->tenancy), ['form_key' => (string) Str::uuid()])->assertSessionHas('success', 'এখন ধরার মতো কিছু নেই।');
        $this->post(route('panel.rent_dues.place', $this->tenancy), ['form_key' => 'x'])->assertSessionHasErrors('form_key');
        app()->setLocale('en');
        $this->get(route('panel.rent_dues.show', $this->tenancy))->assertOk()->assertDontSee('rent_dues.');
    }

    /** Setting it against a bill and taking it back at the same moment: whoever takes it back waits first and looks then, also while nothing was ever set against a bill. */
    public function test_taking_general_money_back_waits_for_who_is_placing_it(): void
    {
        $this->billFor('2026-12');
        $paid = $this->general(5000);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        Vouchers::reverse($paid, 'ভুল করে লেখা হয়েছিল', $this->rentUserId);
        $log = array_map(fn (array $q) => $q['query'].' '.implode(' ', array_map(strval(...), array_filter($q['bindings'], is_scalar(...)))), \Illuminate\Support\Facades\DB::getQueryLog());
        $lock = array_key_first(array_filter($log, fn (string $q) => str_contains($q, 'pg_advisory_xact_lock') && str_contains($q, 'home.rent:')));
        $look = array_key_first(array_filter($log, fn (string $q) => str_contains($q, 'exists') && str_contains($q, 'rent_move')));
        $this->assertNotNull($lock);
        $this->assertGreaterThan($lock, $look);
    }

    public function test_what_is_owed_without_a_unit_is_still_taken_on_the_common_page(): void
    {
        $sale = Posting::post($this->rent, '2026-12-01', [['account' => '1100', 'debit' => 500_00, 'party_id' => (string) $this->tenancy->party_id], ['account' => '3030', 'credit' => 500_00]], ['type' => 'manual', 'id' => (string) Str::uuid()], userId: $this->rentUserId);
        $this->assertNotNull($sale);
        $this->get(route('panel.collections.create', ['party' => $this->tenancy->party_id]))->assertOk();
    }
}
