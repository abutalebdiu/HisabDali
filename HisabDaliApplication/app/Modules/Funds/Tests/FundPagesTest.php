<?php

namespace App\Modules\Funds\Tests;

use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M48.05 The pages of funds. Added by hand (batch 30). */
class FundPagesTest extends TestCase
{
    use FundSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFunds();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(funds|mosque_costs|reports|vouchers)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    public function test_from_an_empty_page_to_a_fund_with_a_target(): void
    {
        $this->complete($this->get(route('panel.funds.index')))->assertSee('সাধারণ ফান্ড')->assertSee(route('panel.funds.create', ['kind' => 'zakat']), false);
        $this->complete($this->get(route('panel.funds.create', ['kind' => 'building'])))->assertSee('value="নির্মাণ"', false);
        $this->post(route('panel.funds.store'), ['name' => 'নির্মাণ', 'kind' => 'building', 'target' => '১,০০,০০০', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect(route('panel.funds.index'));
        $fund = Fund::query()->sole();
        $this->assertSame([10000000, false], [$fund->target_paisa, $fund->closed]);
        $this->came(25000, $fund);
        $this->paid(30000);
        $this->complete($this->get(route('panel.funds.index')))->assertSee('৳২৫,০০০.০০ (২৫%)')->assertSee('সাধারণ ফান্ডে ৳৩০,০০০.০০ কম পড়ে গেছে');
        // Spent money came together all the same.
        $this->paid(5000, $fund, '5160');
        $this->get(route('panel.funds.index'))->assertSee('৳২৫,০০০.০০ (২৫%)')->assertSee('৳২০,০০০.০০');
        $this->put(route('panel.funds.update', $fund), ['name' => 'মিনার', 'target' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['মিনার', null, 'building'], [$fund->refresh()->name, $fund->target_paisa, $fund->kind]);
        $this->complete($this->get(route('panel.funds.edit', $fund)));
        $this->post(route('panel.funds.active', $fund), ['active' => '0'])->assertSessionHasErrors('fund');
    }

    public function test_moving_money_by_the_form_and_the_page_of_a_fund(): void
    {
        $this->complete($this->get(route('panel.funds.move')));
        $zakat = $this->fund();
        $this->came(5000);
        $this->complete($this->get(route('panel.funds.move', ['to' => $zakat->getKey()])))->assertSee('৳৫,০০০.০০');
        $form = ['from_fund' => '', 'to_fund' => (string) $zakat->getKey(), 'amount' => '২,০০০', 'day' => '2026-12-20', 'why' => 'শুরুতে হাতে থাকা যাকাত', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.funds.move.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.funds.index'));
        $this->post(route('panel.funds.move.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([3000, 2000], [$this->has(), $this->has($zakat)]);
        $this->post(route('panel.funds.move.store'), ['form_key' => (string) Str::uuid(), 'amount' => '৩০০১'] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.funds.move.store'), ['form_key' => (string) Str::uuid(), 'from_fund' => (string) $zakat->getKey(), 'to_fund' => ''] + $form)->assertSessionHasErrors('from_fund');

        $this->paid(500, $zakat, '5290', '2026-12-21');
        $this->complete($this->get(route('panel.funds.show', $zakat)))->assertSeeInOrder(['− ৳৫০০.০০', '৳১,৫০০.০০', '+ ৳২,০০০.০০'])->assertSee('এক ফান্ড থেকে অন্য ফান্ডে');
        $this->complete($this->get(route('panel.funds.show', 'general').'?period=this_year'))->assertSee('৳৩,০০০.০০');

        $voucher = Voucher::query()->where('voucher_type', 'fund_move')->sole();
        $this->complete($this->get(route('panel.vouchers.show', $voucher)))->assertSee('সাধারণ ফান্ড থেকে যাকাত');
        $this->post(route('panel.funds.move.undo', $voucher), ['why' => 'ভুল করে সরানো হয়েছিল'])->assertSessionHasErrors('undo');
        $this->post(route('panel.funds.closed', $zakat), ['closed' => '0'])->assertSessionHasErrors('why');
        $this->post(route('panel.funds.closed', $zakat), ['closed' => '0', 'why' => 'কমিটির সিদ্ধান্ত'])->assertSessionHasNoErrors();
        $this->assertFalse($zakat->refresh()->closed);
    }

    public function test_the_report_on_the_page_paper_and_in_excel(): void
    {
        $zakat = $this->fund();
        $this->came(5000, $zakat);
        $this->paid(700);
        $this->complete($this->get(route('panel.funds.report')))->assertSee('৳৫,০০০.০০')->assertSee('৳৪,৩০০.০০');
        $this->get(route('panel.funds.report', ['export' => 'xlsx']))->assertOk();
        $this->get(route('panel.funds.report', ['export' => 'pdf']))->assertSuccessful();
    }

    public function test_who_may_see_and_who_may_change(): void
    {
        $fund = $this->fund(Fund::BUILDING);
        $this->asMosqueStaff('data_entry');
        $this->get(route('panel.funds.index'))->assertOk()->assertDontSee(route('panel.funds.create'), false);
        $this->get(route('panel.funds.show', $fund))->assertOk();
        $this->get(route('panel.funds.move'))->assertForbidden();
        $this->post(route('panel.funds.store'), [])->assertForbidden();
        $this->post(route('panel.funds.closed', $fund), ['closed' => '1'])->assertForbidden();
        $this->asMosqueStaff('viewer', ['community.mosque.fund.view']);
        $this->get(route('panel.funds.index'))->assertForbidden();
    }

    public function test_words_of_a_voucher_only_for_who_may_see_that_kind(): void
    {
        CategoryVouchers::record($this->mosque, 'income', ['voucher_date' => '2026-12-22', 'notes' => 'হাজী সাহেবের দান', 'lines' => [['account_id' => $this->account('4020'), 'amount_paisa' => 100000]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 100000]]], $this->mosqueUserId);
        $this->get(route('panel.funds.show', 'general'))->assertSee('হাজী সাহেবের দান');
        $this->asMosqueStaff('data_entry', ['core.ledger.income.view']);
        $this->get(route('panel.funds.show', 'general'))->assertOk()->assertDontSee('হাজী সাহেবের দান')->assertSee('৳১,০০০.০০');
    }

    public function test_another_mosque_and_a_business_that_is_none(): void
    {
        ['business' => $other] = $this->signInOwner('mosque');
        $foreign = FundBook::add($other, ['name' => 'যাকাত', 'kind' => 'zakat'], (string) auth()->id());
        $this->asMosqueOwner();
        $this->get(route('panel.funds.show', $foreign))->assertNotFound();
        $this->get(route('panel.funds.edit', $foreign))->assertNotFound();
        $this->post(route('panel.funds.up', $foreign))->assertNotFound();
        $this->came(100);
        $this->post(route('panel.funds.move.store'), ['from_fund' => '', 'to_fund' => (string) $foreign->getKey(), 'amount' => '10', 'day' => '2026-12-20', 'why' => 'পরীক্ষা', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('to_fund');
        $this->signInOwner('grocery');
        $this->assertNotSame(200, $this->get(route('panel.funds.index'))->getStatusCode());
    }

    public function test_in_english_no_words_are_missing(): void
    {
        $this->withSession(['locale' => 'en']);
        $fund = $this->fund(Fund::BUILDING, 'Minaret');
        $this->came(100, $fund);

        foreach ([route('panel.funds.index'), route('panel.funds.create'), route('panel.funds.move'), route('panel.funds.report'), route('panel.funds.show', $fund), route('panel.funds.show', 'general'), route('panel.funds.edit', $fund)] as $url) {
            $page = $this->complete($this->get($url));
            $this->assertSame(0, preg_match('/ফান্ড|টাকা সরান/u', $page->getContent()), $url);
        }
    }
}
