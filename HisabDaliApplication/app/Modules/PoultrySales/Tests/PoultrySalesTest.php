<?php

namespace App\Modules\PoultrySales\Tests;

use App\Models\Voucher;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Parties\Models\Party;
use App\Modules\PoultryEggs\Support\EggStore;
use App\Modules\PoultryEggs\Tests\PoultrySetup;
use App\Modules\PoultrySales\Models\PoultrySale;
use App\Modules\PoultrySales\Support\FarmSales;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M57.04 Eggs, birds, litter and bags sold. Added by hand (batch 35). */
class PoultrySalesTest extends TestCase
{
    use PoultrySetup;
    use RefreshDatabase;

    private const DAY = '2026-12-22';

    public function test_counts_and_prices_as_a_farmer_says_them(): void
    {
        $eggs = fn (array $d) => FarmSales::amount($d + ['what' => 'eggs', 'count' => '12', 'count_unit' => 'tray', 'loose' => 7, 'rate_paisa' => 33000, 'price_by' => 'tray']);
        // 367 eggs: at ৳330 a tray, ৳45 a hali, ৳1,100 a hundred, ৳11 one, and ৳4,000 for all.
        $this->assertSame([403700, 412875, 403700, 403700, 400000], [$eggs([]), $eggs(['rate_paisa' => 4500, 'price_by' => 'hali']), $eggs(['rate_paisa' => 110000, 'price_by' => 'hundred']), $eggs(['rate_paisa' => 1100, 'price_by' => 'piece']), $eggs(['rate_paisa' => 400000, 'price_by' => 'all'])]);
        $this->assertSame([24, 8, 250], [FarmSales::pieces(['count' => '2', 'count_unit' => 'dozen']), FarmSales::pieces(['count' => '2', 'count_unit' => 'hali']), FarmSales::pieces(['count' => '2.5', 'count_unit' => 'hundred'])]);
        $birds = fn (array $d) => FarmSales::amount($d + ['what' => 'birds', 'heads' => 50, 'kg' => '95.5', 'cut_kg' => '1.5', 'rate_paisa' => 16500, 'price_by' => 'kg']);
        $this->assertSame([1551000, 1541000, 825000], [$birds([]), $birds(['cut_paisa' => 10000]), $birds(['price_by' => 'piece'])]);
        $this->assertSame('poultry_sales.errors.kg', $this->no(fn () => $birds(['kg' => null])));
        $this->assertSame('poultry_sales.errors.cut_kg', $this->no(fn () => $birds(['cut_kg' => '95.5'])));
        $this->assertSame('poultry_sales.errors.cut', $this->no(fn () => $birds(['cut_paisa' => 1551000])));
        $this->assertSame('poultry_sales.errors.count', $this->no(fn () => $eggs(['count' => null, 'loose' => 0])));
    }

    public function test_eggs_of_several_days_are_shared_over_the_flocks(): void
    {
        $a = $this->flock('layer', 300);
        $b = $this->flock('sonali', 200, ['name' => '৩ নং শেড', 'title' => 'সোনালি']);
        $this->eggs($a, '2026-12-20', 100);
        $this->eggs($a, '2026-12-21', 100, 100);
        $this->eggs($b, '2026-12-21', 100);

        $this->sell(['what' => 'eggs', 'count' => '১০', 'count_unit' => 'tray', 'rate' => '৩৩০', 'price_by' => 'tray', 'pay' => 'part', 'paid' => '২,০০০', 'party_name' => 'ডিমের আড়ত', 'commission' => '৫০', 'transport' => '১০০'])->assertSessionHasNoErrors();
        $trade = LivestockTrade::query()->sole();
        $sale = PoultrySale::query()->sole();
        $this->assertSame([330000, 300, '2026-11-22', 125000], [$trade->total_paisa, (int) $trade->lines->first()->qty, $sale->shared_from->toDateString(), $trade->voucher->duePaisa()]);
        $money = UnitMoney::of($this->business, null, self::DAY);
        $this->assertSame([247500, 82500], [$money['b-'.$a->id]['produce'], $money['b-'.$b->id]['produce']]);
        $this->assertSame([-330000, 125000], [$this->balance('4986'), $this->balance('1100')]);
        $this->assertSame(100, EggStore::hand($this->business)['left']);
        $this->get(route('panel.poultry_sales.show', $trade))->assertOk()->assertSee('ডিম ৩০০টি (১০ ট্রে)')->assertSee('এক ট্রে ৳৩৩০.০০')->assertSee('৳২,৪৭৫.০০')->assertSee('ডিমের আড়ত এর কাছে এখন মোট পাওনা ৳১,২৫০.০০')->assertSee('৳১১.০০');
        $this->get(route('panel.poultry_sales.receipt', $trade))->assertOk()->assertSee('ডিমের আড়ত')->assertSee('৩৩০');
        $this->get(route('panel.poultry_sales.index'))->assertOk()->assertSee('কার কাছে কত পাওনা')->assertSee('৳১,২৫০.০০')->assertSee('বাকিতে');

        // The next sale is shared by what was picked up after this one.
        $this->eggs($b, self::DAY, 60);
        $this->sell(['what' => 'eggs', 'count' => '60', 'count_unit' => 'piece', 'rate' => '10', 'price_by' => 'piece'])->assertSessionHasNoErrors();
        $this->assertSame(60000 + 82500, UnitMoney::of($this->business, null, self::DAY)['b-'.$b->id]['produce']);
    }

    public function test_more_eggs_than_the_records_know_need_a_tick(): void
    {
        $layer = $this->flock('layer', 100);
        $this->eggs($layer, self::DAY, 50);
        $form = ['what' => 'eggs', 'loose' => '60', 'count_unit' => 'tray', 'rate' => '10', 'price_by' => 'piece', 'form_key' => (string) Str::uuid()];
        $this->sell($form)->assertSessionHasErrors('more_ok');
        $this->followingRedirects()->from(route('panel.poultry_sales.create', ['what' => 'eggs']))->post(route('panel.poultry_sales.store'), $form + ['done_on' => self::DAY, 'pay' => 'now', 'payment_account_id' => $this->account('1010')])->assertOk()->assertSee('name="more_ok"', false)->assertSee('হিসাবে হাতে আছে ৫০টি ডিম');
        $this->sell($form + ['more_ok' => '1'])->assertSessionHasNoErrors();
        // The same form twice is one sale.
        $this->sell($form + ['more_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([1, -10], [LivestockTrade::query()->count(), EggStore::hand($this->business)['left']]);
        $this->get(route('panel.poultry_eggs.index'))->assertOk()->assertSee('১০টি বেশি বের হয়েছে');
    }

    public function test_birds_by_the_kilo_with_something_taken_off_and_taking_it_back(): void
    {
        $broiler = $this->flock('broiler', 100);
        $form = ['what' => 'birds', 'of' => $broiler->id, 'heads' => '৪০', 'kg' => '৮০', 'cut_kg' => '২', 'cut' => '১০০', 'cut_note' => 'পথে একটা মারা গেছে', 'rate' => '১৬০', 'price_by' => 'kg', 'pay' => 'due', 'party_name' => 'পাইকার মনু'];
        $this->sell(['of' => ''] + $form)->assertSessionHasErrors('of');
        $this->sell(['party_name' => ''] + $form)->assertSessionHasErrors('party_id');
        $this->sell(['heads' => '101'] + $form)->assertSessionHasErrors('heads');
        $this->sell(['kg' => ''] + $form)->assertSessionHasErrors('kg');
        $this->assertSame([0, 0], [LivestockTrade::query()->count(), PoultrySale::query()->count()]);
        $this->sell($form)->assertSessionHasNoErrors();
        $trade = LivestockTrade::query()->sole();
        $this->assertSame([1238000, 80.0, 60], [$trade->total_paisa, $trade->lines->first()->qty, Heads::of($broiler)->alive]);
        $this->assertTrue(Party::query()->where('name', 'পাইকার মনু')->sole()->roles()->where('role_key', 'customer')->exists());
        $this->get(route('panel.poultry_sales.show', $trade))->assertOk()->assertSee('৪০টি, ৮০ কেজি')->assertSee('২ কেজি, ৳১০০.০০ (পথে একটা মারা গেছে)')->assertSee('গড় ওজন')->assertSee('মোট: ৳১২,৩৮০.০০');

        $this->post(route('panel.poultry_sales.undo', $trade), ['reason' => 'ভুল লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([100, 0, Voucher::REVERSED], [Heads::of($broiler)->alive, $this->balance('4985'), $trade->voucher->fresh()->status]);
        $this->get(route('panel.poultry_sales.show', $trade))->assertOk()->assertSee('ভুল লেখা হয়েছিল')->assertDontSee('/undo', false);
        $this->get(route('panel.poultry_sales.index'))->assertOk()->assertSee('এই সময়ে কোনো বিক্রি লেখা নেই')->assertDontSee('পাইকার মনু');

        // Reversed on the general page of vouchers: eggs and birds are right too.
        $this->eggs($layer = $this->flock('layer', 50), self::DAY, 40);
        $this->sell(['what' => 'eggs', 'of' => $layer->id, 'loose' => '40', 'count_unit' => 'tray', 'rate' => '400', 'price_by' => 'all'])->assertSessionHasNoErrors();
        $this->assertSame(0, EggStore::hand($this->business)['left']);
        Vouchers::reverse(LivestockTrade::query()->standing()->sole()->voucher, 'ভুল হয়েছিল', (string) $this->user->id);
        $this->assertSame(40, EggStore::hand($this->business)['left']);
    }

    public function test_litter_bags_and_other_things(): void
    {
        $broiler = $this->flock('broiler', 100);
        $this->sell(['what' => 'litter', 'of' => $broiler->id, 'count' => '20', 'count_unit' => 'bag', 'rate' => '60', 'price_by' => 'unit'])->assertSessionHasNoErrors();
        $this->sell(['what' => 'bags', 'count' => '30', 'count_unit' => 'piece', 'rate' => '15', 'price_by' => 'unit'])->assertSessionHasNoErrors();
        $this->sell(['what' => 'other', 'name' => 'পুরান খাঁচা', 'count' => '2', 'count_unit' => 'piece', 'rate' => '900', 'price_by' => 'all'])->assertSessionHasNoErrors();
        $this->sell(['what' => 'other', 'count' => '2', 'count_unit' => 'piece', 'rate' => '900', 'price_by' => 'all'])->assertSessionHasErrors('name');
        $this->sell(['what' => 'litter', 'count' => '2', 'count_unit' => 'tray', 'rate' => '900', 'price_by' => 'all'])->assertSessionHasErrors('count_unit');
        $money = UnitMoney::of($this->business, null, self::DAY);
        $this->assertSame([120000, 45000 + 90000], [$money['b-'.$broiler->id]['produce'], $money['']['produce']]);
        $this->get(route('panel.poultry_sales.index'))->assertOk()->assertSee('মুরগির বিষ্ঠা ২০ বস্তা')->assertSee('খালি বস্তা ৩০ টি')->assertSee('পুরান খাঁচা ২ টি')->assertSee('৩ বার');
    }

    public function test_the_days_after_a_medicine_stop_a_sale(): void
    {
        $broiler = $this->flock('broiler', 100);
        $this->record($broiler, 'treatment', ['done_on' => '2026-12-21', 'name' => 'নমুনা ঔষধ', 'wait' => ['meat' => 7]]);
        $this->get(route('panel.poultry_sales.create', ['what' => 'birds']))->assertOk()->assertSee('২৮-১২-২০২৬ পর্যন্ত')->assertSee('name="wait_ok"', false);
        $form = ['what' => 'birds', 'of' => $broiler->id, 'heads' => '4', 'kg' => '8', 'rate' => '160', 'price_by' => 'kg'];
        $this->sell($form)->assertSessionHasErrors('wait_ok');
        $this->sell($form + ['wait_ok' => '1'])->assertSessionHasErrors('wait_reason');
        $this->sell($form + ['wait_ok' => '1', 'wait_reason' => 'ক্রেতা জেনেই নিয়েছেন'])->assertSessionHasNoErrors();
        $this->get(route('panel.poultry_sales.show', LivestockTrade::query()->sole()))->assertOk()->assertSee('ক্রেতা জেনেই নিয়েছেন');
    }

    public function test_rights_other_farms_and_no_number_of_a_buyer_on_paper(): void
    {
        $layer = $this->flock('layer', 100);
        $this->eggs($layer, self::DAY, 90);
        $party = $this->party('রহিম স্টোর');
        $party->forceFill(['mobile' => '01712345678'])->save();
        $this->sell(['what' => 'eggs', 'loose' => '30', 'count_unit' => 'tray', 'rate' => '10', 'price_by' => 'piece', 'party_id' => $party->id, 'pay' => 'due'])->assertSessionHasNoErrors();
        $trade = LivestockTrade::query()->sole();
        $pages = [route('panel.poultry_sales.index'), route('panel.poultry_sales.show', $trade), route('panel.poultry_sales.receipt', $trade), route('panel.poultry_sales.create')];

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        }

        $farm = $this->business;
        $this->signInStaff($farm, 'data_entry');
        foreach ($pages as $url) {
            $this->get($url)->assertForbidden();
        }

        [$this->user, $this->business] = $this->owner('poultry');
        $this->livestockOn($this->business);
        $this->get(route('panel.poultry_sales.index'))->assertOk()->assertDontSee('রহিম স্টোর');
        $this->get(route('panel.poultry_sales.show', $trade))->assertNotFound();
        $this->get(route('panel.poultry_sales.receipt', $trade))->assertNotFound();
        $this->post(route('panel.poultry_sales.undo', $trade), ['reason' => 'অন্যের খামার'])->assertNotFound();
        $this->sell(['what' => 'birds', 'of' => $layer->id, 'heads' => '4', 'rate' => '1600', 'price_by' => 'all'])->assertNotFound();
        $this->sell(['what' => 'bags', 'count' => '4', 'count_unit' => 'piece', 'rate' => '16', 'price_by' => 'unit', 'party_id' => $party->id])->assertSessionHasErrors('party_id');
    }

    public function test_every_page_in_english(): void
    {
        $layer = $this->flock('layer', 100);
        $broiler = $this->flock('broiler', 100);
        $this->eggs($layer, self::DAY, 90);
        $this->record($broiler, 'treatment', ['done_on' => '2026-12-21', 'name' => 'x', 'wait' => ['meat' => 7]]);
        $this->sell(['what' => 'eggs', 'loose' => '30', 'count_unit' => 'tray', 'rate' => '10', 'price_by' => 'hali', 'party_name' => 'Buyer', 'pay' => 'due', 'commission' => '5', 'transport' => '7', 'cut' => '1'])->assertSessionHasNoErrors();
        $this->sell(['what' => 'litter', 'count' => '30', 'count_unit' => 'trip', 'rate' => '10', 'price_by' => 'unit'])->assertSessionHasNoErrors();
        $this->sell(['what' => 'birds', 'of' => $layer->id, 'heads' => '4', 'kg' => '8', 'rate' => '160', 'price_by' => 'kg'])->assertSessionHasNoErrors();
        $urls = [route('panel.poultry_sales.index'), ...array_map(fn (string $w) => route('panel.poultry_sales.create', ['what' => $w]), FarmSales::WHATS)];

        foreach (LivestockTrade::query()->get() as $trade) {
            $urls[] = route('panel.poultry_sales.show', $trade);
        }

        $this->english($urls);
    }

    /** @param array<string, mixed> $data */
    private function sell(array $data): TestResponse
    {
        return $this->from(route('panel.poultry_sales.create', ['what' => $data['what']]))->post(route('panel.poultry_sales.store'), $data + ['form_key' => (string) Str::uuid(), 'done_on' => '২০২৬-১২-২২', 'pay' => 'now', 'payment_account_id' => $this->account('1010')]);
    }
}
