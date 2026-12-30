<?php

namespace App\Modules\SchoolOrders\Tests;

use App\Models\Voucher;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SchoolOrders\Models\SchoolOrder;
use App\Modules\SchoolOrders\Support\SchoolDues;
use App\Modules\SchoolOrders\Support\SchoolMoney;
use App\Modules\SchoolOrders\Support\SchoolOrders;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M66.03 Goods of a paid bill of a school come back: its money is seen, set against another bill or given back. Added by hand (batch 41). */
class SchoolFreeMoneyTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    private SchoolOrder $first;

    private Voucher $paid;

    /** A bill of 540 (4 books at 135), paid; 2 books came back. */
    private function paidAndBack(): void
    {
        $this->goods();
        $this->first = $this->order();
        $this->paid = Voucher::query()->findOrFail($this->deliver($this->first, [(string) $this->bangla->item_id => '4'], true)->voucher_id);
        $this->pay('540');
        $this->back('2');
    }

    private function pay(string $sum): Voucher
    {
        return SalesService::createCollection($this->business, ['party_id' => (string) $this->school->party_id, 'voucher_date' => '2026-12-28', 'payments' => [['account_id' => $this->account('1010'), 'amount' => $sum]]], $this->by());
    }

    private function back(string $qty): Voucher
    {
        $line = SalesBook::lines($this->paid, 'item')->first();

        return SalesService::createReturn($this->business, $this->paid, ['voucher_date' => '2026-12-28', 'return_reason' => 'Too many', 'lines' => [(string) $line->id => ['qty' => $qty]], 'refunds' => []], $this->by());
    }

    /** @return array<string, mixed> with bills + rest - free = the books */
    private function dues(): array
    {
        $of = SchoolDues::of($this->business, collect([$this->school->load('party')]))[(string) $this->school->id];
        $this->assertSame($this->owes($this->school), $of['owed']);
        $this->assertSame($of['owed'], array_sum(array_column($of['bills'], 'open')) + $of['rest'] - $of['free']);

        return $of;
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid7()];
    }

    private function cash(): int
    {
        return (int) DB::table('ledger_lines')->where('account_id', $this->account('1010'))->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
    }

    public function test_money_of_a_paid_bill_whose_goods_came_back_is_seen(): void
    {
        $this->paidAndBack();
        $of = $this->of($this->first);
        $this->assertSame([54000, 27000, 54000, 0, 27000], [$of['billed'], $of['back'], $of['paid'], $of['owed'], $of['free']]);
        $this->assertSame([-27000, 27000, 0, []], [($d = $this->dues())['owed'], $d['free'], $d['rest'], $d['bills']]);
        $this->clean($this->get(route('panel.school_orders.show', $this->first)))->assertSee('৳২৭০.০০ টাকা জমা আছে');
        $this->clean($this->get(route('panel.school_orders.index')))->assertSee('জমা আছে ৳২৭০.০০');
        $this->clean($this->get(route('panel.schools.index')))->assertSee('ফেরতের পর ৳২৭০.০০ টাকা জমা আছে');
        $this->clean($this->get(route('panel.schools.show', $this->school)))->assertSee('ফেরতের পর ৳২৭০.০০ টাকা জমা আছে');
        // The return was a mistake: the bill stands as it stood, paid.
        SalesService::reverseReturn(Voucher::query()->where('voucher_type', 'sale_return')->sole(), 'Written wrongly', $this->by());
        $this->assertSame([54000, 0], [($f = $this->of($this->first))['paid'], $f['free']]);
        $this->assertSame([0, 0], [($d = $this->dues())['owed'], $d['free']]);
    }

    public function test_it_is_set_against_another_bill_once(): void
    {
        $this->paidAndBack();
        $second = $this->deliver($this->first, [(string) $this->bangla->item_id => '3'], true); // 405
        $this->assertSame([13500, 27000, 0], [($d = $this->dues())['owed'], $d['free'], $d['rest']]);

        $this->post(route('panel.schools.free', $this->school), $form = $this->form(['how' => 'set', 'bill' => (string) $second->voucher_id, 'amount' => '২০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.schools.free', $this->school), $form)->assertSessionHasNoErrors();
        $this->assertSame([13500, 7000, 20500], [($d = $this->dues())['owed'], $d['free'], $d['bills'][0]['open']]);
        $this->assertSame(20500, SalesBook::openOn(Voucher::query()->findOrFail($second->voucher_id)));
        $this->post(route('panel.schools.free', $this->school), $this->form(['how' => 'set', 'amount' => '71']))->assertSessionHasErrors('amount');
        // No sum and no bill: all of it, the oldest first.
        $this->post(route('panel.schools.free', $this->school), $this->form(['how' => 'set']))->assertSessionHasNoErrors();
        $this->assertSame([13500, 0, 13500], [($d = $this->dues())['owed'], $d['free'], $d['bills'][0]['open']]);
        $this->assertSame([54000, 0, 13500], [($f = $this->of($this->first))['paid'], $f['free'], $f['owed']]);
        // The return is taken back after that: the first bill is owed again, nothing is lost.
        SalesService::reverseReturn(Voucher::query()->where('voucher_type', 'sale_return')->sole(), 'Written wrongly', $this->by());
        $this->assertSame([40500, 0, 2], [($d = $this->dues())['owed'], $d['free'], count($d['bills'])]);
        // The bill it was set against goes: the money is free again.
        SalesService::reverseSale(Voucher::query()->findOrFail($second->voucher_id), 'Written wrongly', $this->by());
        $this->assertSame([0, 27000, 27000], [($d = $this->dues())['owed'], $d['free'], $d['bills'][0]['open']]);
        $this->assertSame(27000, $this->of($this->first)['free']);
    }

    public function test_it_is_given_back_once_and_a_paper_taken_back_sets_it_free_again(): void
    {
        $this->paidAndBack();
        $cash = $this->cash();
        $this->post(route('panel.schools.free', $this->school), $this->form(['how' => 'back', 'amount' => '271', 'account_id' => $this->account('1010')]))->assertSessionHasErrors('amount');
        $form = $this->form(['how' => 'back', 'amount' => '১০০', 'account_id' => $this->account('1010')]);
        $this->post(route('panel.schools.free', $this->school), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.schools.free', $this->school), $form)->assertSessionHasNoErrors();
        $this->assertSame([-17000, 17000, 0, 10000], [($d = $this->dues())['owed'], $d['free'], $d['rest'], $cash - $this->cash()]);
        // Money that went back cannot be taken off a second time with the collection.
        try {
            Vouchers::reverse(Voucher::query()->where('voucher_type', 'collection')->sole(), 'Written wrongly', $this->by());
            $this->fail('taken back');
        } catch (VoucherException) {
            $this->assertSame(-17000, $this->dues()['owed']);
        }

        Vouchers::reverse(Voucher::query()->where('voucher_type', 'advance_back')->sole(), 'He did not come', $this->by());
        $this->assertSame([-27000, 27000, 0], [($d = $this->dues())['owed'], $d['free'], $d['rest']]);
        SchoolMoney::giveBack($this->business, $this->school, $this->form(), $this->by());
        $this->assertSame([0, 0, 0], [($d = $this->dues())['owed'], $d['free'], $d['rest']]);
        $this->assertSame([27000, 0], [($f = $this->of($this->first))['paid'], $f['free']]);
    }

    public function test_who_may_and_every_page_in_english(): void
    {
        $this->paidAndBack();
        $this->deliver($this->first, [(string) $this->bangla->item_id => '1'], true);
        app()->setLocale('en');
        $this->user->forceFill(['locale' => 'en'])->save();
        foreach ([route('panel.schools.show', $this->school), route('panel.schools.index'), route('panel.school_orders.show', $this->first), route('panel.school_orders.index', ['tab' => 'done'])] as $url) {
            $this->clean($this->withCookie('locale', 'en')->get($url));
        }
        $this->clean($this->get(route('panel.schools.index', ['export' => 'pdf'])));
        $this->only(['commerce.book_shop.school.view', 'core.sales.collection.create']);
        $this->post(route('panel.schools.free', $this->school), $this->form(['how' => 'back']))->assertForbidden();
        $this->only(['commerce.book_shop.school.view']);
        $this->post(route('panel.schools.free', $this->school), $this->form(['how' => 'set']))->assertForbidden();
        $this->clean($this->get(route('panel.schools.show', $this->school)))->assertDontSee(route('panel.schools.free', $this->school), false);
        SchoolOrders::find($this->business, (string) $this->first->id);
    }

    public function test_it_waits_for_the_business_before_the_person(): void
    {
        $this->paidAndBack();
        DB::enableQueryLog();
        SchoolMoney::giveBack($this->business, $this->school, $this->form(['amount' => '1']), $this->by());
        $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => (str_ends_with($q, 'for update') || str_ends_with($q, 'for no key update')) && preg_match('/from "(businesses|parties)"/', $q) === 1));
        // The other way round a sale to this school and this would wait for each other.
        $this->assertStringContainsString('from "businesses"', $locks[0]);
        $this->assertStringContainsString('from "parties"', $locks[1]);
    }
}
