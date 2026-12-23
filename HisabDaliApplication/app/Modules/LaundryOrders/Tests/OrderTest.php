<?php

namespace App\Modules\LaundryOrders\Tests;

use App\Models\AuditLog;
use App\Modules\LaundryClaims\Support\Claims;
use App\Modules\LaundryOrders\Models\LaundryLine;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Support\OrderException;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\LaundryPrices\Support\Prices;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M43.01 Orders of a laundry: what they come to, tags, changes, calling off. Added by hand (batch 27). */
class OrderTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    private function refused(string $reason, \Closure $do): OrderException
    {
        try {
            $do();
        } catch (OrderException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('laundry_orders.errors', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_an_order_has_a_number_lines_and_a_tag_for_every_piece(): void
    {
        $order = $this->laundryOrder([$this->clothes($this->shirt, $this->washIron, 3), $this->clothes($this->saree, $this->dryWash), $this->kilos('2.5', 2)], ['notes' => 'তাড়া নেই']);

        $this->assertSame([1, 'planned', '2026-12-23', '2026-12-25'], [$order->serial, $order->state, $order->taken_on->toDateString(), $order->due_on->toDateString()]);
        $this->assertSame([9000, 15000, 20000], $order->lines->pluck('amount_paisa')->all());
        $this->assertSame([44000, 44000], [$order->goods_paisa, $order->total_paisa]);
        $this->assertSame(['1-1', '1-2', '1-3', '1-4', '1-5', '1-6'], $order->pieces->pluck('tag')->all());
        $this->assertSame('কম্বল, কেজি হিসাবে ধোয়া', $order->lines[2]->name);
        $this->assertSame([$this->rasheda->getKey(), 'রাশেদা বেগম', '+8801711556677'], [$order->party_id, $order->customer_name, $order->mobile]);
        $this->assertStringStartsWith('LO-26-', $order->code());
        $this->assertSame('planned', $order->operation->status);
        $this->assertSame(2, $this->laundryOrder()->serial);
    }

    public function test_the_same_form_sent_twice_makes_one_order(): void
    {
        $data = $this->orderData();
        $first = Orders::create($this->laundry, $data, $this->laundryUserId);
        $this->assertSame($first->getKey(), Orders::create($this->laundry, $data, $this->laundryUserId)->getKey());
        $this->assertSame(1, LaundryOrder::query()->count());
    }

    public function test_a_suit_gets_two_tags(): void
    {
        $suit = Catalog::saveGarment($this->laundry, null, ['name_bn' => 'স্যুট', 'pieces' => 2], $this->laundryUserId);
        Prices::save($this->laundry, [(string) $this->dryWash->getKey() => [(string) $suit->getKey() => 40000]]);
        $order = $this->laundryOrder([$this->clothes($suit, $this->dryWash, 2)]);
        $this->assertSame([4, 80000], [$order->pieces->count(), $order->total_paisa]);
    }

    public function test_prices_come_from_the_list_and_stay_in_the_order(): void
    {
        $order = $this->laundryOrder();
        Prices::save($this->laundry, [(string) $this->washIron->getKey() => [(string) $this->shirt->getKey() => 5000]]);
        $changed = Orders::change($order, ['notes' => 'নীল শার্ট'], $this->laundryUserId);
        $this->assertSame([24000, 'নীল শার্ট'], [$changed->total_paisa, $changed->notes]);
        $this->assertSame(3000, $changed->lines[0]->price_paisa);

        // One more shirt on the same line keeps the price of that line; a new line has the price of today.
        $lines = $changed->lines->map(fn (LaundryLine $l) => ['line_id' => $l->getKey(), 'qty' => $l->position === 0 ? '4' : '1'])->all();
        $changed = Orders::change($order, ['lines' => [...$lines, $this->clothes($this->shirt, $this->washIron)]], $this->laundryUserId);
        $this->assertSame([12000, 15000, 5000], $changed->lines->pluck('amount_paisa')->all());
        $this->assertSame(['1-1', '1-2', '1-3', '1-4', '1-5', '1-6'], $changed->pieces->pluck('tag')->all());
    }

    public function test_another_price_needs_the_right_and_counts_as_a_discount(): void
    {
        $line = $this->clothes($this->shirt, $this->washIron, 10, ['price_paisa' => 2000]);
        $this->refused('price_right', fn () => $this->laundryOrder([$line], ['own_price' => false]));
        $order = $this->laundryOrder([$line]);
        $this->assertSame([20000, 30000, 10000], [$order->total_paisa, $order->lines[0]->grossPaisa(), $order->lines[0]->offPaisa()]);
        $this->assertSame($this->laundryUserId, $order->discount_by);

        // Not in the list at all.
        $none = $this->clothes($this->saree, $this->washIron);
        $this->refused('no_price', fn () => $this->laundryOrder([$none], ['own_price' => false]));
        $this->assertSame(7000, $this->laundryOrder([['price_paisa' => 7000] + $none])->total_paisa);
    }

    public function test_a_discount_stays_within_the_limit_of_the_person(): void
    {
        $user = (string) $this->asLaundryStaff('data_entry')->getKey();
        $limit = \App\Modules\Sales\Support\DiscountLimits::limitFor($this->laundry, $user);
        $this->assertNotNull($limit);

        try {
            Orders::create($this->laundry, $this->orderData(null, ['discount_type' => 'percent', 'discount_value' => (string) ($limit + 1), 'own_price' => false]), $user);
            $this->fail('Over the limit');
        } catch (SalesException $e) {
            $this->assertSame('bill_discount_value', $e->field);
        }

        $order = $this->laundryOrder(null, ['discount_type' => 'percent', 'discount_value' => '50']);
        $this->assertSame([12000, 12000], [$order->discount_paisa, $order->total_paisa]);
        // Somebody with a smaller limit may still change the day: the discount was given by the owner.
        $changed = Orders::change($order, ['due_on' => '2026-12-26'], $user);
        $this->assertSame([12000, $this->laundryUserId], [$changed->discount_paisa, $changed->discount_by]);
        $this->refused('discount_over', fn () => $this->laundryOrder(null, ['discount_value' => '500']));
    }

    public function test_the_express_charge_is_shown_before_it_is_taken(): void
    {
        LaundrySettings::save($this->laundry, ['express_rules' => [['id' => 'a', 'hours' => 6, 'type' => 'percent', 'value' => 10000], ['id' => 'b', 'hours' => 24, 'type' => 'percent', 'value' => 5000]]]);
        $data = $this->orderData(null, ['express' => true, 'due_on' => '2026-12-23', 'due_time' => '16:00', 'express_seen' => null]);
        $e = $this->refused('express_seen', fn () => Orders::create($this->laundry, $data, $this->laundryUserId));
        $this->assertStringContainsString('২৪০', $e->userMessage());
        $order = Orders::create($this->laundry, ['express_seen' => 24000] + $data, $this->laundryUserId);
        $this->assertSame([24000, 48000, '৬ ঘণ্টার মধ্যে'], [$order->express_paisa, $order->total_paisa, $order->express_name]);

        // Within 24 hours the smaller rule; the day after tomorrow none.
        $this->assertSame(12000, $this->laundryOrder(null, ['express' => true, 'due_on' => '2026-12-24', 'due_time' => '10:00'])->express_paisa);
        $this->assertSame(0, $this->laundryOrder(null, ['express' => true, 'due_on' => '2026-12-25'])->express_paisa);
        $this->refused('express_due', fn () => $this->laundryOrder(null, ['express' => true, 'due_on' => null]));

        // Other rules do not touch an order that has its charge.
        LaundrySettings::save($this->laundry, ['express_rules' => []]);
        $this->assertSame(24000, Orders::change($order, ['notes' => 'x'], $this->laundryUserId)->express_paisa);
        $this->assertSame(0, Orders::change($order, ['express' => false], $this->laundryUserId)->express_paisa);
    }

    public function test_the_day_is_proposed_from_the_work_and_skips_closed_days(): void
    {
        $this->assertSame('2026-12-26', Orders::proposeDue($this->laundry, [$this->washIron, $this->dryWash]));
        // Friday is closed.
        LaundrySettings::save($this->laundry, ['closed_days' => [5]]);
        $this->assertSame('2026-12-27', Orders::proposeDue($this->laundry->fresh(), [$this->washIron, $this->dryWash]));
        $this->assertSame('2026-12-27', $this->laundryOrder(null, ['due_on' => null])->due_on->toDateString());
        $this->refused('due_past', fn () => $this->laundryOrder(null, ['due_on' => '2026-12-22']));
        $this->refused('due_past', fn () => $this->laundryOrder(null, ['due_on' => '2026-12-23', 'due_time' => '10:00']));
        $this->refused('due_far', fn () => $this->laundryOrder(null, ['due_on' => '2027-06-01']));
        $this->assertSame('18:30', LaundryWords::clock($this->laundryOrder(null, ['due_time' => '18:30'])->due_at));
    }

    public function test_a_customer_is_found_made_or_only_a_name(): void
    {
        $order = $this->laundryOrder(null, ['mobile' => '+8801711556677', 'name' => 'রাশেদা  বেগম']);
        $this->assertSame($this->rasheda->getKey(), $order->party_id);
        $this->refused('same_person', fn () => $this->laundryOrder(null, ['mobile' => '+8801711556677', 'name' => 'করিম']));
        $new = $this->laundryOrder(null, ['mobile' => '+8801711000099', 'name' => 'নতুন মানুষ']);
        $this->assertTrue(Party::query()->findOrFail($new->party_id)->roles()->where('role_key', 'customer')->exists());
        $only = $this->laundryOrder(null, ['name' => 'পথচারী']);
        $this->assertSame([null, 'পথচারী', null], [$only->party_id, $only->customer_name, $only->mobile]);
        $this->refused('name', fn () => $this->laundryOrder(null, ['party_id' => null]));
        // Of another business.
        $this->refused('customer', fn () => $this->laundryOrder(null, ['party_id' => (string) Str::uuid()]));
    }

    public function test_pieces_taken_off_never_give_their_tag_to_another(): void
    {
        $order = $this->laundryOrder();
        $lines = fn (string $n) => $order->fresh()->lines->map(fn (LaundryLine $l) => ['line_id' => $l->getKey(), 'qty' => $l->position === 0 ? $n : '1'])->all();
        Orders::change($order, ['lines' => $lines('1')], $this->laundryUserId);
        $this->assertSame(['1-1', '1-4'], $order->fresh()->pieces->pluck('tag')->all());
        Orders::change($order, ['lines' => $lines('2')], $this->laundryUserId);
        $this->assertSame(['1-1', '1-4', '1-5'], $order->fresh()->pieces->pluck('tag')->all());

        // Worked on: it stays.
        LaundryPiece::query()->where('order_id', $order->getKey())->update(['state' => 'working', 'step' => 'wash']);
        $this->refused('piece_worked', fn () => Orders::change($order, ['lines' => $lines('1')], $this->laundryUserId));
        $this->refused('piece_worked', fn () => Orders::change($order, ['lines' => array_slice($lines('2'), 0, 1)], $this->laundryUserId));
        $this->assertSame(3, $order->fresh()->pieces->count());
    }

    public function test_clothes_with_a_claim_are_not_taken_off_the_order(): void
    {
        $order = $this->laundryOrder();
        $piece = $order->pieces[3];
        $claim = Claims::open($this->laundry, ['form_key' => (string) Str::uuid(), 'piece_id' => (string) $piece->getKey(), 'kind' => 'missing', 'seen_on' => '2026-12-23'], $this->laundryUserId);
        Claims::found($claim, false, $this->laundryUserId);
        $shirts = $order->fresh()->lines->take(1)->map(fn (LaundryLine $l) => ['line_id' => $l->getKey(), 'qty' => '3'])->all();
        $this->refused('piece_worked', fn () => Orders::change($order, ['lines' => $shirts], $this->laundryUserId));
        $this->assertSame(2, $order->lines()->count());
    }

    public function test_calling_off_and_what_is_refused_after_a_bill(): void
    {
        $order = $this->laundryOrder();
        $order->forceFill(['bill_id' => (string) Str::uuid()])->save();
        $this->refused('billed', fn () => Orders::cancel($order, 'ভুল', $this->laundryUserId));
        $this->refused('billed', fn () => Orders::change($order, ['notes' => 'x'], $this->laundryUserId));
        $this->refused('billed', fn () => Orders::setCarry($order, 5000));
        $order->forceFill(['bill_id' => null])->save();

        $this->assertSame([5000, 29000], [Orders::setCarry($order, 5000)->carry_paisa, $order->fresh()->total_paisa]);
        $this->refused('reason', fn () => Orders::cancel($order, '  ', $this->laundryUserId));
        Orders::cancel($order, 'গ্রাহক ফেরত নিয়েছেন', $this->laundryUserId);
        $this->assertSame(['cancelled', 'cancelled'], [$order->fresh()->state, $order->fresh()->operation->status]);
        $this->refused('state', fn () => Orders::change($order, ['notes' => 'x'], $this->laundryUserId));
        $this->refused('state', fn () => Orders::cancel($order, 'আবার', $this->laundryUserId));
    }

    public function test_finding_by_tag_number_mobile_and_name(): void
    {
        $order = $this->laundryOrder();
        $this->laundryOrder(null, ['name' => 'করিম মিয়া']);

        foreach (['1-4', '১-৪', '#1 - 4', '001-04', '1/4'] as $tag) {
            $this->assertSame('1-4', Orders::byTag($this->laundry, $tag)?->tag, $tag);
        }

        $this->assertNull(Orders::byTag($this->laundry, '1-9'));
        $this->assertNull(Orders::byTag($this->laundry, 'শার্ট'));
        $this->assertNull(Orders::byTag($this->signInOwner('salon')['business'], '1-4'));
        $this->asLaundryOwner();

        foreach (['1', '1-3', '০১৭১১৫৫৬৬৭৭', '6677', 'রাশেদা', $order->code()] as $words) {
            $this->assertSame([$order->getKey()], Orders::search($this->laundry, $words)->pluck('id')->all(), $words);
        }
    }

    public function test_the_change_log_has_no_mobile_and_the_two_states_agree(): void
    {
        $order = $this->laundryOrder();
        Orders::change($order, ['name' => 'নতুন নাম', 'mobile' => '+8801711000077'], $this->laundryUserId);
        Orders::notePiece($order->pieces[0], 'কলারে দাগ');
        $this->assertSame('কলারে দাগ', $order->fresh()->pieces[0]->note);
        $log = AuditLog::query()->withoutGlobalScopes()->get()->toJson();
        $this->assertStringContainsString('কলারে দাগ', json_encode(json_decode($log), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('1711000077', $log);
        $this->assertStringNotContainsString('1711556677', $log);
        $this->assertSame(1, DB::table('operations')->where('operation_type', 'laundry_order')->count());
    }
}
