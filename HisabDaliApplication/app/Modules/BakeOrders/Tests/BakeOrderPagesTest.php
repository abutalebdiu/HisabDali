<?php

namespace App\Modules\BakeOrders\Tests;

use App\Models\BusinessModule;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\OrderNews;
use App\Modules\Home\Tests\Ids;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.03 The pages of orders for events as people use them, in Bangla and on a phone. Added by hand (batch 40). */
class BakeOrderPagesTest extends TestCase
{
    use OrderSetup;
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function form(): array
    {
        return ['form_key' => (string) Str::uuid(), 'party_name' => 'করিম সাহেব', 'party_mobile' => '০১৭১২৩৪৫৬৭৮', 'occasion' => 'birthday', 'needed_on' => '২০২৭-০১-১৬', 'needed_at' => '১৭:৩০', 'given_how' => 'take', 'place' => 'বাসা ৭, লেক রোড', 'carry' => '১০০', 'cake_words' => 'শুভ জন্মদিন', 'packing' => '১০টা বাক্স',
            'goods' => [$this->goods['rasgulla'] => ['qty' => '১০০', 'rate' => '২০'], $this->goods['sandesh'] => ['qty' => '', 'rate' => '৬০০']], 'discount_type' => 'amount', 'discount_value' => '১০০', 'paid' => '৫০০'];
    }

    public function test_an_order_from_the_telephone_to_the_last_paper_in_bangla(): void
    {
        $this->clean($this->get(route('panel.bake_orders.index')))->assertSee(__('bake_orders.none'));
        $this->clean($this->get(route('panel.bake_orders.create')))->assertSee('Rasgulla')->assertSee('value="৬০০"', false)->assertDontSee('Flour');
        $data = $this->form();

        foreach (['place' => 'ফোন ০১৭১২৩৪৫৬৭৮', 'needed_on' => '2027-01-13', 'needed_at' => '২৫:০০', 'occasion' => 'x', 'party_name' => '', 'given_how' => ''] as $field => $bad) {
            $this->post(route('panel.bake_orders.store'), [$field => $bad] + $data)->assertSessionHasErrors($field === 'party_name' ? 'party_id' : $field);
        }
        $this->post(route('panel.bake_orders.store'), ['goods' => []] + $data)->assertSessionHasErrors('lines');
        $this->post(route('panel.bake_orders.store'), ['needed_on' => ['x'], 'goods' => 'x', 'occasion' => ['x']] + $data)->assertSessionHasErrors(['needed_on', 'occasion']);
        $this->assertSame(0, BakeOrder::query()->count());

        $this->post(route('panel.bake_orders.store'), $data)->assertSessionHasNoErrors();
        $order = BakeOrder::query()->sole();
        $this->assertSame([200000, 50000, 150000, '17:30', '2027-01-16'], [($of = $this->of($order))['total'], $of['paid'], $of['due'], $order->hour(), $order->needed_on->toDateString()]);
        $page = $this->clean($this->get(route('panel.bake_orders.show', $order)))->assertSee('করিম সাহেব')->assertSee('লেক রোড')->assertSee('১৭:৩০')->assertSee('৳১,৫০০');
        $this->assertStringNotContainsString('1712345678', (string) $page->getContent());
        $this->clean($this->get(route('panel.bake_orders.index')))->assertSee('করিম সাহেব')->assertDontSee('লেক রোড');

        // Paper for the kitchen: no price, no mobile, no place; for the customer: paid and left.
        $kitchen = (string) $this->clean($this->get(route('panel.bake_orders.kitchen', $order)))->assertSee('১০০')->assertSee('শুভ জন্মদিন')->assertDontSee('লেক রোড')->getContent();
        $this->assertSame(0, preg_match('/৳|১,৫০০|২,০০০|1712345678|১৭১২৩৪৫৬৭৮/u', (string) strstr($kitchen, '<body')));
        $slip = (string) $this->clean($this->get(route('panel.bake_orders.slip', $order)))->assertSee('১,৫০০')->assertSee('লেক রোড')->getContent();
        $this->assertStringNotContainsString('1712345678', $slip);

        $this->clean($this->get(route('panel.bake_orders.to_make', ['span' => 'week'])))->assertSee('Rasgulla');
        $this->put(route('panel.bake_orders.update', $order), ['occasion' => 'birthday', 'needed_on' => '২০২৭-০১-১৪', 'needed_at' => '১৮:০০', 'given_how' => 'fetch'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-14', null, '18:00'], [$order->fresh()->needed_on->toDateString(), $order->fresh()->place, $order->fresh()->hour()]);
        $this->clean($this->get(route('panel.bake_batches.index')))->assertSee('অর্ডারে আজ লাগবে Rasgulla');

        $hand = $this->clean($this->get(route('panel.bake_orders.hand_form', $order)))->assertSee('value="১০০"', false);
        preg_match('/name="lines\[([\w-]+)\]"/', (string) $hand->getContent(), $m);
        $this->post(route('panel.bake_orders.hand', $order), ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৪', 'lines' => []])->assertSessionHasErrors('lines');
        $this->post(route('panel.bake_orders.hand', $order), ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৪', 'lines' => [$m[1] => '১০০'], 'paid' => '১০০০'])->assertSessionHasNoErrors()->assertRedirect(route('panel.bake_orders.show', $order));
        $this->assertSame(['done', 50000], [($of = $this->of($order))['state'], $of['due']]);
        $this->post(route('panel.bake_orders.money', $order), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'paid' => '৫০০'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.bake_orders.show', $order)))->assertSee(__('bake_orders.states.done'));
        $this->get(route('panel.bake_orders.hand_form', $order))->assertRedirect(route('panel.bake_orders.show', $order));
        $this->clean($this->get(route('panel.bake_orders.report', ['by' => 'occasion'])))->assertSee('জন্মদিন')->assertSee('৳২,০০০');
    }

    public function test_calling_off_from_the_page(): void
    {
        $order = $this->order(['paid' => '1000']);
        $this->clean($this->get(route('panel.bake_orders.show', $order)))->assertSee(__('bake_orders.off.title'))->assertSee('৳১,০০০');
        $this->post(route('panel.bake_orders.off', $order), ['form_key' => (string) Str::uuid(), 'word' => ''])->assertSessionHasErrors('word');
        $this->post(route('panel.bake_orders.off', $order), ['form_key' => (string) Str::uuid(), 'word' => 'অনুষ্ঠান হবে না', 'back' => '৬০০'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.bake_orders.show', $order)))->assertSee('অনুষ্ঠান হবে না')->assertSee('৳৪০০');
        $this->post(route('panel.bake_orders.settle', $order), ['form_key' => (string) Str::uuid(), 'keep' => '৪০০'])->assertSessionHasNoErrors();
        $this->assertSame([0, -40000], [$this->of($order)['over'], $this->net('4090')]);
        $this->clean($this->get(route('panel.bake_orders.index', ['tab' => 'off'])))->assertSee('Karim Uddin');
    }

    public function test_every_page_in_english_and_every_file(): void
    {
        $this->stock('flour', 10, 600);
        $this->stock('sugar', 10, 1200);
        $this->recipe('rasgulla', '100', ['flour' => ['5', 'kg'], 'sugar' => ['2000', 'gram']]);
        $order = $this->order(['paid' => '500', 'needed_on' => '2027-01-14']);
        $this->order(['needed_on' => '2027-01-15']);

        foreach (['index' => [], 'create' => [], 'to_make' => [], 'report' => [], 'show' => [$order], 'hand_form' => [$order]] as $page => $with) {
            $this->english(route('panel.bake_orders.'.$page, $with));
        }
        // The recipe reckons the materials for who may read it.
        $this->get(route('panel.bake_orders.to_make'))->assertSee('Needed by the recipes')->assertSee('5 kg')->assertSee('No recipe written: Sandesh');

        foreach (['index' => [], 'to_make' => ['span' => 'week'], 'report' => ['by' => 'month']] as $page => $with) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                $this->get(route('panel.bake_orders.'.$page, $with + ['export' => $format]))->assertOk();
            }
        }
    }

    public function test_who_may_do_what(): void
    {
        $order = $this->order(['paid' => '500']);
        $routes = fn (string $r) => route('panel.bake_orders.'.$r, $order);
        $this->only(['commerce.bakery.order.view']);
        $this->clean($this->get($routes('show')))->assertDontSee($routes('hand_form'))->assertDontSee($routes('off'));
        $this->get(route('panel.bake_orders.to_make'))->assertOk()->assertDontSee(__('bake_orders.materials'));
        $this->get(route('panel.bake_orders.create'))->assertForbidden();
        $this->only(['commerce.bakery.order.view', 'commerce.bakery.order.manage']);
        $this->get(route('panel.bake_orders.create'))->assertOk()->assertDontSee('name="paid"', false)->assertDontSee('name="party_name"', false);
        $this->get($routes('hand_form'))->assertForbidden();

        foreach (['hand', 'money', 'off', 'settle'] as $step) {
            $this->post($routes($step), ['form_key' => (string) Str::uuid()])->assertForbidden();
        }

        $this->only(['core.sales.sale.view']);
        $this->get(route('panel.bake_orders.index'))->assertForbidden();
        // A helper may take and hand over, a manager calls off; a viewer sees no worker, no recipe.
        $roles = Permissions::templates();
        $this->assertContains('commerce.bakery.order.manage', $roles['data_entry']);
        $this->assertNotContains('core.sales.collection.reverse', $roles['data_entry']);
    }

    public function test_another_business_and_a_switched_off_module(): void
    {
        $order = $this->order();
        [$other, $theirs] = $this->owner('bakery');
        $this->bakeryOn($theirs);
        $this->get(route('panel.bake_orders.show', $order))->assertNotFound();
        $this->post(route('panel.bake_orders.off', $order), ['form_key' => (string) Str::uuid(), 'word' => 'not mine'])->assertNotFound();
        $this->get(route('panel.bake_orders.index'))->assertOk()->assertDontSee('Karim Uddin');
        // Their good is no good of mine.
        $this->assertSame('goods', $this->refused(fn () => BakeOrders::make($theirs, ['form_key' => (string) Str::uuid(), 'party_name' => 'A B', 'party_mobile' => '+8801712345679', 'occasion' => 'other', 'needed_on' => '2027-01-15', 'given_how' => 'fetch', 'lines' => [['item_id' => $this->goods['rasgulla'], 'qty' => '1', 'rate' => '1']]], (string) $other->id)));
        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $theirs->id)->where('module', 'M67')->update(['enabled' => false]);
        $theirs->refresh();
        $this->assertNotSame(200, $this->get(route('panel.bake_orders.index'))->getStatusCode());
    }

    public function test_one_line_in_the_morning_without_names_or_sums(): void
    {
        $this->order(['needed_on' => '2027-01-14']);
        $this->order(['needed_on' => '2027-01-15']);
        $this->off($this->order(['needed_on' => '2027-01-15']));
        $this->assertSame(0, OrderNews::run());
        $this->clockAt('2027-01-14 08:00');
        $this->assertSame([1, 0], [OrderNews::run(), OrderNews::run()]);
        $row = Notification::query()->where('type', 'bake_order.day')->firstOrFail();
        $text = Ids::without(json_encode($row->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('আজ ১টা অর্ডার দিতে হবে। কাল ১টা অর্ডার আছে।', (string) $text);
        $this->assertSame(0, preg_match('/Karim|৳|8000|৮,০০০/u', (string) $text));
    }

    public function test_no_worker_comes_from_an_order_and_the_words_go_with_the_account(): void
    {
        $this->order(['given_how' => 'take', 'place' => 'House 7', 'cake_words' => 'x']);
        $this->clean($this->get(route('panel.bake_orders.create')))->assertDontSee('শ্রমিক');
        $this->assertSame(['customer'], DB::table('party_roles')->distinct()->pluck('role_key')->all());
        $this->assertSame(1, Party::query()->count());
        $this->business->forceFill(['status' => 'closed'])->save();
        BakeOrders::forget($this->by());
        $this->assertSame([null, null], [($row = DB::table('bake_orders')->first())->place, $row->cake_words]);
    }
}
