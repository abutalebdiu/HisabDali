<?php

namespace App\Modules\SalonCommission\Tests;

use App\Models\Membership;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SalonCommission\Models\CommissionChange;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionPayment;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonCommission\Support\Payments;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Stock\Support\Stores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** M42.04 The pages of commission: forms with Bangla digits, rights, the own page, English, print and Excel. Added by hand (batch 26). */
class CommissionPagesTest extends TestCase
{
    use CommissionSetup;
    use RefreshDatabase;

    private function noRawWords(string $html, string $where): void
    {
        $this->assertSame(0, preg_match('/\b(salon_commission|salon_services|reports|ui|vehicle_costs)\.[a-z_]+(\.[a-z_]+)*/', strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html)), $m), $where.' '.($m[0] ?? ''));
    }

    public function test_from_a_rule_to_the_money_by_the_pages(): void
    {
        $this->get(route('panel.salon_commission.index'))->assertOk()->assertSee('কে কত কমিশন পান তা এখনো লেখা হয়নি');
        $this->get(route('panel.salon_commission.payments'))->assertOk()->assertSee('এখন কারও কমিশন বাকি নেই');
        $send = fn (array $data) => $this->post(route('panel.salon_commission.rules.store'), $data + ['scope' => 'all', 'way' => 'percent', 'value' => '১২.৫', 'starts_on' => '2026-12-01']);
        $send([])->assertSessionHasNoErrors();
        $this->assertSame([1250, null], [($rule = CommissionRule::query()->sole())->value, $rule->staff_id]);
        $send(['value' => '101'])->assertSessionHasErrors('value');
        $send(['scope' => 'service'])->assertSessionHasErrors('service_id');
        $send(['scope' => 'service', 'service_id' => (string) Str::uuid()])->assertSessionHasErrors('service_id');
        $send([])->assertSessionHasErrors('starts_on');
        $send(['scope' => 'service', 'service_id' => $this->facial->id, 'way' => 'fixed', 'value' => '১৫০', 'staff_id' => $this->mitu->id])->assertSessionHasNoErrors();
        $this->get(route('panel.salon_commission.rules'))->assertOk()->assertSee('১২.৫%')->assertSee('প্রতিটিতে ৳১৫০.০০')->assertSee('মিতু রানী: ফেসিয়াল');

        $bill = $this->bill([[$this->haircut, $this->shirin], [$this->facial, $this->mitu], [$this->haircut, null]]);
        $this->get(route('panel.salon_commission.index'))->assertOk()->assertSee('৳২৫.০০')->assertSee('৳১৫০.০০')->assertSee('১ সেবায় কে করেছেন লেখা নেই')->assertDontSee('name="seen"', false);
        $this->get(route('panel.salon_commission.show', $this->mitu))->assertOk()->assertSee('ফেসিয়াল')->assertSee(route('panel.salon_bills.show', $bill), false);
        $change = fn (array $data) => $this->post(route('panel.salon_commission.changes.store', $this->mitu), $data + ['form_key' => (string) Str::uuid(), 'month' => '2026-12', 'side' => 'plus', 'amount' => '৫০', 'reason' => 'ঈদের আগে বেশি কাজ']);
        $change([])->assertSessionHasNoErrors();
        $change(['side' => 'minus', 'amount' => '20'])->assertSessionHasNoErrors();
        $change(['amount' => '0'])->assertSessionHasErrors('amount');
        $change(['month' => '2027-01'])->assertSessionHasErrors('month');
        $this->delete(route('panel.salon_commission.changes.destroy', CommissionChange::query()->where('amount_paisa', -2000)->sole()))->assertSessionHasNoErrors();
        $this->assertSame(20000, $this->total('2026-12', $this->mitu));

        $this->clockAt('2027-01-02 10:00');
        $this->get(route('panel.salon_commission.index', ['month' => '2026-12']))->assertOk()->assertSee('name="seen" value="22500"', false);
        $this->post(route('panel.salon_commission.close'), ['month' => '2026-12', 'seen' => '5'])->assertSessionHasErrors('form');
        $this->post(route('panel.salon_commission.close'), ['month' => '2026-12', 'seen' => '22500'])->assertSessionHasNoErrors();
        $this->get(route('panel.salon_commission.index', ['month' => '2026-12']))->assertOk()->assertSee('আর বদলাবে না')->assertSee('মাস আবার খুলুন');
        $pay = fn (array $data) => $this->post(route('panel.salon_commission.payments.store'), $data + ['form_key' => (string) Str::uuid(), 'staff_id' => $this->mitu->id, 'amount' => '১২০', 'account_id' => $this->cash(), 'day' => '2027-01-02']);
        $pay(['amount' => '201'])->assertSessionHasErrors('amount');
        $pay(['staff_id' => (string) Str::uuid()])->assertSessionHasErrors('staff_id');
        $pay([])->assertSessionHasNoErrors();
        $this->assertSame(8000, Payments::open($this->salon)[$this->mitu->id]);
        $this->get(route('panel.salon_commission.payments', ['staff' => $this->mitu->id]))->assertOk()->assertSee('বাকি ৳৮০.০০')->assertSee('৳১২০.০০')->assertSee('value="৮০', false);
        $payment = CommissionPayment::query()->sole();
        $this->get(route('panel.vouchers.show', $payment->voucher))->assertOk()->assertSee('কমিশন দেওয়া');
        $this->get(route('panel.vouchers.index'))->assertOk()->assertSee('সেলুনের কমিশন');
        $this->post(route('panel.salon_commission.payments.undo', $payment), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.salon_commission.payments.undo', $payment), ['reason' => 'ভুল মানুষকে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.salon_commission.open', CommissionMonth::query()->sole()), ['reason' => 'ভুল ধরা পড়েছে মাসে'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance('2020'));
    }

    public function test_every_page_in_english_and_on_paper(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->rule('kind', 'fixed', 3000, $this->shirin, ['kind' => 'hair']);
        $this->rule('goods', 'percent', 500, null, ['starts_on' => '2027-02-01']);
        $this->bill([[$this->haircut, $this->shirin], [$this->bridal, $this->mitu]]);
        $this->clockAt('2027-01-02 10:00');

        foreach ([false, true] as $closed) {
            $closed && $this->close('2026-12');
            $q = ['month' => '2026-12'];

            foreach (['bn', 'en'] as $lang) {
                $this->withSession(['locale' => $lang]);

                foreach ([route('panel.salon_commission.index', $q), route('panel.salon_commission.show', [$this->mitu] + $q), route('panel.salon_commission.rules'), route('panel.salon_commission.payments'), route('panel.salon_commission.index', $q + ['export' => 'csv']), route('panel.salon_commission.index', $q + ['export' => 'pdf']), route('panel.salon_commission.show', [$this->mitu] + $q + ['export' => 'csv'])] as $url) {
                    $page = $this->get($url)->assertOk();
                    $this->noRawWords($page->baseResponse instanceof StreamedResponse ? $page->streamedContent() : (string) $page->getContent(), $url);
                }
            }
        }

    }

    public function test_who_may_see_and_do_what(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->bill([[$this->haircut, $this->shirin], [$this->facial, $this->mitu]]);

        // The person at the counter has a login and is a staff member: only the own page.
        $user = $this->asSalonStaff('data_entry');
        $this->get(route('panel.my_commission.index'))->assertNotFound();
        $membership = Membership::query()->withoutGlobalScope('business')->where('business_id', $this->salon->id)->where('user_id', $user->id)->sole();
        $this->mitu->forceFill(['membership_id' => $membership->id])->save();
        $this->get(route('panel.my_commission.index'))->assertOk()->assertSee('৳১০০.০০')->assertDontSee('শিরিন')->assertDontSee('চুল কাটা');
        $this->get(route('panel.salon_services.index'))->assertOk()->assertSee('আমার কমিশন');

        foreach (['index', 'rules', 'payments'] as $page) {
            $this->get(route('panel.salon_commission.'.$page))->assertForbidden();
        }

        $this->get(route('panel.salon_commission.show', $this->shirin))->assertForbidden();
        $this->post(route('panel.salon_commission.close'), ['month' => '2026-12', 'seen' => 0])->assertForbidden();

        // A manager may, but not for themselves.
        $manager = $this->asSalonStaff('manager');
        $this->shirin->forceFill(['membership_id' => Membership::query()->withoutGlobalScope('business')->where('business_id', $this->salon->id)->where('user_id', $manager->id)->value('id')])->save();
        $change = fn ($staff) => $this->post(route('panel.salon_commission.changes.store', $staff), ['form_key' => (string) Str::uuid(), 'month' => '2026-12', 'side' => 'plus', 'amount' => '50', 'reason' => 'বেশি কাজ']);
        $change($this->mitu)->assertSessionHasNoErrors();
        $change($this->shirin)->assertSessionHasErrors('amount');
        $this->post(route('panel.salon_commission.rules.store'), ['scope' => 'all', 'way' => 'percent', 'value' => '90', 'starts_on' => '2026-12-01', 'staff_id' => $this->shirin->id])->assertSessionHasErrors('staff_id');

        // Another salon sees none of it.
        $this->signInOwner('salon');
        $this->get(route('panel.salon_commission.show', $this->mitu))->assertNotFound();
        $this->delete(route('panel.salon_commission.changes.destroy', CommissionChange::query()->withoutGlobalScope('business')->first()->id))->assertNotFound();
        $this->post(route('panel.salon_commission.rules.take_back', CommissionRule::query()->withoutGlobalScope('business')->first()->id))->assertNotFound();
        $this->get(route('panel.salon_commission.index'))->assertOk()->assertDontSee('মিতু');
    }

    public function test_goods_and_what_came_back_of_them(): void
    {
        $unit = Unit::query()->where('key', 'piece')->value('id');
        $item = new Item;
        $item->forceFill(['business_id' => $this->salon->id, 'item_type' => 'goods', 'name' => 'ফেসওয়াশ', 'category_id' => ProductCategory::query()->where('status', 'active')->value('id'), 'base_unit_id' => $unit, 'track_stock' => true, 'track_lots' => false, 'sell_price' => '300'])->save();
        Adjustments::create($this->salon, 'adjust_in', ['item_id' => $item->id, 'store_id' => (string) Stores::ensureDefault($this->salon)->id, 'qty' => '10', 'unit_id' => $unit, 'rate' => '200', 'date' => '2026-12-01', 'reason' => 'পরীক্ষার মাল এলো'], Posting::ONLINE, $this->salonOwner->id);
        $this->rule('all', 'percent', 9000);
        $bill = $this->bill([], ['goods' => [['item_id' => $item->id, 'unit_id' => $unit, 'qty' => '3', 'staff_id' => $this->mitu->id]]]);
        // The rule of the services is not for goods.
        $this->assertSame(0, $this->total('2026-12', $this->mitu));
        $this->rule('goods', 'percent', 1000);
        $this->assertSame(9000, $this->total('2026-12', $this->mitu));
        $back = fn (string $qty) => SalesService::createReturn($this->salon, $bill->voucher, ['voucher_date' => now('Asia/Dhaka')->toDateString(), 'return_reason' => 'গ্রাহক ফেরত দিলেন', 'lines' => [(string) $bill->lines()->first()->voucher_line_id => ['qty' => $qty, 'stock_location_id' => (string) Stores::ensureDefault($this->salon)->id]], 'refunds' => [['account_id' => $this->cash(), 'amount' => '300']]], (string) $this->salonOwner->id);
        $back('1');
        $this->assertSame(6000, $this->total('2026-12', $this->mitu));
        $this->clockAt('2027-01-02 10:00');
        $this->close('2026-12');
        $this->assertSame(0, $this->total('2027-01', $this->mitu));
        $back('1');
        $this->assertSame(-3000, $this->total('2027-01', $this->mitu));
        $this->clockAt('2027-01-31 20:00');
        $this->close('2027-01');
        $this->clockAt('2027-02-02 10:00');
        $this->assertSame(0, $this->total('2027-02', $this->mitu));
        $back('1');
        $this->assertSame(-3000, $this->total('2027-02', $this->mitu));
    }
}
