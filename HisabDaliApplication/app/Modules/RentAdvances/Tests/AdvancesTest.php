<?php

namespace App\Modules\RentAdvances\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\Home\Tests\Ids;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentAdvances\Support\Advances;
use App\Modules\RentAdvances\Support\MonthlySetOff;
use App\Modules\RentAdvances\Support\Settlement;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.05 Advances: taking, giving back, using, undoing, the monthly part, the last account, going along to another unit, permissions. Added by hand (batch 34). */
class AdvancesTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    private string $cash;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
        $this->cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->rent->getKey())->where('code', '1010')->value('id');
        $this->url = '/panel/rent_advances/'.$this->tenancy->getKey();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(string $sum, array $more = []): array
    {
        return $more + ['amount' => $sum, 'day' => '2026-12-20', 'account_id' => $this->cash, 'words' => '', 'form_key' => (string) Str::uuid()];
    }

    private function agree(array $more = []): void
    {
        Agreements::write($this->tenancy, $more + ['starts_on' => '2026-06-01', 'rent' => 9000_00, 'due_day' => 10, 'advance' => 20000_00], $this->rentUserId);
    }

    private function owes(int $paisa, string $day = '2026-12-01'): void
    {
        RentEntries::bill($this->tenancy, [['kind' => 'rent', 'paisa' => $paisa]], ['day' => $day], $this->rentUserId);
    }

    /** @return array{0: int, 1: int} held, owed */
    private function now(?RentTenancy $t = null): array
    {
        return [RentBooks::advance($t ?? $this->tenancy), RentBooks::due($t ?? $this->tenancy)];
    }

    public function test_only_the_owner_takes_back_when_the_landlord_wants_it_so(): void
    {
        $voucher = RentEntries::advance($this->tenancy, 5000_00, ['day' => '2026-12-20', 'account_id' => $this->cash], $this->rentUserId);
        $this->rent->forceFill(['settings' => ['reversal_needs_owner_approval' => true] + (array) $this->rent->settings])->save();
        $this->asRentStaff(['home.rent.advance.view', 'home.rent.advance.manage']);
        $undo = '/panel/rent_advances/undo/'.$voucher->getKey();
        $this->post($undo, ['reason' => 'ভুলে লেখা হয়েছিল'])->assertSessionHasErrors('form');
        $this->assertSame([5000_00, 0], $this->now());
        // What stood before HisabDali: written once, but not changed.
        $this->post($this->url.'/start', ['before_advance' => '700', 'before_due' => '0'])->assertSessionHasNoErrors();
        $this->post($this->url.'/start', ['before_advance' => '900', 'before_due' => '0'])->assertSessionHasErrors('form');
        $this->assertSame([5700_00, 0], $this->now());

        $this->asRentOwner();
        $this->post($undo, ['reason' => 'ভুলে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([700_00, 0], $this->now());
    }

    public function test_taking_using_giving_back_and_undoing(): void
    {
        $this->get('/panel/rent_advances')->assertOk()->assertSee(__('rent_advances.not_income'));
        $this->agree();
        $form = $this->form('১২,০০০', ['words' => 'গোপন কথা']);
        $this->post($this->url.'/take', $form)->assertSessionHasNoErrors();
        $this->post($this->url.'/take', $form)->assertSessionHasNoErrors();
        $this->assertSame([12000_00, 0], $this->now());
        $row = Advances::rows($this->rent)->first();
        $this->assertSame([20000_00, 12000_00, 8000_00], [$row->agreed, $row->held, $row->left]);
        $this->get('/panel/rent_advances')->assertOk()->assertSee('৳১২,০০০')->assertSee(__('rent_advances.left', ['sum' => '৳৮,০০০']));
        $this->get($this->url)->assertOk()->assertSee('৮০০০');

        $take = Voucher::query()->where('voucher_type', 'rent_advance')->firstOrFail();
        $this->get('/panel/rent_advances/receipt/'.$take->getKey())->assertOk()->assertSee((string) $take->number)->assertSee(__('rent_advances.receipt.sign_owner'))->assertDontSee('গোপন কথা');
        $this->get('/panel/rent_advances/receipt/'.$take->getKey().'?paper=thermal80')->assertOk()->assertSee('80mm');

        $this->owes(5000_00);
        $this->post($this->url.'/use', $this->form('5000.01'))->assertSessionHasErrors('amount');
        $this->post($this->url.'/use', $this->form('5000'))->assertSessionHasNoErrors();
        $this->post($this->url.'/back', $this->form('7000.01'))->assertSessionHasErrors('amount');
        $this->post($this->url.'/back', $this->form('২০০০'))->assertSessionHasNoErrors();
        $this->assertSame([5000_00, 0], $this->now());
        // What was used or given back does not have to come a second time.
        $this->assertSame(8000_00, Advances::row($this->tenancy)->left);

        // Undone the other way round only.
        $this->get('/panel/rent_advances/undo/'.$take->getKey())->assertOk();
        $this->post('/panel/rent_advances/undo/'.$take->getKey(), ['reason' => 'ভুলে লেখা'])->assertSessionHasErrors('form');
        $this->post('/panel/rent_advances/undo/'.$take->getKey(), ['reason' => ''])->assertSessionHasErrors('reason');
        $back = Voucher::query()->where('voucher_type', 'rent_advance_back')->firstOrFail();
        $this->post('/panel/rent_advances/undo/'.$back->getKey(), ['reason' => 'ভুলে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([7000_00, 0], $this->now());
        $this->get('/panel/rent_advances/undo/'.$back->getKey())->assertNotFound();
        $this->get('/panel/rent_advances/receipt/'.$back->getKey())->assertOk()->assertSee(__('rent_advances.receipt.undone'));
        $this->get($this->url)->assertOk()->assertSee(__('rent_advances.moves.rent_set_off'));
        $this->get('/panel/rent_advances/print')->assertOk()->assertSee('মালেকা বানু');
        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_advances/print?export=xlsx')->assertOk()->headers->get('content-type'));
        // Never a paisa of income from an advance.
        $this->assertSame(5000_00, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->rent->getKey())->where('a.account_type', 'income')->selectRaw('SUM(l.credit - l.debit) as s')->value('s'));
    }

    public function test_what_stood_before_is_put_right(): void
    {
        $this->post($this->url.'/start', ['before_advance' => '১৫০০০', 'before_due' => '৭০০'])->assertSessionHasNoErrors();
        $this->assertSame([15000_00, 700_00], $this->now());
        $this->post($this->url.'/start', ['before_advance' => '14000', 'before_due' => ''])->assertSessionHasNoErrors();
        $this->assertSame([14000_00, 0], $this->now());
        $this->get($this->url)->assertOk()->assertSee(__('rent_advances.moves.rent_start'));
    }

    public function test_the_part_of_a_month_from_the_advance(): void
    {
        $this->agree(['set_off' => 2000_00]);
        $this->assertSame(0, MonthlySetOff::due($this->tenancy, '2026-12'));
        RentEntries::advance($this->tenancy, 3000_00, ['account_id' => $this->cash, 'day' => '2026-12-01'], $this->rentUserId);
        $this->assertSame([2000_00, 0], [MonthlySetOff::due($this->tenancy, '2026-12'), MonthlySetOff::due($this->tenancy, '2026-05')]);
        $this->owes(9000_00);
        RentEntries::setOff($this->tenancy, 2000_00, ['day' => '2026-12-05'], $this->rentUserId);
        // This month is done; the next one takes what is left.
        $this->assertSame([0, 1000_00], [MonthlySetOff::due($this->tenancy, '2026-12'), MonthlySetOff::due($this->tenancy, '2027-01')]);
        // Written later for a month before: that month is done as well.
        RentEntries::setOff($this->tenancy, 500_00, ['day' => '2026-12-20', 'meta' => ['month' => '2026-11']], $this->rentUserId);
        $this->assertSame([0, 500_00, 500_00], [MonthlySetOff::due($this->tenancy, '2026-12'), MonthlySetOff::due($this->tenancy, '2026-11'), MonthlySetOff::due($this->tenancy, '2027-01')]);
    }

    public function test_leaving_with_money_to_get_back(): void
    {
        RentEntries::advance($this->tenancy, 20000_00, ['account_id' => $this->cash, 'day' => '2026-06-01'], $this->rentUserId);
        $this->owes(6500_00);
        $this->post('/panel/rent_tenants/'.$this->tenancy->getKey().'/leave', ['day' => '2026-12-24'])->assertRedirect('/panel/rent_advances/'.$this->tenancy->getKey().'/settle');
        $this->get('/panel/rent_advances')->assertOk()->assertSee(__('rent_advances.open.title'));
        // Bills of the months that have none, and the last one, are made on the page of the bills.
        $this->get('/panel/rent_bills/create?tenancy='.$this->tenancy->getKey().'&kind=last')->assertOk();
        $this->get('/panel/rent_bills/create?tenancy='.$this->tenancy->getKey().'&month=2026-12')->assertOk();
        $s = Settlement::of($this->tenancy->fresh());
        $this->assertSame([6500_00, 13500_00, 0], [$s['use'], $s['back'], $s['more']]);
        $this->get($this->url.'/settle')->assertOk()->assertSee(__('rent_advances.settle.back', ['sum' => '৳১৩,৫০০']));
        $this->get($this->url.'/settle/print')->assertOk()->assertSee(__('rent_advances.settle.draft'));
        $form = ['due' => 6500_00, 'held' => 20000_00, 'now' => '১০০০০', 'account_id' => $this->cash, 'day' => '2026-12-25', 'form_key' => (string) Str::uuid()];
        $this->post($this->url.'/settle', ['held' => 19000_00] + $form)->assertSessionHasErrors('form');
        $this->post($this->url.'/settle', ['now' => '১৪০০০'] + $form)->assertSessionHasErrors('now');
        $this->post($this->url.'/settle', ['account_id' => ''] + $form)->assertSessionHasErrors('account_id');
        $this->assertSame([20000_00, 6500_00], $this->now());
        $this->post($this->url.'/settle', $form)->assertSessionHasNoErrors();
        $this->post($this->url.'/settle', $form)->assertSessionHasNoErrors();
        $this->assertSame([3500_00, 0], $this->now());
        // On the list until it is zero.
        $this->assertSame(3500_00, Advances::open($this->rent)->first()->held);
        // An emptied box writes nothing.
        $this->post($this->url.'/settle', ['due' => 0, 'held' => 3500_00, 'now' => '', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('now');
        $this->assertSame([3500_00, 0], $this->now());
        $this->post($this->url.'/settle', ['due' => 0, 'held' => 3500_00, 'now' => '3500', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasNoErrors();
        $this->assertSame([0, 0], $this->now());
        $this->assertCount(0, Advances::open($this->rent));
        $done = Settlement::done($this->tenancy->fresh());
        $this->assertSame([20000_00, 6500_00, 6500_00, 13500_00, 0, 0], [$done['held'], $done['due'], $done['used'], $done['back'], $done['taken'], $done['held_after']]);
        $this->get($this->url.'/settle')->assertOk()->assertSee(__('rent_advances.settle.zero'));
        $this->get($this->url.'/settle/print')->assertOk()->assertDontSee(__('rent_advances.settle.draft'))->assertSee(__('rent_agreements.paper.sign_tenant'));
        $this->assertStringNotContainsString('13500', Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'home.rent.%')->get()->toJson()));
    }

    public function test_leaving_with_money_to_pay_and_an_account_that_stays_open(): void
    {
        RentEntries::advance($this->tenancy, 5000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->owes(8000_00);
        Tenancies::leave($this->tenancy, '2026-12-24', null);
        $t = $this->tenancy->fresh();
        $data = ['due' => 8000_00, 'held' => 5000_00, 'day' => '2026-12-25', 'account_id' => $this->cash];
        Settlement::settle($t, $data + ['now' => 0, 'form_key' => (string) Str::uuid()], $this->rentUserId);
        $this->assertSame([0, 3000_00], $this->now());
        $this->get('/panel/rent_advances')->assertOk()->assertSee(__('rent_advances.open.due', ['sum' => '৳৩,০০০']));
        Settlement::settle($t, ['due' => 3000_00, 'held' => 0, 'form_key' => (string) Str::uuid()] + $data, $this->rentUserId);
        $this->assertSame([0, 0], $this->now());

        try {
            Settlement::settle($t, ['due' => 0, 'held' => 0, 'form_key' => (string) Str::uuid()] + $data, $this->rentUserId);
            $this->fail('Settled twice.');
        } catch (RentException $e) {
            $this->assertSame('nothing', $e->reason);
        }
    }

    public function test_rent_paid_ahead_goes_back_with_the_advance(): void
    {
        RentEntries::advance($this->tenancy, 5000_00, ['account_id' => $this->cash], $this->rentUserId);
        RentEntries::take($this->tenancy, 1000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->assertSame(6000_00, Settlement::of($this->tenancy)['back']);
        Settlement::settle($this->tenancy, ['due' => -1000_00, 'held' => 5000_00, 'day' => '2026-12-25', 'account_id' => $this->cash, 'form_key' => (string) Str::uuid()], $this->rentUserId);
        $this->assertSame([0, 0], $this->now());
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('account_id', $this->cash)->selectRaw('SUM(debit - credit) as s')->value('s'));
    }

    public function test_the_account_goes_along_when_somebody_moves(): void
    {
        $this->agree();
        RentEntries::advance($this->tenancy, 9000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->get('/panel/rent_tenants/'.$this->tenancy->getKey().'/move')->assertOk()->assertSee(__('rent_advances.carry.tick'));
        $this->post('/panel/rent_tenants/'.$this->tenancy->getKey().'/move', ['unit_id' => (string) $this->unit['A2']->getKey(), 'from' => '2026-12-20'])->assertSessionHasNoErrors();
        $new = RentTenancy::query()->now()->firstOrFail();
        // Not ticked: offered on the page of the new place.
        $this->assertSame([9000_00, 0], [RentBooks::advance($this->tenancy), RentBooks::advance($new)]);
        $this->get('/panel/rent_tenants/'.$new->getKey())->assertOk()->assertSee(__('rent_advances.carry.button'));
        // The terms come along, the rent asked for is that of the new unit.
        $this->get('/panel/rent_agreements/create?tenancy='.$new->getKey())->assertOk()->assertSee('১২৩৪৫')->assertSee('২০০০০');
        $this->post('/panel/rent_advances/'.$new->getKey().'/carry')->assertSessionHasNoErrors();
        $this->post('/panel/rent_advances/'.$new->getKey().'/carry')->assertSessionHasNoErrors();
        $this->assertSame([[0, 0], [9000_00, 0]], [$this->now(), $this->now($new)]);
        $this->assertNull(Advances::behind($new));

        // Ticked: at once.
        $this->post('/panel/rent_tenants/'.$new->getKey().'/move', ['unit_id' => (string) $this->unit['A1']->getKey(), 'from' => '2026-12-25', 'carry' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([9000_00, 0], $this->now(RentTenancy::query()->now()->firstOrFail()));
    }

    public function test_a_tenant_with_an_account_is_not_deleted(): void
    {
        $voucher = RentEntries::advance($this->tenancy, 1000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->delete('/panel/rent_tenants/'.$this->tenancy->getKey())->assertSessionHasErrors('form');
        $this->assertNotNull($this->tenancy->fresh());
        RentEntries::undo($voucher, 'ভুলে লেখা হয়েছিল', $this->rentUserId);
        $this->delete('/panel/rent_tenants/'.$this->tenancy->getKey())->assertSessionHasNoErrors();
        $this->assertNull($this->tenancy->fresh());
    }

    public function test_who_may_see_and_write(): void
    {
        $voucher = RentEntries::advance($this->tenancy, 1000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->asRentStaff(['home.rent.tenant.view', 'home.rent.bill.view', 'home.rent.bill.record']);

        foreach (['/panel/rent_advances', $this->url, $this->url.'/settle', $this->url.'/settle/print', '/panel/rent_advances/receipt/'.$voucher->getKey()] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->get('/panel/rent_tenants/'.$this->tenancy->getKey())->assertOk()->assertDontSee(__('rent_advances.not_income'))->assertDontSee(__('rent_agreements.title'));
        $this->asRentStaff(['home.rent.advance.view']);
        $this->get($this->url)->assertOk()->assertDontSee(__('rent_advances.take.title'))->assertDontSee('/undo/');
        $this->get($this->url.'/settle')->assertOk()->assertDontSee(__('rent_advances.settle.button'));
        $this->post($this->url.'/take', $this->form('5'))->assertForbidden();
        $this->post('/panel/rent_advances/undo/'.$voucher->getKey(), ['reason' => 'x'])->assertForbidden();
        ['user' => $other, 'business' => $b] = $this->signInOwner('landlord');
        $this->openBusinessAs($other, $b);
        $this->get($this->url)->assertNotFound();
        $this->get('/panel/rent_advances/receipt/'.$voucher->getKey())->assertNotFound();
        $this->post($this->url.'/take', $this->form('5'))->assertNotFound();
    }

    public function test_every_page_in_english(): void
    {
        RentEntries::advance($this->tenancy, 1000_00, ['account_id' => $this->cash], $this->rentUserId);
        $this->owes(500_00);
        $id = Voucher::query()->where('voucher_type', 'rent_advance')->value('id');
        $this->withSession(['locale' => 'en']);

        foreach (['/panel/rent_advances', '/panel/rent_advances/print', $this->url, $this->url.'/settle', $this->url.'/settle/print', '/panel/rent_advances/receipt/'.$id, '/panel/rent_advances/undo/'.$id, '/panel/rent_tenants/'.$this->tenancy->getKey(), '/panel/rent_tenants/'.$this->tenancy->getKey().'/move'] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(?<!panel\.)rent_(advances|agreements|tenants)\.[a-z]+/', $html, $url);
            $this->assertStringContainsString('lang="en"', $html);
        }
    }
}
