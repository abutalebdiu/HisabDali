<?php

namespace App\Modules\PettyCash\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\PettyCash\Support\PettyBoxes;
use App\Modules\PettyCash\Support\PettyException;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\PettyCash\Support\Types\StaffAdvanceType;
use App\Modules\PettyCash\Support\Types\StaffSettlementType;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Support\Access\CurrentBusiness;
use Tests\TestCase;

/**
 * M13.17 Petty cash and staff cash (SRS R1 Part 7 §7.6): the box as a cash
 * account, top-up to the fixed amount, the low alert once, staff advance
 * (SV) and settlement (SS) on 1130, AC-M13.17-01 and the edge cases
 * (mixed digits, over-return, alert above float, no worker role).
 * Hand-written; not run in the build sandbox. Needs the permission rows
 * core.ledger.petty.* and core.ledger.staff.* (SHARED CHANGES); the two
 * voucher types are registered in setUp until config has them.
 */
class PettyCashTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hisabdali.vouchers.types.staff_advance' => StaffAdvanceType::class,
            'hisabdali.vouchers.prefixes.staff_advance' => 'SV',
            'hisabdali.vouchers.types.staff_settlement' => StaffSettlementType::class,
            'hisabdali.vouchers.prefixes.staff_settlement' => 'SS',
        ]);

        $this->withoutVite();
        $this->seed([UnitSeeder::class]);
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        // Service calls outside a request read the open business, as the panel middleware sets it.
        CurrentBusiness::set($this->business, Membership::withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->owner['user']->id)->firstOrFail());

        // ৳1,00,000 in cash twenty days ago, so top-ups have money to come from.
        Posting::post($this->business, $this->day(20), ['1010' => ['debit' => 10000000], '4090' => ['credit' => 10000000]], ['type' => 'test', 'id' => uniqid()], memo: 'আয়');
    }

    private function day(int $ago = 0): string
    {
        return Carbon::now('Asia/Dhaka')->subDays($ago)->toDateString();
    }

    private function id(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function ownerMember(): string
    {
        return (string) Membership::withoutGlobalScopes()->where('business_id', $this->business->id)->where('user_id', $this->owner['user']->id)->value('id');
    }

    private function party(string $name, string $role): Party
    {
        $party = new Party;
        $party->forceFill(['business_id' => $this->business->id, 'name' => $name])->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    private function partyBalance(string $code, string $partyId): int
    {
        $row = DB::table('ledger_lines')->where('business_id', $this->business->id)->where('account_id', $this->id($code))->where('party_id', $partyId)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function box(int $float = 500000, bool $fill = true): PettyCashBox
    {
        $box = PettyBoxes::create($this->business, ['name' => 'খুচরা খরচের ক্যাশ', 'custodian_member_id' => $this->ownerMember(),
            'float_paisa' => $float, 'low_alert_paisa' => null], $this->owner['user']->id);

        if ($fill) {
            PettyBoxes::topUp($box->load('account'), ['from_account_id' => $this->id('1010'), 'amount_paisa' => $float, 'date' => $this->day(10)], $this->owner['user']->id);
        }

        return $box->refresh()->load('account');
    }

    public function test_1130_is_in_the_shop_service_and_general_charts_and_is_added_when_missing(): void
    {
        foreach (['shop', 'service', 'general'] as $key) {
            $row = collect(ChartTemplates::accounts($key))->firstWhere('code', '1130');
            $this->assertNotNull($row, $key);
            $this->assertSame(['asset', 'advance', true, true], [$row['type'], $row['subtype'], $row['is_system'], $row['requires_party']]);
        }

        $this->assertNull(collect(ChartTemplates::accounts('farm'))->firstWhere('code', '1130'), 'the farm chart stays the 46 SRS rows');
        $this->assertTrue(Account::query()->where('code', '1130')->exists());

        $farm = $this->signInOwner('farm')['business'];
        BusinessBooks::setUp($farm);
        $account = StaffCash::ensureAdvanceAccount($farm);

        $this->assertSame('1130', $account->code);
        $this->assertTrue($account->requires_party);
        $this->assertSame($account->id, StaffCash::ensureAdvanceAccount($farm)->id, 'made once');
    }

    public function test_a_box_is_a_cash_account_under_1010_with_a_default_alert(): void
    {
        $this->post(route('panel.petty_cash.store'), [
            'name' => 'খুচরা খরচের ক্যাশ', 'custodian_member_id' => $this->ownerMember(), 'float_amount' => '৫,০০০', 'low_alert_amount' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $box = PettyCashBox::query()->with('account')->firstOrFail();

        $this->assertSame(500000, $box->float_amount_paisa);
        $this->assertSame(100000, $box->low_alert_paisa, '20% of the fixed amount');
        $this->assertSame('cash', $box->account->subtype);
        $this->assertTrue($box->account->is_payment_account);
        $this->assertSame($this->id('1010'), (string) $box->account->parent_id);
        $this->assertTrue(ChartTemplates::inCustomRange($box->account->code));
    }

    public function test_the_alert_must_be_below_the_fixed_amount(): void
    {
        $this->post(route('panel.petty_cash.store'), [
            'name' => 'খুচরা খরচের ক্যাশ', 'custodian_member_id' => $this->ownerMember(), 'float_amount' => '5000', 'low_alert_amount' => '6000',
        ])->assertSessionHasErrors('low_alert_amount');

        $this->assertFalse(PettyCashBox::query()->exists());
    }

    public function test_a_top_up_is_a_transfer_and_a_full_box_says_so(): void
    {
        $box = $this->box();

        $this->assertSame(500000, $box->balance());
        $transfer = Voucher::query()->where('voucher_type', 'account_transfer')->firstOrFail();
        $this->assertSame((string) $box->id, $transfer->metaValue('petty_cash_box_id'));

        $this->get(route('panel.petty_cash.top_up', $box))->assertRedirect(route('panel.petty_cash.show', $box))
            ->assertSessionHas('error', __('petty_cash.msg.already_full'));

        try {
            PettyBoxes::topUp($box, ['from_account_id' => $this->id('1010'), 'amount_paisa' => 100, 'date' => $this->day()], null);
            $this->fail('a full box was topped up');
        } catch (PettyException $e) {
            $this->assertSame('petty_cash.msg.already_full', $e->key);
        }
    }

    public function test_staff_advance_and_settlement_ac_m13_17_01(): void
    {
        $box = $this->box();
        $suman = $this->party('সুমন', 'worker');

        $this->post(route('panel.staff_cash.advance.store'), [
            'party_id' => $suman->id, 'amount' => '২,০০০', 'from_account_id' => $box->account_id, 'given_on' => $this->day(6), 'purpose' => 'বাজার করা',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_cash.index'));

        $advance = Voucher::query()->where('voucher_type', 'staff_advance')->firstOrFail();
        $this->assertStringStartsWith('SV', $advance->number);
        $this->assertSame(200000, (int) $advance->total_paisa);
        $this->assertSame(200000, $this->partyBalance('1130', $suman->id));
        $this->assertSame(300000, $box->balance());

        $this->post(route('panel.staff_cash.settle.store', $advance), [
            'lines' => [
                ['account_id' => $this->id('5120'), 'amount' => '১,০০০', 'note' => 'ভ্যান ভাড়া'],
                ['account_id' => $this->id('5170'), 'amount' => '450'],
                ['account_id' => '', 'amount' => ''],
            ],
            'returned_amount' => '৫৫০', 'extra_paid' => '', 'return_account_id' => $box->account_id, 'settled_on' => $this->day(4), 'full' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('panel.staff_cash.index'));

        $settlement = Voucher::query()->where('voucher_type', 'staff_settlement')->firstOrFail();
        $this->assertStringStartsWith('SS', $settlement->number);
        $this->assertSame((string) $advance->id, (string) $settlement->ref_voucher_id);
        $this->assertSame(0, $this->partyBalance('1130', $suman->id), '1130 for সুমন is ৳0.00');
        $this->assertSame(355000, $box->balance(), 'petty cash is up by ৳550.00');
        $this->assertSame(0, StaffCash::advanceOpen($advance->refresh()));
        $this->assertSame([], StaffCash::holdings());

        // An advance with a settlement cannot be reversed before the settlement.
        $this->expectException(VoucherException::class);
        Vouchers::reverse($advance, 'ভুল অগ্রিম, আবার লিখব');
    }

    public function test_over_return_and_a_party_without_the_worker_role_are_refused(): void
    {
        $box = $this->box();
        $suman = $this->party('সুমন', 'worker');
        $buyer = $this->party('করিম', 'customer');

        $this->post(route('panel.staff_cash.advance.store'), [
            'party_id' => $buyer->id, 'amount' => '500', 'from_account_id' => $box->account_id, 'given_on' => $this->day(), 'purpose' => 'বাজার করা',
        ])->assertSessionHasErrors('party_id');

        $advance = StaffCash::advance($this->business, ['party_id' => $suman->id, 'amount_paisa' => 200000, 'from_account_id' => $box->account_id,
            'given_on' => $this->day(3), 'purpose' => 'বাজার করা'], $this->owner['user']->id);

        $this->post(route('panel.staff_cash.settle.store', $advance), [
            'lines' => [['account_id' => $this->id('5120'), 'amount' => '1500']],
            'returned_amount' => '800', 'return_account_id' => $box->account_id, 'settled_on' => $this->day(),
        ])->assertSessionHasErrors(['returned_amount' => __('validation.max.numeric', [
            'attribute' => __('petty_cash.settle.returned_amount'), 'max' => \App\Modules\Ledger\Support\Money::show(50000),
        ])]);

        $this->assertFalse(Voucher::query()->where('voucher_type', 'staff_settlement')->exists());
    }

    public function test_extra_paid_brings_the_advance_to_zero_and_part_settlement_leaves_the_rest(): void
    {
        $box = $this->box();
        $suman = $this->party('সুমন', 'worker');
        $kamal = $this->party('কামাল', 'worker');
        $uid = $this->owner['user']->id;

        $one = StaffCash::advance($this->business, ['party_id' => $suman->id, 'amount_paisa' => 100000, 'from_account_id' => $box->account_id, 'given_on' => $this->day(3), 'purpose' => 'বাজার করা'], $uid);
        $ss = StaffCash::settle($one, ['lines' => [['account_id' => $this->id('5120'), 'amount_paisa' => 120000]], 'extra_paisa' => 20000,
            'return_account_id' => $box->account_id, 'settled_on' => $this->day(2), 'full' => true], $uid);

        $this->assertSame(0, $this->partyBalance('1130', $suman->id));
        $this->assertSame(500000 - 100000 - 20000, $box->balance());
        $this->assertSame(120000, (int) $ss->total_paisa);
        $this->assertSame(20000, (int) $ss->paid_paisa);

        $two = StaffCash::advance($this->business, ['party_id' => $kamal->id, 'amount_paisa' => 200000, 'from_account_id' => $box->account_id, 'given_on' => $this->day(3), 'purpose' => 'মেরামত'], $uid);

        try {
            StaffCash::settle($two, ['lines' => [['account_id' => $this->id('5160'), 'amount_paisa' => 50000]], 'settled_on' => $this->day(), 'full' => true], $uid);
            $this->fail('a part settlement was taken as full');
        } catch (PettyException $e) {
            $this->assertSame('petty_cash.errors.not_full', $e->key);
        }

        StaffCash::settle($two, ['lines' => [['account_id' => $this->id('5160'), 'amount_paisa' => 50000]], 'settled_on' => $this->day()], $uid);

        $this->assertSame(150000, StaffCash::advanceOpen($two->refresh()));
        $holdings = StaffCash::holdings();
        $this->assertCount(1, $holdings);
        $this->assertSame([$kamal->id, 150000], [$holdings[0]['party']->id, $holdings[0]['balance']]);

        $this->get(route('panel.staff_cash.index'))->assertOk()
            ->assertSee(__('petty_cash.msg.open_advance', ['name' => 'কামাল', 'amount' => \App\Modules\Ledger\Support\Money::show(150000)]));
    }

    public function test_the_low_alert_goes_out_once_and_clears_after_a_top_up(): void
    {
        $box = $this->box();
        $worker = $this->party('সুমন', 'worker');

        StaffCash::advance($this->business, ['party_id' => $worker->id, 'amount_paisa' => 450000, 'from_account_id' => $box->account_id,
            'given_on' => $this->day(), 'purpose' => 'বড় বাজার'], $this->owner['user']->id);

        $box->refresh();
        $this->assertNotNull($box->low_alerted_at, 'alert stamped when the box fell below ৳1,000');
        $this->assertFalse(PettyBoxes::checkAlert($box), 'one alert until topped up');

        $this->get(route('panel.petty_cash.index'))->assertOk()->assertSee(__('petty_cash.msg.low', ['amount' => \App\Modules\Ledger\Support\Money::show(50000)]));

        PettyBoxes::topUp($box->load('account'), ['from_account_id' => $this->id('1010'), 'amount_paisa' => 450000, 'date' => $this->day()], null);
        $this->assertNull($box->refresh()->low_alerted_at);
    }

    public function test_pages_open_and_a_viewer_cannot_give_an_advance(): void
    {
        $box = $this->box();
        $worker = $this->party('সুমন', 'worker');
        $advance = StaffCash::advance($this->business, ['party_id' => $worker->id, 'amount_paisa' => 100000, 'from_account_id' => $box->account_id,
            'given_on' => $this->day(), 'purpose' => 'বাজার করা'], $this->owner['user']->id);

        $this->get(route('panel.petty_cash.index'))->assertOk()->assertSee('খুচরা খরচের ক্যাশ');
        $this->get(route('panel.petty_cash.show', $box))->assertOk();
        $this->get(route('panel.petty_cash.create'))->assertOk();
        $this->get(route('panel.petty_cash.edit', $box))->assertOk();
        $this->get(route('panel.staff_cash.index'))->assertOk()->assertSee('সুমন');
        $this->get(route('panel.staff_cash.advance'))->assertOk();
        $this->get(route('panel.staff_cash.settle', $advance))->assertOk();

        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.staff_cash.advance'))->assertForbidden();
    }
}
