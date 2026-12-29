<?php

namespace App\Modules\FactoryBuyers\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryBuyers\Support\BuyerNews;
use App\Modules\FactoryBuyers\Support\BuyerOrders;
use App\Modules\FactoryOrders\Models\FactoryOrder;
use App\Modules\Home\Tests\Ids;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Sales\Support\SalesService;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M70.05 The pages of the orders of buyers as people use them, in Bangla and on a phone. Added by hand (batch 42). */
class BuyerPagesTest extends TestCase
{
    use BuyerSetup;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function form(): array
    {
        return ['form_key' => (string) Str::uuid(), 'party_name' => 'করিম স্টোর', 'party_mobile' => '০১৭১২৩৪৫৬৭৮', 'buyer_number' => 'ক-১২', 'needed_on' => '২০২৭-০১-১৬', 'place' => 'লেক রোড, দোকান ৭', 'packing' => '২৫টা করে কার্টনে',
            'goods' => [$this->goods['bucket'] => ['qty' => '১০০', 'rate' => '১৫০'], $this->goods['mug'] => ['qty' => '', 'rate' => '৪০']], 'discount_type' => 'amount', 'discount_value' => '১০০০', 'paid' => '৫০০০'];
    }

    public function test_an_order_from_the_first_word_to_the_driver_in_bangla(): void
    {
        $this->clean($this->get(route('panel.factory_buyers.index')))->assertSee(__('factory_buyers.none'));
        // What is made is offered with its price; raw materials are not.
        $this->clean($this->get(route('panel.factory_buyers.create')))->assertSee('Bucket')->assertSee('value="১৫০"', false)->assertDontSee('Grain');
        $data = $this->form();

        foreach (['place' => 'ফোন ০১৭১২৩৪৫৬৭৮', 'needed_on' => '2027-01-13', 'party_name' => '', 'packing' => ['x']] as $field => $bad) {
            $this->post(route('panel.factory_buyers.store'), [$field => $bad] + $data)->assertSessionHasErrors($field === 'party_name' ? 'party_id' : $field);
        }
        $this->post(route('panel.factory_buyers.store'), ['goods' => []] + $data)->assertSessionHasErrors('lines');
        $this->assertSame(0, FactoryBuyerOrder::query()->count());
        $this->post(route('panel.factory_buyers.store'), $data)->assertSessionHasNoErrors();
        $order = FactoryBuyerOrder::query()->sole();
        $this->assertSame([1400000, 500000, 900000], [($of = $this->of($order))['total'], $of['paid'], $of['due']]);
        $page = $this->clean($this->get(route('panel.factory_buyers.show', $order)))->assertSee('করিম স্টোর')->assertSee('লেক রোড')->assertSee('ক-১২')->assertSee('৳৯,০০০')->assertSee(__('factory_buyers.make.button'));
        $this->assertStringNotContainsString('1712345678', (string) $page->getContent());
        $this->clean($this->get(route('panel.factory_buyers.index')))->assertSee('করিম স্টোর')->assertDontSee('লেক রোড');

        // 60 are in the store: 40 are given to production.
        $line = $this->lineId($order, 'bucket');
        $this->post(route('panel.factory_buyers.produce', $order), ['form_key' => (string) Str::uuid(), 'lines' => [$line => '৪০'], 'ready_on' => '২০২৭-০১-১৬'])->assertSessionHasNoErrors()->assertRedirect(route('panel.factory_buyers.show', $order));
        $making = FactoryOrder::query()->sole();
        $production = $this->clean($this->get(route('panel.factory_orders.show', $making)))->assertSee($order->number())->assertSee('করিম স্টোর');
        $this->assertStringNotContainsString('1712345678', (string) $production->getContent());
        // The sheet for the workshop names no buyer.
        $this->get(route('panel.factory_orders.sheet', $making))->assertOk()->assertDontSee('করিম স্টোর');
        $this->clean($this->get(route('panel.factory_buyers.to_make')))->assertSee('Bucket')->assertSee(__('factory_buyers.to_make.enough'));
        $this->clean($this->get(route('panel.factory_buyers.due')))->assertSee('করিম স্টোর')->assertSee('১৬');

        // A part goes out.
        $this->clean($this->get(route('panel.factory_buyers.hand_form', $order)))->assertSee('value="৬০"', false)->assertDontSee('name="more_word"', false);
        $give = ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৪', 'took_by' => 'সালাম', 'vehicle' => 'ভ্যান', 'paid' => '১০০০'];
        $this->post(route('panel.factory_buyers.hand', $order), $give)->assertSessionHasErrors('lines');
        $this->post(route('panel.factory_buyers.hand', $order), ['lines' => [$line => '১২০']] + $give)->assertSessionHasErrors('more_word');
        $this->clean($this->from(route('panel.factory_buyers.hand_form', $order))->followingRedirects()->post(route('panel.factory_buyers.hand', $order), ['lines' => [$line => '১২০']] + $give))->assertSee('name="more_word"', false);
        $this->followRedirects = false;
        $this->post(route('panel.factory_buyers.hand', $order), ['lines' => [$line => '৬০']] + $give)->assertSessionHasNoErrors();
        $move = FactoryBuyerMove::query()->where('kind', 'hand')->sole();
        // 60 x 150 less its part of the discount.
        $this->assertSame(['part', 840000], [($of = $this->of($order))['state'], $of['billed']]);
        $this->clean($this->get(route('panel.factory_buyers.show', $order)))->assertSee('সালাম')->assertSee(route('panel.factory_buyers.paper', [$order, $move]));

        // The driver's paper: numbers, where to; no price and no mobile.
        $paper = (string) $this->clean($this->get(route('panel.factory_buyers.paper', [$order, $move])))->assertSee('৬০')->assertSee('লেক রোড')->assertSee('সালাম')->assertSee('করিম স্টোর')->getContent();
        $this->assertSame(0, preg_match('/৳|১৫০|৮,৪০০|1712345678|১৭১২৩৪৫৬৭৮/u', (string) strstr($paper, '<body')));

        $this->put(route('panel.factory_buyers.update', $order), ['needed_on' => '২০২৭-০১-২০', 'place' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-20', null], [$order->fresh()->needed_on->toDateString(), $order->fresh()->place]);
        $this->post(route('panel.factory_buyers.money', $order), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'paid' => '২০০০'])->assertSessionHasNoErrors();
        $this->assertSame(600000, $this->of($order)['due']);
        $this->clean($this->get(route('panel.factory_buyers.report', ['by' => 'buyer'])))->assertSee('করিম স্টোর')->assertSee('৳৮,৪০০');

        // The bill is taken back on the common page: the order follows and the paper is gone.
        SalesService::reverseSale(Voucher::query()->findOrFail($move->voucher_id), 'wrong bill', $this->by());
        $this->clean($this->get(route('panel.factory_buyers.show', $order)))->assertSee(__('factory_buyers.given.gone'));
        $this->get(route('panel.factory_buyers.paper', [$order, $move]))->assertNotFound();
        $this->post(route('panel.factory_buyers.off', $order), ['form_key' => (string) Str::uuid(), 'word' => 'দোকান বন্ধ', 'back' => '৭০০০'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.factory_buyers.show', $order)))->assertSee('দোকান বন্ধ')->assertSee('৳১,০০০');
        $this->post(route('panel.factory_buyers.settle', $order), ['form_key' => (string) Str::uuid(), 'keep' => '১০০০'])->assertSessionHasNoErrors();
        $this->assertSame([0, -100000], [$this->owes($order), $this->net('4090')]);
        $this->get(route('panel.factory_buyers.hand_form', $order))->assertRedirect(route('panel.factory_buyers.show', $order));
        $this->clean($this->get(route('panel.factory_buyers.index', ['tab' => 'off'])))->assertSee('করিম স্টোর');
    }

    public function test_every_page_in_english_and_every_file(): void
    {
        $order = $this->buys(['paid' => '500', 'needed_on' => '2027-01-14', 'buyer_number' => 'PO-1', 'packing' => 'Cartons']);
        $this->buys(['needed_on' => '2027-01-15']);
        $this->produces($order, ['bucket' => '40']);
        $this->gives($order, ['bucket' => '10'], ['took_by' => 'Salam']);
        $this->clockAt('2027-01-15 12:00');

        foreach (['index' => [], 'create' => [], 'due' => [], 'to_make' => [], 'report' => [], 'show' => [$order], 'hand_form' => [$order]] as $page => $with) {
            $this->english(route('panel.factory_buyers.'.$page, $with));
        }

        foreach (['product', 'month'] as $by) {
            $this->english(route('panel.factory_buyers.report', ['by' => $by]));
        }

        foreach (['index' => ['tab' => 'late'], 'due' => [], 'to_make' => [], 'report' => ['by' => 'product'], 'report ' => ['by' => 'month']] as $page => $with) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                $this->get(route('panel.factory_buyers.'.trim($page), $with + ['export' => $format]))->assertOk();
            }
        }
    }

    public function test_who_may_do_what(): void
    {
        $order = $this->buys(['paid' => '500']);
        $this->produces($order, ['bucket' => '40']);
        $routes = fn (string $r) => route('panel.factory_buyers.'.$r, $order);
        $this->only(['commerce.factory.buyer.view']);
        $this->clean($this->get($routes('show')))->assertDontSee($routes('hand_form'))->assertDontSee($routes('off'))->assertDontSee($routes('produce'))->assertDontSee('panel/factory_orders/');
        $this->get(route('panel.factory_buyers.create'))->assertForbidden();
        $this->only(['commerce.factory.buyer.view', 'commerce.factory.buyer.manage']);
        $this->get(route('panel.factory_buyers.create'))->assertOk()->assertDontSee('name="paid"', false)->assertDontSee('name="party_name"', false);
        $this->get($routes('hand_form'))->assertForbidden();

        foreach (['produce', 'hand', 'money', 'off', 'settle'] as $step) {
            $this->post($routes($step), ['form_key' => (string) Str::uuid()])->assertForbidden();
        }

        // Who sees production but no orders of buyers reads the number, not the name.
        $this->only(['commerce.factory.order.view']);
        $this->get(route('panel.factory_buyers.index'))->assertForbidden();
        $this->clean($this->get(route('panel.factory_orders.show', FactoryOrder::query()->withoutGlobalScope('business')->sole())))->assertSee($order->number())->assertDontSee('Karim Store');
        $this->assertNotContains('commerce.factory.buyer.view', Permissions::templates()['viewer']);
    }

    public function test_another_business_and_a_switched_off_module(): void
    {
        $order = $this->buys();
        $move = $this->gives($order, ['bucket' => '10']);
        [$other, $theirs] = $this->owner('factory');
        $this->factoryOn($theirs);
        $this->get(route('panel.factory_buyers.show', $order))->assertNotFound();
        $this->get(route('panel.factory_buyers.paper', [$order, $move]))->assertNotFound();
        $this->post(route('panel.factory_buyers.off', $order), ['form_key' => (string) Str::uuid(), 'word' => 'not mine'])->assertNotFound();
        $this->get(route('panel.factory_buyers.index'))->assertOk()->assertDontSee('Karim Store');
        $this->get(route('panel.factory_buyers.to_make'))->assertOk()->assertDontSee('Bucket');
        $this->assertSame('goods', $this->refused(fn () => BuyerOrders::make($theirs, ['form_key' => (string) Str::uuid(), 'party_name' => 'A B', 'party_mobile' => '+8801712345679', 'needed_on' => '2027-01-15', 'lines' => [$this->line('bucket', '1', '1')]], (string) $other->id)));
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $theirs->id)->where('module', 'M70')->update(['enabled' => false]);
        $theirs->refresh();
        $this->assertNotSame(200, $this->get(route('panel.factory_buyers.index'))->getStatusCode());
    }

    public function test_one_line_in_the_morning_without_names_or_sums(): void
    {
        $this->buys(['needed_on' => '2027-01-14']);
        $this->buys(['needed_on' => '2027-01-15']);
        $this->buys(['needed_on' => '2027-01-20']);
        $this->assertSame(0, BuyerNews::run());
        $this->clockAt('2027-01-15 08:00');
        $this->assertSame([1, 0], [BuyerNews::run(), BuyerNews::run()]);
        $text = (string) Ids::without(json_encode(Notification::query()->where('type', 'factory.buyer_due')->firstOrFail()->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('আজ ১টা অর্ডারের মাল দেওয়ার কথা। ১টা অর্ডারের দিন পেরিয়ে গেছে।', $text);
        $this->assertSame(0, preg_match('/Karim|৳|17000|১৭,০০০/u', $text));
    }

    public function test_no_worker_comes_from_an_order_and_the_words_go_with_the_account(): void
    {
        $order = $this->buys(['place' => 'Shop 7', 'buyer_number' => 'PO-1']);
        $this->gives($order, ['bucket' => '5'], ['took_by' => 'Salam', 'vehicle' => 'Van']);
        $this->assertSame(['customer'], DB::table('party_roles')->distinct()->pluck('role_key')->all());
        BuyerOrders::forget($this->by());
        $this->assertNotNull(DB::table('factory_buyer_orders')->value('place'));
        $this->business->forceFill(['status' => 'closed'])->save();
        BuyerOrders::forget($this->by());
        $this->assertSame([null, null, null, null], [DB::table('factory_buyer_orders')->value('place'), DB::table('factory_buyer_orders')->value('buyer_number'), DB::table('factory_buyer_moves')->value('took_by'), DB::table('factory_buyer_moves')->value('vehicle')]);
        $this->seed(DataClassSeeder::class);
        $named = DataClass::query()->pluck('tables')->flatMap(fn (?string $t) => array_map(trim(...), explode(',', (string) $t)))->all();
        $this->assertSame([], array_values(array_diff(['factory_buyer_orders', 'factory_buyer_moves', 'factory_buyer_makes'], $named)));
    }
}
