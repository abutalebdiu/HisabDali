<?php

namespace App\Modules\UsedPhones\Tests;

use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Serials\Models\SerialUnit;
use App\Modules\Serials\Support\Serials;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Models\UsedPhoneExchange;
use App\Modules\UsedPhones\Support\Exchanges;
use App\Modules\UsedPhones\Support\PhoneShopException;
use App\Modules\UsedPhones\Support\SellRow;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M63.04 An old phone in, another one out: what the person owes, the stock, the books, and all of it taken back together. Added by hand (batch 38). */
class UsedExchangeTest extends TestCase
{
    use PhoneShopSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPhones();
    }

    /** The old A54 for ৳8,000 against a new Nova 9 at ৳15,000. */
    private function trade(array $more = [], array $out = []): UsedPhoneExchange
    {
        return Exchanges::make($this->shop, $this->form($more, $out), $this->by);
    }

    private function form(array $more = [], array $out = []): array
    {
        return $more + ['out' => $out + ['number' => $this->imei(1), 'price' => '15000']] + array_diff_key($this->used(), ['paid' => 1]);
    }

    /** @return array{0: int, 1: int} what he owes us, what we owe him */
    private function stands(): array
    {
        $id = (string) $this->kamal->getKey();

        return [SalesBook::receivable((string) $this->shop->getKey(), $id), Suppliers::owed($this->shop, $id)];
    }

    public function test_only_the_difference_changes_hands(): void
    {
        $cash = $this->balance('1010');
        $x = $this->trade();
        $this->assertSame([0, 0], $this->stands());
        $this->assertSame(700000, $this->balance('1010') - $cash);
        $this->assertSame([1500000, 700000, 800000], [(int) $x->sale->total_paisa, (int) $x->sale->paid_paisa, (int) $x->setOff->total_paisa]);
        $this->assertNull($x->money_voucher_id);
        $this->assertSame(0, SalesBook::openOn($x->sale));
        $this->assertSame(1.0, $this->nova->fresh()->stockQty());
        $this->assertSame(1.0, $x->phone->item->stockQty());
        $this->assertSame(1200000, $this->balance('5010') ?: $this->group('50'));
        $this->assertSame(SerialUnit::SOLD, Serials::find($this->shop, $this->imei(1))->state);
        $this->assertSame('exchange', $x->phone->came);
        $this->booksBalance();
    }

    public function test_less_money_now_stays_owed_and_more_is_refused(): void
    {
        $this->trade(['money' => '5000']);
        $this->assertSame([200000, 0], $this->stands());

        $this->expectException(PhoneShopException::class);
        $this->trade(['number' => $this->imei(12), 'money' => '7001'], ['number' => $this->imei(2)]);
    }

    public function test_the_old_one_is_worth_more(): void
    {
        $cash = $this->balance('1010');
        $x = $this->trade([], ['number' => null, 'item_id' => (string) $this->cover->getKey(), 'qty' => '2', 'price' => '200']);
        $this->assertSame(-760000, $this->balance('1010') - $cash);
        $this->assertSame([0, 0], $this->stands());
        $this->assertSame(760000, (int) $x->money->total_paisa);

        $x = $this->trade(['number' => $this->imei(12), 'back' => '600'], ['number' => null, 'item_id' => (string) $this->cover->getKey(), 'qty' => '2', 'price' => '200']);
        $this->assertSame([0, 700000], $this->stands());
        $this->booksBalance();
        Exchanges::undo($this->shop, $x, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame([0, 0], $this->stands());
    }

    public function test_one_part_alone_is_refused_and_all_goes_back_together(): void
    {
        $before = [$this->balance('1010'), $this->balance('1200'), $this->group('4'), $this->group('5')];
        $x = $this->trade(['money' => '5000']);

        foreach (['purchase', 'sale', 'setOff'] as $part) {
            try {
                Vouchers::reverse($x->{$part}, 'শুধু এই একটা ফেরত', $this->by);
                $this->fail($part);
            } catch (VoucherException $e) {
                $this->assertSame('used_phone_exchange', $e->codeKey);
            }
        }

        Exchanges::undo($this->shop, $x, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame($before, [$this->balance('1010'), $this->balance('1200'), $this->group('4'), $this->group('5')]);
        $this->assertSame([0, 0], $this->stands());
        $this->assertSame(SerialUnit::IN_STOCK, Serials::find($this->shop, $this->imei(1))->state);
        $this->assertSame(2.0, $this->nova->fresh()->stockQty());
        $this->assertTrue($x->phone->fresh()->isUndone());
        $this->booksBalance();

        $this->expectException(PhoneShopException::class);
        Exchanges::undo($this->shop, $x, 'আবার ফেরত নিতে চাই', $this->by);
    }

    public function test_the_old_phone_sold_on_keeps_the_exchange(): void
    {
        $x = $this->trade();
        SalesService::createSale($this->shop, ['voucher_date' => UsedBook::today(), 'items' => [SellRow::of($this->shop, ['number' => $this->imei(11), 'price' => '10000'], 'x')], 'payments' => [['account_id' => $this->cash, 'amount' => '10000']]], $this->by);
        $vouchers = Voucher::query()->where('status', 'posted')->count();

        try {
            Exchanges::undo($this->shop, $x, 'ভুলে লেখা হয়েছিল', $this->by);
            $this->fail();
        } catch (VoucherException $e) {
            $this->assertSame('used_phone_sold', $e->codeKey);
        }

        // Nothing went half way.
        $this->assertSame($vouchers, Voucher::query()->where('status', 'posted')->count());
        $this->assertSame('open', $x->fresh()->state);
    }

    public function test_the_credit_limit_looks_at_what_is_really_owed(): void
    {
        Party::query()->whereKey($this->kamal->getKey())->update(['credit_limit_paisa' => 100000]);
        $user = $this->only(['commerce.phone_shop.used.manage']);
        $this->openBusinessAs($user, $this->shop);
        $helper = (string) $user->getKey();
        // ৳15,000 less ৳8,000 less ৳6,000 = ৳1,000: within the limit.
        $x = Exchanges::make($this->shop, $this->form(['money' => '6000']), $helper);
        $this->assertSame(100000, $this->stands()[0]);
        $this->assertNull($x->sale->metaValue('over_credit_limit'));

        $this->expectException(SalesException::class);
        Exchanges::make($this->shop, $this->form(['number' => $this->imei(12), 'money' => '6999'], ['number' => $this->imei(2)]), $helper);
    }

    public function test_money_he_gave_before_stays_his(): void
    {
        SalesService::createCollection($this->shop, ['party_id' => (string) $this->kamal->getKey(), 'voucher_date' => UsedBook::today(), 'payments' => [['account_id' => $this->cash, 'amount' => '500']]], $this->by);
        $x = $this->trade();
        [$owes, $owed] = $this->stands();
        $this->assertSame(-50000, $owes - $owed);
        $this->booksBalance();
        Exchanges::undo($this->shop, $x, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertSame([-50000, 0], $this->stands());
    }

    public function test_an_older_due_does_not_disturb_it(): void
    {
        SalesService::createSale($this->shop, ['voucher_date' => UsedBook::today(), 'party_id' => (string) $this->kamal->getKey(), 'items' => [SellRow::of($this->shop, ['item_id' => (string) $this->cover->getKey(), 'price' => '200'], 'x')], 'payments' => []], $this->by);
        $this->trade();
        $this->assertSame([20000, 0], $this->stands());
    }

    public function test_on_the_page_and_twice_the_same_form(): void
    {
        $form = $this->form(['name' => null]);
        $this->post(route('panel.used_phones.exchange.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.used_phones.exchange.store'), $form)->assertRedirect();
        $this->assertSame(1, UsedPhoneExchange::query()->count());
        $phone = UsedPhone::query()->firstOrFail();
        $this->clean($this->get(route('panel.used_phones.show', $phone)))->assertSee('এই বদলের কাগজ')->assertSee('পুরো বদল ফেরত নিই');
        $this->post(route('panel.used_phones.undo', $phone), ['reason' => 'ভুলে লেখা হয়েছিল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.used_phones.exchange.undo', $phone), ['reason' => 'ভুলে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame('undone', UsedPhoneExchange::query()->firstOrFail()->state);
        // A number that is not here comes back under its box.
        $this->post(route('panel.used_phones.exchange.store'), $this->form(['number' => $this->imei(14)], ['number' => $this->imei(77)]))->assertSessionHasErrors('out.number');
        $this->assertSame(1, UsedPhone::query()->count());
    }

    /** What was set off is what the old phone cost. */
    public function test_the_value_of_the_old_phone_is_not_for_every_helper(): void
    {
        $x = $this->trade(['price' => '7654']);
        $this->only(['commerce.phone_shop.used.manage']);
        $this->clean($this->get(route('panel.used_phones.show', $x->phone)))->assertSee('১৫,০০০')->assertDontSee('৭,৬৫৪')->assertDontSee('৭,৩৪৬');
        $this->only(['commerce.phone_shop.used.manage', 'commerce.phone_shop.used.view']);
        $this->clean($this->get(route('panel.used_phones.show', $x->phone)))->assertSee('৭,৬৫৪');
    }
}
