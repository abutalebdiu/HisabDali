<?php

namespace App\Modules\FurnitureGoods\Tests;

use App\Modules\FurnitureGoods\Models\FurnitureTally;
use App\Modules\FurnitureGoods\Support\WoodMeasure;
use App\Modules\Stock\Support\Num;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M71.02 Measured wood: the rule of S1, feet and inches as people write them, the paper, and the way to the purchase. Added by hand (batch 42). */
class WoodMeasureTest extends TestCase
{
    use FurnitureSetup, RefreshDatabase;

    public function test_feet_and_inches_as_people_write_them(): void
    {
        foreach (['৮ ফুট ৬ ইঞ্চি' => 102000, '8.5' => 102000, '৮.৫' => 102000, "8' 6\"" => 102000, "8'6" => 102000, '8 ft 6 in' => 102000, '৮ফুট' => 96000, '6 1/2 ইঞ্চি' => 6500, '8 1/2 ফুট' => 102000, '6"' => 6000] as $typed => $milli) {
            $this->assertSame($milli, WoodMeasure::milliInch((string) $typed, 'ft'), (string) $typed);
        }

        foreach (['৬ ১/২' => 6500, '1.25' => 1250, '3/4' => 750, '১ ইঞ্চি' => 1000, '1½' => 1500, '1 ফুট' => 12000] as $typed => $milli) {
            $this->assertSame($milli, WoodMeasure::milliInch((string) $typed, 'in'), (string) $typed);
        }

        foreach (['', '0', '-3', 'আট', '8..5', '1/0', '8 6 4', "'", ['8'], null] as $typed) {
            $this->assertNull(WoodMeasure::milliInch($typed, 'ft'));
        }
    }

    public function test_cubic_feet_to_the_last_thousandth_half_up(): void
    {
        // 10 ft × 48 in × 48 in ÷ 2304 = 10; 10 ft × 12 in × 1 in ÷ 144 = 0.8333…
        $this->assertSame(10000, WoodMeasure::log(120000, 48000));
        $this->assertSame(833, WoodMeasure::plank(120000, 12000, 1000));
        $this->assertSame(10000, WoodMeasure::plank(120000, 12000, 1000, 12));
        // 0.0005 is rounded up, a little less is not: 1.728 cubic inches times one half.
        $this->assertSame(1, WoodMeasure::plank(864, 1000, 1000));
        $this->assertSame(0, WoodMeasure::plank(863, 1000, 1000));

        // Beside numbers that are too large for one multiplication.
        foreach ([[1200000, 500000, 1, 10850694], [1199999, 499999, 5000, 54253209998], [777777, 123457, 4321, 1852708443]] as [$l, $g, $n, $exact]) {
            $this->assertSame($exact, WoodMeasure::log($l, $g, $n));
        }
    }

    public function test_a_paper_is_reckoned_kept_and_printed(): void
    {
        $this->asMember($this->user, $this->business);
        $key = (string) Str::uuid();
        $form = ['form_key' => $key, 'kind' => 'log', 'day' => '২০২৭-০১-১৪', 'item_id' => $this->goods['log'], 'from_words' => 'Sawmill of Karim', 'rows' => [['length' => '10 ft', 'girth' => '৪৮', 'pieces' => '২'], ['length' => '', 'girth' => ''], ['length' => '8 ft 6 in', 'girth' => '40.5', 'pieces' => '']]];
        $page = $this->followingRedirects()->post(route('panel.furniture_goods.measure.store'), $form + ['look' => '1']);
        // 2 × 10 = 20; 8.5 × 40.5² ÷ 2304 = 6.0512… = 6.051.
        $this->clean($page)->assertSee('২৬.০৫১')->assertSee('৬.০৫১');
        $this->assertSame(0, FurnitureTally::query()->withoutGlobalScope('business')->count());

        $this->post(route('panel.furniture_goods.measure.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.furniture_goods.measure.store'), $form)->assertSessionHasNoErrors();
        $tally = FurnitureTally::query()->withoutGlobalScope('business')->sole();
        $this->assertSame(['26.051', 3, 2, 'Sawmill of Karim'], [(string) $tally->total_cft, $tally->pieces, count($tally->rows), $tally->from_words]);
        $this->assertSame(0, DB::table('stock_movements')->where('business_id', $this->business->id)->count());

        $buy = route('panel.purchases.create', ['item' => $this->goods['log'], 'qty' => '26.051']);
        $this->clean($this->get(route('panel.furniture_goods.tally', $tally)))->assertSee($buy)->assertSee('৮২৬৪৯৬');
        $this->get($buy)->assertOk()->assertSee('value="২৬.০৫১"', false);
        $this->get(route('panel.furniture_goods.tally.print', $tally))->assertOk()->assertSee('২৬.০৫১')->assertSee('Sawmill of Karim');

        foreach ([route('panel.furniture_goods.measure'), route('panel.furniture_goods.measure', ['kind' => 'plank']), route('panel.furniture_goods.tally', $tally), route('panel.furniture_goods.tally.print', $tally)] as $url) {
            $this->english($url);
        }

        $this->delete(route('panel.furniture_goods.tally.destroy', $tally))->assertSessionHas('success');
        $this->assertSame(0, FurnitureTally::query()->withoutGlobalScope('business')->count());
    }

    public function test_planks_of_several_pieces_and_what_is_refused(): void
    {
        $this->asMember($this->user, $this->business);
        $url = route('panel.furniture_goods.measure.store');
        $form = fn (array $rows, array $more = []) => $more + ['form_key' => (string) Str::uuid(), 'kind' => 'plank', 'day' => '2027-01-14', 'rows' => $rows];
        $ok = ['length' => '8', 'width' => '9', 'thick' => '১ ১/২', 'pieces' => '10'];
        $this->post($url, $form([$ok]))->assertSessionHasNoErrors();
        $this->assertSame(7500, Num::parse((string) FurnitureTally::query()->withoutGlobalScope('business')->sole()->total_cft, 3)); // 8 × 9 × 1.5 × 10 ÷ 144

        $this->post($url, $form([['length' => 'আট', 'width' => '9', 'thick' => '1']]))->assertSessionHasErrors('rows.0.length');
        $this->post($url, $form([2 => ['length' => '8', 'width' => '9']]))->assertSessionHasErrors('rows.2.thick');
        $this->post($url, $form([['pieces' => '1.5'] + $ok]))->assertSessionHasErrors('rows.0.pieces');
        $this->post($url, $form([['length' => ['8']] + $ok]))->assertSessionHasErrors('rows.0.length');
        $this->post($url, $form([[]]))->assertSessionHasErrors('rows');
        $this->post($url, $form([$ok], ['item_id' => $this->goods['log']]))->assertSessionHasErrors('item_id');
        $this->post($url, $form([$ok], ['from_words' => 'করিম ০১৭১১০০০০০১']))->assertSessionHasErrors('from_words');
        $this->post($url, $form([$ok], ['day' => '2027-01-15']))->assertSessionHasErrors('day');
        $this->assertSame(1, FurnitureTally::query()->withoutGlobalScope('business')->count());
    }

    public function test_the_paper_of_another_business_and_who_may_only_look(): void
    {
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.furniture_goods.measure.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'log', 'day' => '2027-01-14', 'rows' => [['length' => '10', 'girth' => '48']]]);
        $tally = FurnitureTally::query()->withoutGlobalScope('business')->sole();

        $this->only(['commerce.furniture.make.view']);
        $this->clean($this->get(route('panel.furniture_goods.measure')))->assertSee(route('panel.furniture_goods.tally', $tally))->assertDontSee('name="rows[0][length]"', false);
        $this->post(route('panel.furniture_goods.measure.store'), [])->assertForbidden();
        $this->delete(route('panel.furniture_goods.tally.destroy', $tally))->assertForbidden();
        $this->clean($this->get(route('panel.furniture_goods.tally', $tally)))->assertDontSee(route('panel.purchases.create'));

        [$other, $shop] = $this->owner('furniture');
        $this->furnitureOn($shop);
        $this->asMember($other, $shop);
        $this->get(route('panel.furniture_goods.tally', $tally))->assertNotFound();
        $this->get(route('panel.furniture_goods.tally.print', $tally))->assertNotFound();
        $this->delete(route('panel.furniture_goods.tally.destroy', $tally))->assertNotFound();
    }
}
