<?php

namespace App\Modules\RestBills\Tests;

use App\Modules\DishUses\Support\Uses;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestDays\Support\DayBook;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.05 Bills in every mixture, and who waits for whom. Added by hand (batch 46). */
class RestBillEdgesTest extends TestCase
{
    use BillSetup;

    public function test_every_mixture_of_vat_charge_discount_split_and_taking_back_adds_up(): void
    {
        $why = 'ভুল হয়েছে, আবার করব';
        $u = (string) $this->user->id;
        mt_srand(11);
        DB::table('items')->where('id', $this->goods['dal'])->update(['sell_price' => '33.33']);
        DB::table('items')->where('id', $this->goods['kacchi_half'])->update(['sell_price' => '0']);
        $this->recipe('dal', '7', ['salt' => ['1', 'gram'], 'rice' => ['55', 'gram']]);
        $this->stock('salt', 0.01, 1);
        for ($i = 0; $i < 9; $i++) {
            $kind = ['none', 'fixed', 'percent'][mt_rand(0, 2)];
            $more = ['service_kind' => $kind, 'service_fixed' => '50.01', 'service_percent' => '7.77', 'service_vat' => (bool) mt_rand(0, 1)];
            mt_rand(0, 2) === 0 ? $this->charge($kind, $kind === 'fixed' ? '33.35' : '12.5') : $this->vat(['5', '7.5', '15'][mt_rand(0, 2)], (bool) mt_rand(0, 1), $more);
            $before = $this->books();
            $stock = [$this->held('cola'), $this->held('rice'), $this->held('salt')];
            $crumbs = DB::table('rest_use_crumbs')->orderBy('item_id')->pluck('micro', 'item_id')->all();
            $order = $this->order(['kacchi' => 3, 'kacchi_half' => 1, 'dal' => 5, 'cola' => 4]);
            $live = [];
            for ($step = 0; $step < 9; $step++) {
                $order->refresh()->load('lines');
                if ($order->isOpen() && mt_rand(0, 3) > 0) {
                    $lines = $order->lines->filter(fn ($l) => $l->open() > 0)->mapWithKeys(fn ($l) => [(string) $l->id => mt_rand(0, $l->open())])->filter()->all();
                    if ($lines === [] || mt_rand(0, 3) === 0) {
                        $lines = null;
                    }
                    $data = ['lines' => $lines, 'less_type' => $t = ['amount', 'percent'][mt_rand(0, 1)], 'less_value' => $t === 'percent' ? ['0', '3.33', '100', '12.5'][mt_rand(0, 3)] : ['0', '0.01', '7.77'][mt_rand(0, 2)]];
                    // The half costs nothing here: nothing can come off it.
                    $order->lines->sum(fn ($l) => ($lines === null ? $l->open() : $lines[(string) $l->id] ?? 0) * $l->price_paisa) === 0 && $data['less_value'] = '0';
                    $q = Bills::quote($this->business, $order, $data, $u);
                    $b = $this->bill($order, $data);
                    $this->assertSame([$q['food'], $q['less'], $q['service'], $q['vat'], $q['total']], $this->sums($b));
                    $top = $b->vat_inside ? 0 : $b->vat_paisa;
                    $this->assertSame((int) $b->voucher->total_paisa, $b->food_paisa - $b->less_paisa + $b->service_paisa + $top);
                    $this->assertSame((int) $b->voucher->discount_paisa, $b->less_paisa);
                    $live[(string) $b->id] = $b;
                } elseif ($live !== []) {
                    $id = array_rand($live);
                    [fn ($b) => Bills::undo($b, $why, $u), fn ($b) => SalesService::reverseSale($b->voucher, $why, $u), fn ($b) => Vouchers::reverse($b->voucher, $why, $u)][mt_rand(0, 2)]($live[$id]);
                    unset($live[$id]);
                }
                $this->assertBooksHoldTheStock();
                $order->refresh()->load('lines');
                $stand = RestBill::query()->withoutGlobalScopes()->where('order_id', $order->id)->where('stands', true)->get();
                if (! $order->isOpen() && $stand[0]->service_kind === 'fixed') {
                    $this->assertSame($stand[0]->service_figure, (int) $stand->sum('service_paisa'));
                }
                if ($step % 4 !== 3) {
                    continue;
                }
                $t = DayBook::total(DayBook::days($this->business->fresh(), '2027-01-20', '2027-01-20'));
                $this->assertSame($t['total'], $t['food'] - $t['less'] + $t['service'] + $t['vat_top']);
                $this->assertSame($t['sold'], -$this->net('4020') - $this->net('4949'));
            }
            foreach ($live as $b) {
                Bills::undo($b, $why, $u);
            }
            $this->assertSame($before, $this->books());
            $this->assertSame($stock, [$this->held('cola'), $this->held('rice'), $this->held('salt')]);
            $this->assertEquals($crumbs, array_filter(DB::table('rest_use_crumbs')->orderBy('item_id')->pluck('micro', 'item_id')->all(), fn ($n) => $n !== 0) + $crumbs);
            Orders::cancel($order->fresh(), 'গেস্ট চলে গেছেন', false, $u);
        }
    }

    public function test_a_bill_taken_back_after_its_day_was_closed_leaves_that_day_as_it_was(): void
    {
        $this->clockAt('2027-01-19 12:00');
        $bill = $this->bill($this->order(['kacchi' => 1, 'cola' => 1]));
        $lists = fn () => [DayBook::byKind($this->business, '2027-01-19', '2027-01-19'), DayBook::byWaiter($this->business, '2027-01-19', '2027-01-19'), DayBook::byDish($this->business, '2027-01-19', '2027-01-19', true)];
        $this->clockAt('2027-01-20 12:00');
        DB::table('businesses')->where('id', $this->business->id)->update(['lock_date' => '2027-01-19']);
        $this->business->refresh();
        $this->bill($this->order(['cola' => 1]));
        $was = DayBook::days($this->business, '2027-01-19', '2027-01-19');
        $names = $lists();
        Bills::undo($bill, 'ভুল হয়েছে, আবার করব', (string) $this->user->id);

        $this->assertSame($was, DayBook::days($this->business, '2027-01-19', '2027-01-19'));
        $this->assertSame($names, $lists());
        // The day it was taken back on says where the money went.
        $t = DayBook::days($this->business, '2027-01-20', '2027-01-20')[0];
        $this->assertSame([1, 2500, 22500, -20000, -20000], [$t['bills'], $t['total'], $t['back'], $t['taken'], $t['sold']]);
        // One that is taken back on its own day is in no figure, as ever.
        Bills::undo($this->bill($this->order(['cola' => 1])), 'ভুল হয়েছে, আবার করব', (string) $this->user->id);
        $this->assertSame($t, DayBook::days($this->business, '2027-01-20', '2027-01-20')[0]);
    }

    public function test_a_parcel_form_that_was_saved_as_an_order_bills_nothing_else(): void
    {
        $key = (string) Str::uuid();
        $u = (string) $this->user->id;
        $order = Orders::open($this->business, ['kind' => 'parcel', 'form_key' => $key, 'rows' => $this->plates(['dal' => 1])], $u);
        // Back to the form, three kacchi instead of the dal, and "bill": not a bill of the dal.
        $this->assertSame('old_form', $this->refusal(fn () => Bills::make($this->business, null, ['form_key' => $key, 'order' => ['kind' => 'parcel', 'rows' => $this->plates(['kacchi' => 3])], 'payments' => [['account_id' => $this->cash(), 'amount' => null]], 'auto_pay' => true], $u)));
        $this->assertSame([3000, 'billed'], [$this->bill($order)->food_paisa, $order->fresh()->state]);
    }

    public function test_a_plate_called_off_with_two_presses_goes_once(): void
    {
        $order = $this->order(['kacchi' => 3]);
        Orders::send($order, (string) $this->user->id);
        $line = $order->lines()->sole();
        $this->asMember($this->user, $this->business);
        $url = route('panel.rest_orders.lines.cancel', [$order, $line->id]);
        $this->assertSame(1, preg_match('/action="'.preg_quote($url, '/').'"[^>]*>.*?name="form_key" value="([0-9a-f-]{36})"/s', (string) $this->get(route('panel.rest_orders.show', $order))->assertOk()->getContent(), $m));

        foreach ([1, 2] as $press) {
            $this->post($url, ['form_key' => $m[1], 'qty' => '১', 'reason' => 'ঠান্ডা', 'cooked' => '1'])->assertSessionHasNoErrors();
        }

        $this->assertSame([2, 1, 1600, 99800], [$line->fresh()->live(), DB::table('rest_wastes')->count(), $this->net('5230'), $this->held('rice')[0]]);
        $this->post($url, ['form_key' => (string) Str::uuid(), 'qty' => '1', 'reason' => 'ঠান্ডা'])->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$line->fresh()->live(), DB::table('rest_wastes')->count()]);
    }

    /** Every voucher locks the business before the stock. Who does it the other way round, or holds a row of the business that somebody else wants, stops two people for good. */
    public function test_the_order_then_the_business_then_the_stock(): void
    {
        $u = (string) $this->user->id;
        $this->bill($this->order(['cola' => 1])); // the counter is there
        $this->recipe('dal', '1', ['meat' => ['1', 'kg']]);
        $order = $this->order(['kacchi' => 2, 'cola' => 1]);
        Orders::send($order, $u);
        $parcel = ['form_key' => (string) Str::uuid(), 'order' => ['kind' => 'parcel', 'customer_name' => 'Jamal', 'rows' => $this->plates(['dal' => 1, 'cola' => 1])], 'payments' => [['account_id' => $this->cash(), 'amount' => null]], 'auto_pay' => true];

        $this->assertLocks(['rest.bill:', 'rest.order:', 'rest.customer:', 'rest.slip:', 'business'], fn () => Bills::make($this->business, null, $parcel, $u));
        $bill = null;
        $this->assertLocks(['rest.bill:', 'rest_orders', 'rest.customer:', 'business'], function () use (&$bill, $order) {
            $bill = $this->bill($order, ['customer_name' => 'Rahim', 'customer_mobile' => '01711000222']);
        });
        $this->assertLocks(['rest_orders', 'vouchers', 'business'], fn () => Vouchers::reverse($bill->voucher, 'ভুল হয়েছে, আবার করব', $u));
        $bill = $this->bill($order);
        $this->assertLocks(['rest_orders', 'vouchers', 'business'], fn () => SalesService::reverseSale($bill->voucher, 'ভুল হয়েছে, আবার করব', $u));
        $kacchi = fn () => $order->lines()->where('item_id', $this->goods['kacchi'])->sole();
        $this->assertLocks(['rest_orders', 'rest.slip:', 'business'], fn () => Orders::cancelLine($order, $kacchi(), 1, 'ঠান্ডা', true, $u));
        $this->assertLocks(['rest_orders', 'rest.slip:', 'business'], fn () => Orders::cancel($order, 'গেস্ট চলে গেছেন', true, $u));
        $this->stock('meat', 10, 100);
        $this->assertLocks(['business'], fn () => $this->assertSame(['done' => 1, 'waiting' => 0], Uses::cut($this->business, null, $u)));
    }

    /** These are locked first and in this order, before anything is written and before the stock. @param list<string> $first */
    private function assertLocks(array $first, \Closure $do): void
    {
        $log = [];
        $on = true;
        DB::listen(function ($q) use (&$log, &$on) {
            if ($on && preg_match('/for (no key update|update|share)|advisory|^insert|^update/i', $q->sql) === 1) {
                $log[] = str_contains($q->sql, 'advisory') ? preg_replace('/(?<=:).*/', '', (string) $q->bindings[0]) : (preg_match('/^select .* from "businesses" .*for (no key )?update$/', $q->sql) === 1 ? 'business' : (preg_match('/^select .* from "(\w+)" .*for \w+$/', $q->sql, $m) === 1 ? $m[1] : $q->sql));
            }
        });
        $do();
        $on = false;
        $this->assertSame($first, array_slice($log, 0, count($first)), implode("\n", array_slice($log, 0, 12)));
    }
}
