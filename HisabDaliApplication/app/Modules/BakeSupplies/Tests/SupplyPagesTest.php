<?php

namespace App\Modules\BakeSupplies\Tests;

use App\Models\Voucher;
use App\Modules\BakeOrders\Database\Seeders\BakeOrderDemo;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeSupplies\Database\Seeders\BakeSupplyDemo;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\BakeSupplies\Models\BakeSupply;
use App\Modules\BakeSupplies\Support\Outlets;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M67.04 The pages of the round as people use them, in Bangla and on a phone. Added by hand (batch 40). */
class SupplyPagesTest extends TestCase
{
    use RefreshDatabase;
    use SupplySetup;

    /** @param array<string, mixed> $goods @return array<string, mixed> */
    private function stop(BakeOutlet $o, array $goods, string $day = '২০২৭-০১-১৪'): array
    {
        return ['form_key' => (string) Str::uuid(), 'outlet' => (string) $o->id, 'day' => $day, 'goods' => $goods];
    }

    public function test_the_morning_round_in_bangla(): void
    {
        [$r, $s] = [$this->goods['rasgulla'], $this->goods['sandesh']];
        $page = $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee('Tea Stall')->assertSee('goods['.$r.'][give]', false)->assertSee(__('bake_supplies.first_time'));
        // Only what this shop usually takes has its own fields.
        $this->assertStringNotContainsString('goods['.$s.'][give]', (string) $page->getContent());
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$r => ['give' => '৪০', 'back' => '']], '২০২৭-০১-১৩') + ['more' => [['item' => $s, 'give' => '১.৫']]])->assertSessionHasNoErrors();
        $this->assertSame(72000 + 90000, $this->stallOwes());
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee('গতবার ৪০');
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$r => ['give' => '৩০', 'back' => '৪১']]))->assertSessionHasErrors('goods.'.$r.'.back');
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee('value="৪১"', false)->assertSee('ফেরত আনার মতো আছে ৪০');
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$r => ['give' => '৩০', 'back' => '৬', 'waste' => '1']]))->assertSessionHasNoErrors()->assertRedirect(route('panel.bake_supplies.index', ['day' => '2027-01-14']));
        // The next one on the round stands there by itself.
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee('value="'.$this->branch->id.'"', false)->assertSee('নষ্ট ৬')->assertSee(__('bake_supplies.not_yet'));
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->branch, [$r => ['give' => '১০']]))->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertSee(__('bake_supplies.all_done'));

        foreach (['2027-01-15' => 'day', '2027-01-01' => 'day', 'x' => 'day'] as $day => $field) {
            $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$r => ['give' => '1']], $day))->assertSessionHasErrors($field);
        }
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$r => ['give' => ['1']], 'x' => ['give' => 'abc']]))->assertSessionHasErrors();
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, []))->assertSessionHasErrors('goods');

        $supply = BakeSupply::query()->where('bake_outlet_id', $this->stall->id)->whereDate('day', '2027-01-14')->sole();
        $this->clean($this->get(route('panel.bake_supplies.show', $supply)))->assertSee('৳৪৩২');
        $this->post(route('panel.bake_supplies.undo', $supply), ['word' => 'ভু'])->assertSessionHasErrors('word');
        $this->post(route('panel.bake_supplies.undo', $supply), ['word' => 'ভুল দোকান'])->assertSessionHasNoErrors();
        $this->assertSame(162000, $this->stallOwes());
        $this->clean($this->get(route('panel.bake_supplies.show', $supply)))->assertSee('ভুল দোকান')->assertDontSee(route('panel.bake_supplies.undo', $supply));
    }

    public function test_an_outlet_is_added_with_its_goods_and_prices(): void
    {
        $this->clean($this->get(route('panel.bake_outlets.create')))->assertDontSee('শ্রমিক');
        $this->post(route('panel.bake_outlets.store'), ['kind' => 'shop'])->assertSessionHasErrors('party_id');
        $this->post(route('panel.bake_outlets.store'), ['kind' => 'shop', 'party_name' => 'রহিমের দোকান', 'party_mobile' => '০১৭১২৩৪৫৬৭৯', 'credit_days' => '৭', 'sort' => '৩'])->assertSessionHasNoErrors();
        $o = Outlets::query($this->business)->orderByDesc('sort')->with('party')->first();
        $this->assertSame(['রহিমের দোকান', '+8801712345679', 7], [$o->label(), $o->party->mobile, $o->party->credit_days]);
        $this->clean($this->get(route('panel.bake_outlets.goods', $o)))->assertSee('৳২০');
        [$r, $s] = [$this->goods['rasgulla'], $this->goods['sandesh']];
        $this->post(route('panel.bake_outlets.goods.store', $o), ['from_on' => '২০২৭-০১-১৪', 'goods' => [$r => ['usual' => '1', 'price' => '১৯.৫০'], $s => ['usual' => '0', 'price' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([$r => ['usual' => true, 'price' => 1950, 'from' => '2027-01-14']], Outlets::terms($this->business, [(string) $o->id], '2027-01-14')[(string) $o->id]);
        $this->assertSame([], Outlets::terms($this->business, [(string) $o->id], '2027-01-13')[(string) $o->id]);
        $this->clean($this->get(route('panel.bake_outlets.edit', $o)));
        $this->put(route('panel.bake_outlets.update', $o), ['credit_days' => '১৫', 'note' => 'বাজারের মোড়'])->assertSessionHasNoErrors();
        $page = $this->clean($this->get(route('panel.bake_outlets.show', $o)))->assertSee('১৫ দিনে টাকা দেয়')->assertSee('বাজারের মোড়');
        $this->assertStringNotContainsString('1712345679', (string) $page->getContent());
        $this->post(route('panel.bake_outlets.state', $o), ['open' => 0]);
        $this->assertFalse($o->fresh()->isOpen());
        $this->delete(route('panel.bake_outlets.destroy', $o))->assertRedirect(route('panel.bake_outlets.index'));
        $this->post(route('panel.bake_outlets.store'), ['kind' => 'own', 'store_name' => 'নতুন আউটলেট'])->assertSessionHasNoErrors();
        $this->assertSame(3, Outlets::query($this->business)->count());
    }

    public function test_money_of_many_shops_at_once(): void
    {
        $two = Outlets::add($this->business, ['kind' => 'shop', 'party_name' => 'Second Stall', 'party_mobile' => '+8801811111112'], $this->by());
        $this->give($this->stall, ['rasgulla' => ['10']]); // 180
        $this->give($two, ['rasgulla' => ['10']]); // 200
        $this->clean($this->get(route('panel.bake_supplies.money')))->assertSee('৳১৮০')->assertSee('৳২০০');
        $data = fn (array $paid) => ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১৪', 'paid' => $paid];
        $this->post(route('panel.bake_supplies.money.store'), $data([(string) $two->id => '']))->assertSessionHasErrors('paid');
        // One too many: nobody is written.
        $this->post(route('panel.bake_supplies.money.store'), $data([(string) $this->stall->id => '১০০', (string) $two->id => '২০১']))->assertSessionHasErrors('paid.'.$two->id);
        $this->assertSame(0, Voucher::query()->where('voucher_type', 'collection')->count());
        $this->post(route('panel.bake_supplies.money.store'), $form = $data([(string) $this->stall->id => '১০০', (string) $two->id => '২০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.bake_supplies.money.store'), $form)->assertSessionHas('success', __('bake_supplies.done.taken_before'));
        $this->assertSame([2, 8000, 0], [Voucher::query()->where('voucher_type', 'collection')->count(), $this->stallOwes(), $this->debt((string) $two->party_id)]);
        $this->clean($this->get(route('panel.bake_supplies.money')))->assertDontSee('Second Stall');
        $this->get(route('panel.bake_outlets.take', $this->stall))->assertRedirect(route('panel.collections.create', ['party' => $this->stall->party_id]));
    }

    public function test_who_only_records_sees_quantities_and_no_money(): void
    {
        $this->clockAt('2027-01-13 08:00');
        $supply = $this->give($this->stall, ['rasgulla' => ['40']]);
        $this->clockAt('2027-01-14 08:00');
        $this->stall->party->forceFill(['credit_limit_paisa' => 80000])->save();
        $this->only(['commerce.bakery.supply.record']);

        foreach ([route('panel.bake_supplies.index', ['day' => '2027-01-13']), route('panel.bake_supplies.index'), route('panel.bake_supplies.show', $supply)] as $url) {
            $html = (string) strstr((string) $this->clean($this->get($url))->assertSee('৪০')->getContent(), '<h1');
            $this->assertSame(0, preg_match('/৳|৭২০|1811111111|১৮১১১১১১১১/u', $html), $url);
        }
        // Over the limit: told without the sum he owes.
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$this->goods['rasgulla'] => ['give' => '10']]))->assertSessionHasErrors('override_reason');
        $this->assertSame(0, preg_match('/৳|[0-9০-৯]{3}/u', (string) session('errors')->first()));
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$this->goods['rasgulla'] => ['give' => '3']]))->assertSessionHasNoErrors();

        foreach (['panel.bake_outlets.index', 'panel.bake_supplies.report', 'panel.bake_supplies.money', 'panel.bake_outlets.create'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->get(route('panel.bake_outlets.show', $this->stall))->assertForbidden();
        $this->post(route('panel.bake_supplies.undo', $supply), ['word' => 'wrong shop'])->assertForbidden();
        // Who only looks writes nothing.
        $this->only(['commerce.bakery.supply.view']);
        $this->get(route('panel.bake_supplies.index'))->assertOk()->assertDontSee('name="form_key"', false);
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, []))->assertForbidden();
        $this->get(route('panel.bake_supplies.money'))->assertForbidden();
    }

    public function test_every_page_in_english_and_every_file(): void
    {
        $this->clockAt('2027-01-04 08:00');
        Outlets::setGoods($this->business, $this->stall, '2027-01-01', [$this->goods['rasgulla'] => ['usual' => true, 'price' => 1800]], $this->by());
        $this->give($this->stall, ['rasgulla' => ['40']]);
        $this->clockAt('2027-01-14 08:00');
        $supply = $this->give($this->stall, ['rasgulla' => ['20', '10']]);
        $this->give($this->branch, ['rasgulla' => ['20']]);

        foreach (['bake_supplies.index', 'bake_supplies.money', 'bake_supplies.report', 'bake_outlets.index', 'bake_outlets.create'] as $page) {
            $this->english(route('panel.'.$page));
        }
        foreach ([route('panel.bake_supplies.index', ['outlet' => $this->stall->id]), route('panel.bake_supplies.report', ['by' => 'good']), route('panel.bake_supplies.show', $supply), route('panel.bake_outlets.show', $this->stall), route('panel.bake_outlets.show', $this->branch), route('panel.bake_outlets.goods', $this->stall), route('panel.bake_outlets.edit', $this->stall)] as $url) {
            $this->english($url);
        }
        $this->get(route('panel.bake_outlets.show', $this->stall))->assertSee('Owed now: ৳900')->assertSee('16.7%');

        foreach ([route('panel.bake_outlets.index'), route('panel.bake_outlets.show', ['outlet' => $this->stall->id, 'period' => 'this_week']), route('panel.bake_supplies.report', ['by' => 'good']), route('panel.bake_supplies.report', ['by' => 'outlet'])] as $url) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                $this->get($url.(str_contains($url, '?') ? '&' : '?').'export='.$format)->assertOk();
            }
        }
    }

    public function test_another_business_sees_nothing_of_it(): void
    {
        $supply = $this->give($this->stall, ['rasgulla' => ['10']]);
        [, $theirs] = $this->owner('bakery');
        $this->bakeryOn($theirs);
        $this->get(route('panel.bake_supplies.show', $supply))->assertNotFound();
        $this->get(route('panel.bake_outlets.show', $this->stall))->assertNotFound();
        $this->post(route('panel.bake_supplies.undo', $supply), ['word' => 'wrong shop'])->assertNotFound();
        $this->post(route('panel.bake_supplies.store'), $this->stop($this->stall, [$this->goods['rasgulla'] => ['give' => '1']]))->assertNotFound();
        $this->post(route('panel.bake_supplies.money.store'), ['form_key' => (string) Str::uuid(), 'day' => '2027-01-14', 'paid' => [(string) $this->stall->id => '1']])->assertSessionHasErrors('paid');
        $this->clean($this->get(route('panel.bake_supplies.index')))->assertDontSee('Tea Stall');
    }

    public function test_the_demos_run_twice_and_the_data_goes_with_the_owner(): void
    {
        Outlets::remove($this->business, $this->stall);
        Outlets::remove($this->business, $this->branch);

        foreach ([1, 2] as $run) {
            BakeOrderDemo::fill($this->business, $this->by());
            BakeSupplyDemo::fill($this->business, $this->by());
        }

        $this->assertSame([3, 3, 4], [BakeOrders::query($this->business)->count(), Outlets::query($this->business)->count(), BakeSupply::query()->count()]);
        $this->assertSame(0, Party::query()->where('name', 'like', '%নমুনা%')->whereNotNull('mobile')->count());
        $this->assertBooksHoldTheStock();

        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([], array_diff(['bake_orders', 'bake_outlets', 'bake_outlet_prices', 'bake_supplies', 'bake_supply_papers'], $sets->keys()->all()));
        $this->assertContains('place', $sets['bake_orders']['drop']);
        $this->business->forceFill(['status' => 'closed'])->save();
        Outlets::forget($this->by());
        $this->assertSame([0, 0], [DB::table('bake_outlets')->whereNotNull('note')->count(), DB::table('bake_supplies')->whereNotNull('note')->count()]);
    }
}
