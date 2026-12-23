<?php

namespace App\Modules\ConBills\Tests;

use App\Models\Voucher;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\StillOpen;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M45.05 What is left of an advance goes back to the client, and the receipts for his money. Added by hand (batch 29). */
class GiveBackTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    private function back(ConProject $project, int $taka, string $day = '2026-12-22', ?string $key = null): ConMoneyEntry
    {
        return ClientMoney::giveBack($project, ['amount' => $taka * 100, 'day' => $day, 'account_id' => $this->conCash, 'form_key' => $key ?? (string) Str::uuid(), 'note' => 'কাজ কমেছে'], $this->conUserId);
    }

    public function test_never_more_than_is_left_goes_back_and_it_can_be_undone(): void
    {
        $cash = $this->contractorBalance('1010');
        $advance = $this->take($this->house, ['cash' => 90000, 'tax' => 10000, 'day' => '2026-12-02'], 'advance');
        $this->pass($this->bill($this->house, 80000), ['advance' => 7000000]);
        $this->refused('more_than_advance', fn () => $this->back($this->house, 30001));
        $this->refused('more_than_advance', fn () => $this->back($this->house, 1, '2026-12-01'));
        $this->refused('more_than_advance', fn () => $this->back($this->school, 1));
        $this->refused('amount', fn () => $this->back($this->house, 0));

        $key = (string) Str::uuid();
        $row = $this->back($this->house, 20000, key: $key);
        $this->assertTrue($row->is($this->back($this->house, 20000, key: $key)));
        $this->assertSame(['con_receipt', 'advance_back', 2000000], [$row->voucher->voucher_type, $row->kind, (int) $row->voucher->total_paisa]);
        $this->assertCon(['1100' => 10000, '1185' => 10000, '2190' => -10000, '4961' => -80000], $this->house);
        $this->assertSame($cash + 9000000 - 2000000, $this->contractorBalance('1010'));
        $this->assertFigures(['received' => 70000, 'advance_left' => 10000, 'due' => 10000], $this->house);
        $this->refused('advance_used', fn () => Vouchers::reverse($advance->voucher->refresh(), 'ভুল লেখা হয়েছিল', $this->conUserId));
        $this->refused('more_than_advance', fn () => $this->back($this->house, 10001));

        // From the page of the voucher, as any other.
        $this->post(route('panel.vouchers.reverse', $row->voucher), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertFigures(['received' => 90000, 'advance_left' => 30000], $this->house);
        $this->back($this->house, 30000);
        $this->assertArrayNotHasKey('advance', StillOpen::of($this->house));
        $this->assertSame(0, Bills::figures($this->house)['advance_left']);
    }

    public function test_a_plain_voucher_cannot_send_other_money_out(): void
    {
        $this->take($this->house, ['cash' => 5000], 'advance');
        $line = fn (string $code, string $side) => \App\Modules\ConBills\Support\ConBooks::line($this->contractor, $code, $side, 100000);
        $this->refused('account_not_allowed', fn () => \App\Modules\ConBills\Support\ConBooks::write($this->contractor, 'con_receipt', $this->house, '2026-12-22', [\App\Modules\ConBills\Support\ConBooks::money($this->conCash, 100000), $line('1100', 'debit')], $this->conUserId));
        $this->assertSame(1, Voucher::query()->where('voucher_type', 'con_receipt')->count());
    }

    public function test_the_form_and_the_receipts(): void
    {
        $paid = $this->take($this->house, ['cash' => 90000, 'tax' => 10000, 'day' => '2026-12-02', 'papers' => ['tax' => ['no' => 'CH-77', 'got' => true]]], 'advance');
        $this->get(route('panel.con_bills.project', $this->house))->assertOk()->assertSee('বাকি আগাম ক্লায়েন্টকে ফেরত দিন');
        $form = ['form_key' => (string) Str::uuid(), 'way' => 'give_back', 'amount' => '১,০০,০০১', 'account_id' => $this->conCash, 'day' => '২০২৬-১২-২২', 'words' => 'কাজ বন্ধ'];
        $this->post(route('panel.con_bills.give_back', $this->house), ['day' => '2026-12-22'] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.con_bills.give_back', $this->house), ['day' => '2026-12-22', 'amount' => '২৫,০০০'] + $form)->assertSessionHasNoErrors();
        $back = ConMoneyEntry::query()->where('kind', 'advance_back')->sole();
        $this->get(route('panel.con_bills.money.show', $back))->assertOk()->assertSee('৳২৫,০০০')->assertSee(route('panel.con_bills.money.print', $back));

        $this->get(route('panel.con_bills.money.print', $paid))->assertOk()->assertSee('আনিসুর রহমান')->assertSee('CH-৭৭')->assertSee('নব্বই হাজার')->assertDontSee('1711445566');
        $this->get(route('panel.con_bills.money.print', [$back, 'paper' => 'thermal80']))->assertOk()->assertSee('পঁচিশ হাজার')->assertSee('আগাম ফেরতের রসিদ');
        $this->pass($bill = $this->bill($this->school, 10000));
        $lost = ClientMoney::lose($this->school, ['kind' => 'retention', 'amount' => 10000, 'day' => '2026-12-22', 'reason' => 'দেবে না', 'form_key' => (string) Str::uuid()], $this->conUserId);
        $this->get(route('panel.con_bills.money.print', $lost))->assertNotFound();
        $money = $this->take($this->school, ['cash' => 5000, 'other' => 100, 'other_words' => 'পানির বিল']);
        $this->get(route('panel.con_bills.money.print', $money))->assertOk()->assertSee($bill->label())->assertSee('পানির বিল');

        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach ([route('panel.con_bills.project', $this->house), route('panel.con_bills.money.show', $back), route('panel.con_bills.money.print', $back), route('panel.con_bills.money.print', $money), route('panel.vouchers.show', $back->voucher_id)] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('con_bills.', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $url);
        }

        $this->asSiteStaff();
        $this->post(route('panel.con_bills.give_back', $this->school), $form)->assertForbidden();
        ['user' => $other, 'business' => $theirs] = $this->signInOwner('construction');
        $this->openBusinessAs($other, $theirs);
        $this->get(route('panel.con_bills.money.print', $paid))->assertNotFound();
        $this->post(route('panel.con_bills.give_back', $this->house), ['day' => '2026-12-22', 'amount' => '1'] + $form)->assertNotFound();
    }

    /** Batch 29: the bill before it was passed for more than this one says in all. */
    public function test_a_bill_that_is_worth_nothing_any_more_says_so_when_it_is_passed(): void
    {
        $first = $this->bill($this->school, 1000);
        $second = Bills::make($this->school, ['form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-12', 'upto' => 150000], $this->conUserId);
        $this->pass($first, ['this' => 160000]);
        $this->refused('below_before', fn () => $this->pass($second));
        $this->pass($second, ['upto' => 200000]);
        $this->assertSame(40000, $second->refresh()->certified_paisa);
    }
}
