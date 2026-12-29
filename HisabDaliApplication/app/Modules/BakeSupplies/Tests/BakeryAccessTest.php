<?php

namespace App\Modules\BakeSupplies\Tests;

use App\Models\BusinessModule;
use App\Modules\BakeGoods\Support\BakeBook;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67 Who sees and may do what in a bakery: who only records the round, ids of nobody or of another shop, words on the sheet of the kitchen, the owner's rule on the role of a worker. Added by hand (batch 40). */
class BakeryAccessTest extends TestCase
{
    use RefreshDatabase;
    use SupplySetup;

    public function test_who_only_records_the_round_finds_his_page(): void
    {
        $link = 'href="'.route('panel.bake_supplies.index').'"';
        $this->only(['commerce.bakery.supply.record', 'core.report.dashboard.view']);
        // In the menu and among the quick buttons, and the page opens.
        $this->assertGreaterThan(1, substr_count((string) $this->get('/panel')->assertOk()->getContent(), $link));
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee('name="form_key"', false);
        $this->only(['commerce.bakery.supply.view', 'core.report.dashboard.view']);
        $this->get('/panel')->assertOk()->assertSee($link, false);
        $this->only(['commerce.bakery.batch.view', 'core.report.dashboard.view']);
        $this->get('/panel')->assertOk()->assertDontSee($link, false);
    }

    public function test_ids_that_are_none_or_of_another_shop_are_refused(): void
    {
        $order = $this->order();
        $this->give($this->stall, ['rasgulla' => ['20']]);
        [$mine, $owner, $goods, $stall] = [$this->business, $this->user, $this->goods, $this->stall];
        // The other shop: a good, a customer, a store, an outlet, an account.
        [$user, $other] = $this->owner('bakery');
        $this->bakeryOn($other);
        [$this->user, $this->business] = [$user, $other];
        $good = (string) BakeBook::add($other, ['kind' => 'made', 'name' => 'Far bun', 'unit' => 'piece', 'sell_price' => '5', 'shelf_days' => null], (string) $user->id)->item_id;
        $far = Outlets::add($other, ['kind' => 'shop', 'party_name' => 'Far stall', 'party_mobile' => '+8801811111112'], (string) $user->id);
        $store = Outlets::add($other, ['kind' => 'own', 'store_name' => 'Far branch'], (string) $user->id);
        $cash = (string) SalesBook::cashAccountId($other);
        [$this->user, $this->business, $this->goods, $this->stall] = [$owner, $mine, $goods, $stall];
        $this->asMember($owner, $mine);
        $kg = (string) DB::table('units')->where('key', 'kg')->value('id');
        $count = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['vouchers', 'quotations', 'bake_orders', 'bake_supplies', 'bake_outlets', 'bake_outlet_prices', 'bake_goods', 'bake_recipes', 'bake_batches', 'bake_day_lines', 'bake_takings', 'stock_entries', 'party_roles', 'parties']);
        $before = $count();
        $day = ['day' => '2027-01-14'];
        $new = ['occasion' => 'wedding', 'needed_on' => '2027-01-20', 'given_how' => 'fetch', 'party_name' => 'Some one'];
        $forms = [];

        foreach ([$good, 'none', '0'] as $id) {
            array_push($forms, ['/panel/bake_orders', $new + ['goods' => [$id => ['qty' => '1', 'rate' => '5']]]], ['/panel/bake_orders', $new + ['more' => [['item' => $id, 'qty' => '1', 'rate' => '5']]]], ['/panel/bake_supplies', $day + ['outlet' => (string) $stall->id, 'goods' => [$id => ['give' => '1']]]],
                ['/panel/bake_supplies', $day + ['outlet' => (string) $this->branch->id, 'goods' => [$id => ['give' => '1']]]], ['/panel/bake_outlets/'.$stall->id.'/goods', ['from_on' => '2027-01-14', 'goods' => [$id => ['usual' => '1', 'price' => '5']]]], ['/panel/bake_recipes', ['item_id' => $id, 'yield_qty' => '1', 'lines' => [['item_id' => $goods['flour'], 'qty' => '1', 'unit_id' => $kg]]]],
                ['/panel/bake_recipes', ['item_id' => $goods['sandesh'], 'yield_qty' => '1', 'lines' => [['item_id' => $id, 'qty' => '1', 'unit_id' => $kg]]]], ['/panel/bake_batches', $day + ['rows' => [$goods['sandesh'] => ['qty' => '1', 'lined' => '1', 'lines' => [['item_id' => $id, 'qty' => '1', 'unit_id' => $kg]]]]]], ['/panel/bake_batches', $day + ['rows' => [$id => ['qty' => '1', 'lined' => '1', 'lines' => [['item_id' => $goods['flour'], 'qty' => '1', 'unit_id' => $kg]]]]]],
                ['/panel/bake_days', $day + ['rows' => [$id => ['left' => '1', 'seen' => '0', 'way' => 'count']]]], ['/panel/bake_goods', ['kind' => 'made', 'item_id' => $id]]);
        }

        foreach ([(string) $far->id, 'none', '0'] as $id) {
            array_push($forms, ['/panel/bake_supplies/money', $day + ['paid' => [$id => '5']]]);
        }

        array_push($forms, ['/panel/bake_orders', ['party_id' => (string) $far->party_id, 'party_name' => ''] + $new + ['goods' => [$goods['sandesh'] => ['qty' => '1', 'rate' => '5']]]], ['/panel/bake_orders', $new + ['goods' => [$goods['sandesh'] => ['qty' => '1', 'rate' => '5']], 'paid' => '1', 'account_id' => $cash]], ['/panel/bake_orders/'.$order->id.'/money', $day + ['paid' => '5', 'account_id' => $cash]],
            ['/panel/bake_supplies/money', $day + ['paid' => [(string) $stall->id => '5'], 'account_id' => $cash]], ['/panel/bake_outlets', ['kind' => 'shop', 'party_id' => (string) $far->party_id]], ['/panel/bake_outlets', ['kind' => 'own', 'stock_location_id' => (string) $store->stock_location_id]], ['/panel/bake_days', $day + ['store_id' => (string) $store->stock_location_id, 'rows' => [$goods['sandesh'] => ['left' => '1', 'seen' => '50000', 'way' => 'waste', 'reason' => 'stale']]]]);

        foreach ($forms as $i => [$url, $data]) {
            $this->post($url, $data + ['form_key' => (string) Str::uuid()])->assertRedirect();
            $this->assertTrue(session()->has('errors') || session()->has('error'), $i.' '.$url.' '.json_encode($data));
            $this->assertSame($before, $count(), $i.' '.$url);
            session()->forget(['errors', 'error']);
        }

        $this->post('/panel/bake_supplies', $day + ['form_key' => (string) Str::uuid(), 'outlet' => (string) $far->id, 'goods' => [$goods['rasgulla'] => ['give' => '1']]])->assertNotFound();
        foreach (['bake_goods/'.$good.'/edit', 'bake_recipes/good/'.$good, 'bake_days/label/'.$good, 'bake_outlets/'.$far->id, 'bake_outlets/'.$far->id.'/take', 'bake_outlets/'.$far->id.'/goods'] as $url) {
            $this->get('/panel/'.$url)->assertNotFound();
        }
        foreach (['bake_orders/create?party='.$far->party_id, 'bake_supplies?outlet='.$far->id, 'bake_days?store='.$store->stock_location_id, 'bake_days/report?item='.$good, 'bake_batches/review?qty['.$goods['rasgulla'].']=5&qty['.$good.']=5'] as $url) {
            $this->get('/panel/'.$url)->assertOk()->assertDontSee('Far ');
        }
        // A number no page can read is no number, not a broken page.
        $recipe = $this->recipe('rasgulla', '100', ['flour' => ['1', 'kg']]);
        $this->get('/panel/bake_recipes/'.$recipe->id.'?make=5e2')->assertOk();
        $this->get('/panel/bake_batches/review?qty['.$goods['rasgulla'].']=5e2')->assertRedirect();
        $this->clean($this->get('/panel/bake_recipes/'.$recipe->id.'?make=৫০'));
    }

    public function test_no_mobile_on_the_sheet_of_the_kitchen(): void
    {
        $form = ['occasion' => 'wedding', 'needed_on' => '2027-01-20', 'given_how' => 'fetch', 'party_name' => 'Some one', 'goods' => [$this->goods['sandesh'] => ['qty' => '1', 'rate' => '5']]];
        $this->post('/panel/bake_orders', $form + ['form_key' => (string) Str::uuid(), 'note' => 'ফোন ০১৭১১-৫৫৫২২২'])->assertSessionHasErrors(['note' => __('bake_orders.errors.number_in_words')]);
        $this->post('/panel/bake_orders', $form + ['form_key' => (string) Str::uuid(), 'note' => '2027-01-20 10:00, 40 boxes'])->assertSessionHasNoErrors();
    }

    /** The owner's rule of 29 Dec 2026: the role of a worker comes only with HR; no page of the bakery makes one or offers one, nor writes a wage for somebody who is none. */
    public function test_no_worker_without_hr_and_no_wage_for_a_customer(): void
    {
        $customer = (string) $this->stall->party_id;
        $cash = (string) SalesBook::cashAccountId($this->business);
        $day = ['day' => '2027-01-14'];
        $hr = function (bool $on) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M79'], ['enabled' => $on]);
            $this->business = $this->business->fresh();
            $this->freshAccess();
            $this->openBusinessAs($this->user, $this->business);
        };
        $rate = fn (string $who) => ['party_id' => $who, 'basis' => 'batch', 'rate' => '50', 'starts_on' => '2027-01-01'];
        $wage = fn (string $who) => ['to' => '2027-01-14', 'rows' => [$who => ['on' => '1', 'seen' => '0', 'add' => '50', 'add_words' => 'By hand']]];
        $ahead = fn (string $who) => $day + ['account_id' => $cash, 'ahead' => '1', 'pay' => [$who => ['on' => '1', 'amount' => '50']]];
        $roles = fn () => DB::table('party_roles')->distinct()->orderBy('role_key')->pluck('role_key')->all();
        $send = fn (string $url, array $data) => $this->post($url, $data + ['form_key' => (string) Str::uuid(), 'role' => 'worker', 'roles' => ['worker']]);
        $this->stock('flour', 50, 2500);
        $lines = ['lined' => '1', 'lines' => [['item_id' => $this->goods['flour'], 'qty' => '1', 'unit_id' => (string) DB::table('units')->where('key', 'kg')->value('id')]]];
        $hr(false);

        foreach ([['baker_wage_rates', $rate($customer)], ['baker_wages/reckon', $wage($customer)], ['baker_wages/pay', $ahead($customer)], ['baker_wages/people', ['name' => 'Selim']], ['bake_batches', $day + ['rows' => [$this->goods['sandesh'] => ['qty' => '1', 'maker_party_id' => $customer] + $lines]]]] as [$url, $data]) {
            $send('/panel/'.$url, $data)->assertRedirect();
            $this->assertTrue(session()->has('errors') || session()->has('error'), $url);
        }

        $send('/panel/bake_orders', ['occasion' => 'wedding', 'needed_on' => '2027-01-20', 'given_how' => 'fetch', 'party_name' => 'Some one', 'goods' => [$this->goods['sandesh'] => ['qty' => '1', 'rate' => '5']]])->assertSessionHasNoErrors();
        $send('/panel/bake_outlets', ['kind' => 'shop', 'party_name' => 'Other stall'])->assertSessionHasNoErrors();
        $this->assertSame(['customer'], $roles());

        // With HR on a customer is still none of the makers; one of the staff is.
        $hr(true);
        $selim = (string) Makers::add($this->business, ['name' => 'Selim'])->id;

        foreach ([['baker_wage_rates', $rate($customer)], ['baker_wages/reckon', $wage($customer)], ['baker_wages/pay', $ahead($customer)]] as [$url, $data]) {
            $send('/panel/'.$url, $data)->assertRedirect();
            $this->assertTrue(session()->has('errors'), $url.json_encode([DB::table('baker_wage_rates')->count(), session()->all()], JSON_UNESCAPED_UNICODE));
        }
        $this->assertSame([0, 0, 0], [DB::table('baker_wage_rates')->count(), DB::table('baker_wage_runs')->count(), DB::table('baker_wage_payments')->count()]);
        $send('/panel/baker_wage_rates', $rate($selim))->assertSessionHasNoErrors();
        $send('/panel/baker_wages/reckon', $wage($selim))->assertSessionHasNoErrors();

        // HR off again: what he is owed is paid, his rate can still be put right, an advance is refused.
        $hr(false);
        $this->put('/panel/baker_wage_rates/'.DB::table('baker_wage_rates')->value('id'), ['rate' => '60'] + $rate($selim))->assertSessionHasNoErrors();
        $send('/panel/baker_wages/pay', ['ahead' => '0'] + $ahead($selim))->assertSessionHasNoErrors();
        $send('/panel/baker_wages/pay', $ahead($selim))->assertSessionHasErrors();
        $this->assertSame(1, DB::table('baker_wage_payments')->count());
    }
}
