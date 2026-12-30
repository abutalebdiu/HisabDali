<?php

namespace App\Modules\RestOrders\Tests;

use App\Models\BusinessModule;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\RestKitchen\Models\RestSlip;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Modules\RestWaiters\Support\Waiters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.02 The pages of tables, waiters, orders and the kitchen. Added by hand (batch 46). */
class OrderPagesTest extends TestCase
{
    use PageWalk;
    use RestSetup;

    public function test_a_waiter_writes_an_order_with_bangla_digits_and_sends_it(): void
    {
        $this->get(route('panel.rest_orders.create', ['kind' => 'table', 'table' => $this->tables[1]->id]))->assertOk()->assertSee('q['.$this->food['half'].']', false);
        $form = ['form_key' => (string) Str::uuid(), 'kind' => 'table', 'table_id' => (string) $this->tables[1]->id, 'guests' => '৪', 'q' => [$this->food['full'] => '২', $this->food['half'] => '', $this->food['water'] => '১'], 'n' => [$this->food['full'] => ' ঝাল কম '], 'send' => 1];
        $order = null;

        foreach ([1, 2] as $press) {
            $this->post(route('panel.rest_orders.store'), $form)->assertRedirect(route('panel.rest_orders.show', $order = RestOrder::query()->sole()));
        }

        $this->assertSame([4, 38000, 'ঝাল কম'], [$order->guests, $order->foodPaisa(), $this->lineOf($order, 'full')->note]);
        $slip = RestSlip::query()->sole();
        $this->assertSame([['Biryani', 2, 0]], $this->onSlip($slip));

        $this->post(route('panel.rest_orders.add', $order), ['form_key' => (string) Str::uuid(), 'q' => [$this->food['curry'] => '৩']])->assertRedirect();
        $this->get(route('panel.rest_orders.show', $order))->assertOk()->assertSee(route('panel.rest_orders.send', $order));
        $this->post(route('panel.rest_orders.send', $order))->assertRedirect();
        $this->assertSame(2, RestSlip::query()->count());
        $this->post(route('panel.rest_orders.lines.cancel', [$order, $this->lineOf($order, 'curry')->id]), ['qty' => '১', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.rest_orders.lines.cancel', [$order, $this->lineOf($order, 'curry')->id]), ['qty' => '১', 'reason' => 'দেরি'])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->lineOf($order, 'curry')->live());
        $this->post(route('panel.rest_orders.lines.change', [$order, $this->lineOf($order, 'curry')->id]), ['qty' => '৫', 'note' => ''])->assertSessionHasNoErrors();
        $this->assertSame(5, $this->lineOf($order, 'curry')->live());
        $this->get(route('panel.rest_orders.index'))->assertOk()->assertSee($order->restTable->label());
    }

    public function test_slips_print_by_themselves_when_the_house_wants_it(): void
    {
        $form = fn () => ['form_key' => (string) Str::uuid(), 'kind' => 'parcel', 'q' => [$this->food['full'] => 1], 'send' => 1];
        $this->post(route('panel.rest_orders.settings.save'), ['print_slip' => 1, 'slip_paper' => '58'])->assertSessionHasNoErrors();
        $this->assertSame(['delivery_customer' => false, 'print_slip' => true, 'slip_paper' => '58'], OrderSettings::of($this->business->fresh()));
        $this->openBusinessAs($this->user, $this->business->fresh());
        $to = $this->post(route('panel.rest_orders.store'), $form())->headers->get('Location');
        $this->assertStringContainsString('auto=1', (string) $to);
        $this->get($to)->assertOk()->assertSee('58mm', false)->assertSee("addEventListener('load', () => window.print())", false)->assertDontSee('৳');
    }

    public function test_the_page_of_a_waiter_and_of_the_cook_show_only_what_they_may(): void
    {
        $order = Orders::open($this->business, ['kind' => 'delivery', 'customer_name' => 'রহিমা বেগম', 'customer_mobile' => '01712345678', 'rows' => $this->rows(['full' => 1])], (string) $this->user->id);
        $slip = Orders::send($order);

        $this->only(['kitchen.record']);
        $html = $this->get(route('panel.rest_kitchen.index'))->assertOk()->assertSee('Biryani')->getContent();

        foreach (['রহিমা', '01712345678', '০১৭১২৩৪৫৬৭৮', '৳'] as $secret) {
            $this->assertStringNotContainsString($secret, substr($html, (int) strpos($html, 'id="rest-kitchen"')));
            $this->get(route('panel.rest_kitchen.print', $slip))->assertOk()->assertDontSee($secret);
        }

        $this->get(route('panel.rest_orders.index'))->assertForbidden();
        $this->post(route('panel.rest_kitchen.to', $slip), ['to' => 'cooking'])->assertRedirect();
        $this->assertSame('cooking', $slip->fresh()->state);

        $this->only(['order.view', 'order.record']);
        $this->get(route('panel.rest_kitchen.index'))->assertForbidden();
        $this->get(route('panel.rest_orders.show', $order))->assertOk()->assertDontSee(route('panel.rest_orders.lines.cancel', [$order, $this->lineOf($order, 'full')->id]))->assertDontSee('01712345678');
        $this->post(route('panel.rest_orders.lines.cancel', [$order, $this->lineOf($order, 'full')->id]), ['qty' => 1, 'reason' => 'x'])->assertForbidden();
        $this->post(route('panel.rest_orders.cancel', $order), ['reason' => 'ভুল'])->assertForbidden();
        // One that never went to the kitchen he may call off himself.
        $mine = $this->order();
        $this->post(route('panel.rest_orders.cancel', $mine), ['reason' => 'ভুল'])->assertRedirect(route('panel.rest_orders.index'));
        $this->assertSame('cancelled', $mine->fresh()->state);
        $this->get(route('panel.rest_tables.index'))->assertForbidden();
        $this->get(route('panel.rest_orders.settings'))->assertForbidden();

        $this->only(['order.view']);
        $this->get(route('panel.rest_orders.create'))->assertForbidden();
        $this->get(route('panel.rest_orders.index'))->assertOk()->assertDontSee(route('panel.rest_orders.create', ['kind' => 'parcel']));
    }

    public function test_another_business_sees_nothing_of_it(): void
    {
        $order = $this->order();
        $slip = Orders::send($order);
        $mine = $this->business;
        [$other, $elsewhere] = $this->owner('restaurant');
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $elsewhere->id, 'module' => 'M82'], ['enabled' => true]);
        $this->freshAccess();

        foreach ([route('panel.rest_orders.show', $order), route('panel.rest_kitchen.print', $slip), route('panel.rest_tables.edit', $this->tables[1])] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->post(route('panel.rest_kitchen.to', $slip), ['to' => 'ready'])->assertNotFound();
        $this->assertSame('table', $this->refusal(fn () => Orders::open($elsewhere, ['kind' => 'table', 'table_id' => (string) $this->tables[1]->id], (string) $other->id)));
        $this->assertSame($mine->id, $order->business_id);
    }

    public function test_every_page_opens_and_has_its_words_in_both_languages(): void
    {
        $waiter = Waiters::add($this->business, ['name' => 'Karim'], (string) $this->user->id);
        $a = $this->order(more: ['waiter_id' => (string) $waiter->id]);
        Orders::send($a);
        Orders::change($a, $this->lineOf($a, 'full'), 2, 'Hot');
        $this->off($a, 'full', 1);
        Orders::add($a, $this->rows(['curry' => 1]));
        $this->order(['curry' => 1], 1);
        $b = $this->order(['curry' => 1], 2);
        Orders::join($b, $this->order([], 3));
        Orders::cancel($this->order(['full' => 1], 3), 'Gone');
        Orders::open($this->business, ['kind' => 'delivery', 'goes_to' => 'Bazar', 'rows' => $this->rows(['full' => 1])], (string) $this->user->id);
        $starts = [route('panel.rest_orders.index'), route('panel.rest_kitchen.index'), route('panel.rest_tables.index'), route('panel.rest_waiters.index'), route('panel.rest_orders.day'), route('panel.rest_orders.settings'), route('panel.rest_orders.show', $a)];

        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages($starts, '#^/panel/rest_(orders|kitchen|tables|waiters)#', $locale, ['VAT', 'Biryani', 'Curry', 'Water', 'Karim', 'Hot', 'Gone', 'Bazar', 'নিচতলা', 'ভাত', 'পানীয়', 'গেস্ট চান না', 'হাফ', $this->business->name, $this->user->name], 200);
            $this->assertSame([], $walk['faults'], $locale);
            $this->assertGreaterThan(12, $walk['pages']);
        }
    }

    /** Words that go to the kitchen, the audit and the days of the house hold no mobile number. */
    public function test_no_mobile_number_in_the_words_for_the_kitchen(): void
    {
        $order = $this->order(['full' => 2]);
        Orders::send($order);
        $line = $this->lineOf($order, 'full');
        $said = 'রহিমাকে জানান ০১৭১২-৩৪৫৬৭৮';
        $me = (string) $this->user->id;
        $this->assertSame('no_mobile', $this->refusal(fn () => Orders::add($order, [['item_id' => $this->food['water'], 'qty' => 1, 'note' => $said]])));
        $this->assertSame('no_mobile', $this->refusal(fn () => Orders::change($order, $line, 2, $said)));
        $this->assertSame('no_mobile', $this->refusal(fn () => Orders::cancelLine($order, $line, 1, $said, true, $me)));
        $this->assertSame('no_mobile', $this->refusal(fn () => Orders::cancel($order, $said, true, $me)));
        $this->assertSame(0, DB::table('rest_wastes')->count());
        $this->from(route('panel.rest_orders.show', $order))->followingRedirects()->post(route('panel.rest_orders.lines.change', [$order, $line->id]), ['qty' => 2, 'note' => $said])->assertOk()->assertSee(__('rest_orders.errors.no_mobile'));
        $this->assertNull($line->fresh()->note);
    }
}
