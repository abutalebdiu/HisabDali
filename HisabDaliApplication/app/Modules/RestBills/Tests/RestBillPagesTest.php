<?php

namespace App\Modules\RestBills\Tests;

use App\Models\Voucher;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestOrders\Support\Orders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.05 The pages of the bills: on a phone, in Bangla digits, without javascript. Added by hand (batch 46). */
class RestBillPagesTest extends TestCase
{
    use BillSetup;

    public function test_the_whole_way_of_a_table_from_the_floor_to_the_receipt(): void
    {
        $this->charge('percent', '10');
        $order = $this->order(['kacchi' => 2, 'cola' => 1]);
        $this->whole($this->get(route('panel.rest_bills.index')))->assertSee(route('panel.rest_bills.create', $order), false)->assertSee('৳৪২৫.০০');
        $page = $this->whole($this->get(route('panel.rest_bills.create', $order)))->assertSee('৳৪৬৭.৫০')->assertSee('খসড়া বিল ছাপুন');
        preg_match('/name="form_key" value="([0-9a-f-]{36})"/', (string) $page->getContent(), $m);

        // "Work it out" with a discount in Bangla digits and three people: nothing is written.
        $back = $this->from(route('panel.rest_bills.create', $order))->post(route('panel.rest_bills.store', $order), ['form_key' => $m[1], 'look' => '1', 'less_type' => 'amount', 'less_value' => '২৫', 'people' => '৩']);
        $back->assertRedirect(route('panel.rest_bills.create', $order))->assertSessionHasNoErrors();
        $this->assertSame(0, RestBill::query()->count());
        $this->whole($this->get(route('panel.rest_bills.create', $order)))->assertSee('৳৪৪০.০০')->assertSee('৩ জনে সমান ভাগে: প্রতিজন ৳১৪৬.৬৬, শেষ জন ৳১৪৬.৬৮');

        // The draft says that it is not paid.
        foreach (['thermal80', 'thermal58', 'a5'] as $paper) {
            $this->whole($this->post(route('panel.rest_bills.draft', $order), ['form_key' => $m[1], 'less_value' => '২৫', 'paper' => $paper]))->assertSee('টাকা এখনো নেওয়া হয়নি')->assertSee('সার্ভিস চার্জ')->assertSee('৪৪০.০০')->assertSee('paper-'.$paper, false);
        }
        $this->get(route('panel.rest_bills.draft_again', $order))->assertRedirect(route('panel.rest_bills.create', $order));
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'sale')->count());

        $made = $this->post(route('panel.rest_bills.store', $order), ['form_key' => $m[1], 'less_type' => 'amount', 'less_value' => '২৫', 'payments' => [['account_id' => $this->cash(), 'amount' => '৫০০']]]);
        $bill = RestBill::query()->sole();
        $made->assertRedirect(route('panel.rest_bills.receipt', [$bill, 'print' => 1]))->assertSessionHas('success', fn ($w) => str_contains($w, '৬০.০০'));
        $this->assertSame([42500, 2500, 4000, 0, 44000], $this->sums($bill));

        foreach (['thermal80', 'thermal58', 'a5'] as $paper) {
            $this->whole($this->get(route('panel.rest_bills.receipt', [$bill, 'paper' => $paper])))->assertSeeInOrder(['টেবিল ১', 'Kacchi', 'খাবার', 'ছাড়', 'সার্ভিস চার্জ', '৪০.০০', 'মোট', '৪৪০.০০', '৬০.০০']);
        }
        $this->whole($this->get(route('panel.rest_bills.show', $bill)))->assertSee('Karim')->assertSee('৳৪৪০.০০');
        $this->get(route('panel.rest_bills.create', $order))->assertRedirect(route('panel.rest_bills.show', $bill));
        $this->whole($this->get(route('panel.rest_bills.index', ['q' => $bill->number()])))->assertSee(route('panel.rest_bills.show', $bill), false);
        $this->whole($this->get(route('panel.rest_bills.index', ['q' => 'NONE-1'])))->assertDontSee(route('panel.rest_bills.show', $bill), false);
        $this->get(route('panel.rest_bills.index', ['day' => ['x'], 'q' => ['y']]))->assertOk();
    }

    public function test_the_same_lines_stand_wherever_the_sale_is_printed(): void
    {
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        $bill = $this->bill($this->order(['kacchi' => 2]), ['less_type' => 'amount', 'less_value' => '100']); // 400 - 100 + 30 + 16.50

        foreach ([route('panel.pos.receipt', $bill->voucher_id), route('panel.sales.memo', $bill->voucher_id), route('panel.sales.show', $bill->voucher_id)] as $url) {
            $html = (string) $this->whole($this->get($url))->getContent();
            $rows = trim((string) preg_replace(['/<[^>]+>/u', '/\s+/u'], ' ', substr($html, (int) (strrpos($html, 'খাবার</td') ?: strrpos($html, 'খাবার</dt')))));
            $this->assertMatchesRegularExpression('/^খাবার ৳?\s?৪০০\.০০ ছাড় ৳?\s?১০০\.০০ সার্ভিস চার্জ ৳?\s?৩০\.০০ \S+ ৳?\s?১৬\.৫০ .{0,12} ৳?\s?৩৪৬\.৫০/u', $rows, $url);
        }

        // An ordinary sale of the counter looks as it did.
        $this->get(route('panel.pos.receipt', $this->sell(['dal' => 1])))->assertOk()->assertSee('মোট দাম')->assertDontSee('সার্ভিস চার্জ');
    }

    public function test_a_split_with_the_plates_typed(): void
    {
        $order = $this->order(['kacchi' => 2, 'dal' => 1]);
        $this->whole($this->get(route('panel.rest_bills.create', [$order, 'split' => 1])))->assertSee('data-plates', false);
        $ids = $order->lines()->pluck('id', 'item_id');
        $send = fn (array $lines, array $more = []) => $this->from(route('panel.rest_bills.create', [$order, 'split' => 1]))->post(route('panel.rest_bills.store', $order), $more + ['form_key' => (string) Str::uuid(), 'split' => '1', 'lines' => $lines, 'payments' => [['account_id' => $this->cash(), 'amount' => '']]]);
        $send([$ids[$this->goods['kacchi']] => '৩'])->assertSessionHasErrors('lines.'.$ids[$this->goods['kacchi']]);
        $this->whole($this->get(route('panel.rest_bills.create', $order)))->assertSee('এর বেশি লেখা যায় না');
        $send([])->assertSessionHasErrors('lines');
        $send([$ids[$this->goods['kacchi']] => '১'], ['less_value' => '২০০.০১'])->assertSessionHasErrors('less_value');
        $send([$ids[$this->goods['kacchi']] => '১'], ['less_type' => 'percent', 'less_value' => '101'])->assertSessionHasErrors('less_value');
        $send([$ids[$this->goods['kacchi']] => ['1']])->assertSessionHasErrors();
        $send([$ids[$this->goods['kacchi']] => '১'])->assertSessionHasNoErrors();
        $bill = RestBill::query()->sole();
        $this->assertSame([20000, 'open'], [(int) $bill->voucher->total_paisa, $order->fresh()->state]);
        $this->whole($this->get(route('panel.rest_bills.receipt', $bill)))->assertSee(e(route('panel.rest_bills.create', [$order, 'split' => 1])), false);
        $this->whole($this->get(route('panel.rest_bills.create', $order)))->assertSee('ভাগ ১')->assertSee('৳২৩০.০০');
    }

    public function test_a_parcel_from_the_order_form_in_one_press(): void
    {
        $this->whole($this->get(route('panel.rest_orders.create', ['kind' => 'parcel'])))->assertSee(route('panel.rest_bills.quick'), false)->assertSee('payments[0][account_id]', false);
        $form = ['form_key' => (string) Str::uuid(), 'kind' => 'parcel', 'q' => [$this->goods['kacchi'] => '২', $this->goods['dal'] => '']];
        $this->post(route('panel.rest_bills.quick'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.rest_bills.quick'), $form)->assertSessionHasNoErrors();
        $bill = RestBill::query()->sole();
        $this->assertSame([40000, 'parcel', 'billed', 1], [(int) $bill->voucher->total_paisa, $bill->order_kind, $bill->order->state, $bill->order->slips()->count()]);
        // At a table food is not paid before it is ordered.
        $this->post(route('panel.rest_bills.quick'), ['form_key' => (string) Str::uuid(), 'kind' => 'table', 'table_id' => (string) $this->tables[1]->id] + $form)->assertSessionHasErrors('kind');
        $this->post(route('panel.rest_bills.quick'), ['form_key' => (string) Str::uuid(), 'kind' => 'parcel'])->assertSessionHasErrors();
        // Less than all, without a customer.
        $this->post(route('panel.rest_bills.quick'), ['form_key' => (string) Str::uuid(), 'payments' => [['account_id' => $this->cash(), 'amount' => '10']]] + $form)->assertSessionHasErrors('party_id');
        $this->assertSame(1, Orders::query($this->business)->count());
    }

    public function test_taking_back_needs_a_reason_and_the_right(): void
    {
        $order = $this->order(['kacchi' => 1]);
        $bill = $this->bill($order);
        $this->post(route('panel.rest_bills.undo', $bill), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.rest_bills.undo', $bill), ['reason' => 'ভুল টেবিলে বিল হয়েছে'])->assertRedirect(route('panel.rest_bills.show', $bill))->assertSessionHas('success');
        $this->whole($this->get(route('panel.rest_bills.show', $bill)))->assertSee('বাতিল')->assertSee(route('panel.rest_bills.create', $order), false);
        $this->whole($this->get(route('panel.rest_bills.receipt', $bill)))->assertSee('stamp', false);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'service.restaurant.bill.undone')->count());

        // Who may only take orders sees no bill, who makes bills takes none back and sets nothing.
        $bill = $this->bill($order);
        $this->only(['service.restaurant.order.view', 'service.restaurant.order.record']);
        foreach (['index' => [], 'show' => [$bill], 'create' => [$order]] as $page => $with) {
            $this->get(route('panel.rest_bills.'.$page, $with))->assertForbidden();
        }
        $this->post(route('panel.rest_bills.quick'), [])->assertForbidden();
        $this->only(['service.restaurant.bill.record']);
        $this->whole($this->get(route('panel.rest_bills.show', $bill)))->assertDontSee(route('panel.rest_bills.undo', $bill), false);
        $this->post(route('panel.rest_bills.undo', $bill), ['reason' => 'ভুল টেবিলে বিল হয়েছে'])->assertForbidden();
        $this->get(route('panel.rest_settings.edit'))->assertForbidden();
        $this->get(route('panel.rest_day.index'))->assertForbidden();
        $this->assertTrue($bill->fresh()->stands);
    }

    public function test_another_house_sees_nothing(): void
    {
        $order = $this->order(['kacchi' => 1]);
        $bill = $this->bill($order);
        $open = $this->order(['dal' => 1]);
        [, $other] = $this->owner('restaurant');
        $this->kitchenOn($other);

        foreach ([route('panel.rest_bills.show', $bill), route('panel.rest_bills.receipt', $bill), route('panel.rest_bills.create', $open)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post(route('panel.rest_bills.store', $open), ['form_key' => (string) Str::uuid()])->assertNotFound();
        $this->post(route('panel.rest_bills.undo', $bill), ['reason' => 'ভুল টেবিলে বিল হয়েছে'])->assertNotFound();
        $this->get(route('panel.rest_bills.index'))->assertOk()->assertDontSee((string) $bill->id);
    }

    public function test_every_page_in_english(): void
    {
        $this->vat('5', false, ['service_kind' => 'percent', 'service_percent' => '10', 'service_vat' => true]);
        $bill = $this->bill($this->order(['kacchi' => 2]));
        $open = $this->order(['kacchi' => 1, 'dal' => 1]);

        foreach ([route('panel.rest_bills.index'), route('panel.rest_bills.show', $bill), route('panel.rest_bills.create', $open), route('panel.rest_bills.create', [$open, 'split' => 1]), route('panel.rest_settings.edit'), route('panel.rest_day.index'), route('panel.rest_day.index', ['period' => 'this_month'])] as $url) {
            $this->inEnglish($url);
        }
    }

    /** Who writes a bill picks the customer by name; the whole mobile number is on no page of it. */
    public function test_the_list_of_customers_shows_the_end_of_a_mobile_only(): void
    {
        $order = $this->order(['dal' => 1], ['kind' => 'parcel', 'table_id' => null, 'customer_name' => 'রহিমা · দোকান', 'customer_mobile' => '01819345678']);
        $this->only(['service.restaurant.bill.view', 'service.restaurant.bill.record']);
        $this->whole($this->get(route('panel.rest_bills.create', $order)))->assertSee('রহিমা · দোকান')->assertSee('…৬৭৮')->assertDontSee('01819345678')->assertDontSee('+8801819345678')->assertDontSee('০১৮১৯৩৪৫৬৭৮');
    }
}
