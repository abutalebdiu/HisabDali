<?php

namespace App\Modules\PettyCash\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Posting;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Support\PettyBoxes;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M13.17 A small cash box that runs low is told in the app to who keeps it and to the owner, once until it is filled (BR-M13.17-03). Added by hand (batch 50). */
class LowNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner('retail');
        BusinessBooks::setUp($this->business);
        Posting::post($this->business, '2027-01-01', ['1010' => ['debit' => 10000000], '4090' => ['credit' => 10000000]], ['type' => 'test', 'id' => uniqid()], memo: 'আয়');
        $this->keeper = $this->signInStaff($this->business, 'data_entry');
        $this->actingAs($this->owner);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->business);
    }

    private function id(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function box(): PettyCashBox
    {
        $member = Membership::withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->keeper->id)->value('id');

        return PettyBoxes::create($this->business, ['name' => 'দোকানের বাক্স', 'custodian_member_id' => $member, 'float_paisa' => 500000, 'low_alert_paisa' => null], $this->owner->id);
    }

    private function fill(PettyCashBox $box, int $paisa): void
    {
        PettyBoxes::topUp($box->refresh()->load('account'), ['from_account_id' => $this->id('1010'), 'amount_paisa' => $paisa, 'date' => '2027-01-02'], $this->owner->id);
    }

    private function spend(PettyCashBox $box, int $paisa)
    {
        return CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2027-01-06', 'lines' => [['account_id' => $this->id('5170'), 'amount_paisa' => $paisa]], 'payments' => [['account_id' => $box->account_id, 'amount_paisa' => $paisa]]], $this->owner->id);
    }

    private function told()
    {
        return DB::table('notifications')->where('type', 'petty_cash.low')->where('channel', 'in_app')->orderBy('created_at')->get();
    }

    public function test_the_keeper_and_the_owner_are_told_once_for_each_time_it_runs_low(): void
    {
        $box = $this->box();
        $this->get(route('panel.petty_cash.show', $box))->assertOk();
        $this->assertCount(0, $this->told(), 'a box that was never filled has not run low');

        $this->fill($box, 500000);
        $this->spend($box, 390000);
        $this->assertCount(0, $this->told());

        $this->keeper->forceFill(['locale' => 'en'])->save();
        $this->spend($box, 20000);
        $told = $this->told()->keyBy('user_id');
        $this->assertEqualsCanonicalizing([$this->owner->id, $this->keeper->id], $told->keys()->all());
        $this->assertSame('দোকানের বাক্স কমে গেছে', $told[$this->owner->id]->title);
        $this->assertStringContainsString('৯০০', $told[$this->owner->id]->body);
        $this->assertStringContainsString('900', $told[$this->keeper->id]->body);
        $this->assertSame(route('panel.petty_cash.show', $box, absolute: false), $told[$this->keeper->id]->url);

        // Still low: not again, from no side.
        $this->travel(1)->hours();
        $this->spend($box, 10000);
        PettyBoxes::runAlerts();
        $this->get(route('panel.petty_cash.index'))->assertOk();
        $this->assertCount(2, $this->told());

        // Filled and low again: again.
        $this->fill($box, 300000);
        $this->assertNull($box->refresh()->low_alerted_at);
        $last = $this->spend($box, 300000);
        $this->assertCount(4, $this->told());

        // Money that comes back counts as well.
        Vouchers::reverse($last, 'ভুল করে দুবার লেখা');
        $this->assertNull($box->refresh()->low_alerted_at);
    }

    public function test_an_owner_who_keeps_the_box_gets_one_and_who_may_not_open_the_page_gets_no_link(): void
    {
        DB::table('role_permissions')->where('permission', 'core.ledger.petty.view')->whereIn('role_id', DB::table('roles')->where('business_id', $this->business->id)->where('key', 'data_entry')->select('id'))->delete();
        $box = $this->box();
        $this->fill($box, 500000);
        $this->spend($box, 450000);
        $told = $this->told()->keyBy('user_id');
        $this->assertCount(2, $told);
        $this->assertNotNull($told[$this->owner->id]->url);
        $this->assertNull($told[$this->keeper->id]->url);

        $own = PettyBoxes::create($this->business, ['name' => 'নিজের বাক্স', 'custodian_member_id' => PettyBoxes::ownerMemberId($this->business), 'float_paisa' => 100000, 'low_alert_paisa' => null], $this->owner->id);
        $this->fill($own, 100000);
        $this->spend($own, 90000);
        $this->assertCount(3, $this->told());
    }

    public function test_a_voucher_that_is_not_kept_tells_nobody(): void
    {
        $box = $this->box();
        $this->fill($box, 500000);

        try {
            DB::transaction(function () use ($box) {
                $this->spend($box, 450000);
                throw new \RuntimeException('later step');
            });
        } catch (\RuntimeException) {
        }

        $this->assertCount(0, $this->told());
        $this->assertNull($box->refresh()->low_alerted_at);
    }

    /** It runs after every voucher of everybody: one look in the table of boxes, and nothing more where there is none. */
    public function test_a_business_without_a_box_pays_one_small_look_for_it(): void
    {
        $asked = [];
        DB::listen(function ($q) use (&$asked) {
            str_contains($q->sql, 'petty_cash') && $asked[] = $q->sql;
        });
        $pay = fn () => CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2027-01-06', 'lines' => [['account_id' => $this->id('5170'), 'amount_paisa' => 100]], 'payments' => [['account_id' => $this->id('1010'), 'amount_paisa' => 100]]], $this->owner->id);
        $voucher = $pay();
        $this->assertCount(1, $asked);
        Vouchers::reverse($voucher, 'ভুল করে দুবার লেখা');
        $this->assertCount(2, $asked);

        // A box that was not touched costs no more.
        $this->box();
        $asked = [];
        $pay();
        $this->assertCount(1, $asked);
    }

    public function test_a_corrected_voucher_is_looked_at_when_both_halves_are_done(): void
    {
        $box = $this->box();
        $this->fill($box, 500000);
        $old = $this->spend($box, 450000);
        $this->assertCount(2, $this->told());
        $this->travel(1)->hours();
        // In the middle the money is back; at the end it is as low as before, and that was told already or is told once.
        Vouchers::correct($old, 'টাকার অঙ্ক ভুল ছিল', ['voucher_date' => '2027-01-06'], [['line_kind' => 'account', 'account_id' => $this->id('5170'), 'amount_paisa' => 460000], ['line_kind' => 'payment', 'account_id' => $box->account_id, 'amount_paisa' => 460000]], $this->owner->id);
        $this->assertCount(2, $this->told());
    }
}
