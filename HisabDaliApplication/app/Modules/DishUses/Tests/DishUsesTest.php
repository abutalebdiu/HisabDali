<?php

namespace App\Modules\DishUses\Tests;

use App\Models\Voucher;
use App\Modules\DishUses\Models\RestUse;
use App\Modules\DishUses\Models\RestUseLine;
use App\Modules\DishUses\Support\CutSetting;
use App\Modules\DishUses\Support\Uses;
use App\Modules\DishUses\Support\WaitList;
use App\Modules\DishUses\Support\Wasted;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestMenu\Tests\MenuSetup;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M82.03 Food sold takes its raw material out of the stock, waits for what is not there and gives it back with the sale. Added by hand (batch 46). */
class DishUsesTest extends TestCase
{
    use MenuSetup, RefreshDatabase;

    private function uses(): \Illuminate\Support\Collection
    {
        return Voucher::query()->withoutGlobalScopes()->where('voucher_type', 'dish_use')->orderBy('created_at')->orderBy('id')->get();
    }

    public function test_a_sale_takes_its_material_in_one_voucher_and_gives_it_back(): void
    {
        $this->stock('rice', 10, 800);
        $this->stock('meat', 3, 2400);
        $this->recipe('kacchi', '10', ['rice' => ['2', 'kg'], 'meat' => ['1500', 'gram']]);
        $this->recipe('dal', '1', ['rice' => ['50', 'gram']]);
        $sale = $this->sell(['kacchi' => 2, 'kacchi_half' => 1, 'dal' => 1]);

        // Two and a half plates: 500 g rice and 375 g meat, and 50 g rice for the dal.
        $this->assertSame([[9450, 75600], [2625, 210000]], [$this->held('rice'), $this->held('meat')]);
        $use = $this->uses();
        $this->assertSame([1, 34400, '2027-01-20', (string) $sale->id], [$use->count(), $this->net('5945'), $use[0]->voucher_date->toDateString(), $use[0]->meta['sale_voucher_id']]);
        $this->assertSame([(string) $sale->id => 34400], Wasted::cost($this->business, [(string) $sale->id]));
        $this->assertBooksHoldTheStock();
        // What it cost stands in no audit line.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'service.restaurant.dish.use.created')->get()->filter(fn ($a) => str_contains($a->meta.$a->summary, '344'))->count());

        try {
            Vouchers::reverse($use[0], 'written by mistake', (string) $this->user->id);
            $this->fail('the material went without its sale');
        } catch (VoucherException $e) {
            $this->assertSame(__('dish_uses.errors.from_sale'), $e->getMessage());
        }

        Vouchers::reverse($sale, 'written by mistake', (string) $this->user->id);
        $this->assertSame([[10000, 80000], [3000, 240000], 0], [$this->held('rice'), $this->held('meat'), $this->net('5945')]);
        $this->assertSame([[], 'undone'], [Wasted::cost($this->business, [(string) $sale->id]), RestUse::query()->withoutGlobalScopes()->value('state')]);
        $this->assertBooksHoldTheStock();
    }

    public function test_what_the_stock_does_not_have_waits_and_never_goes_below_zero(): void
    {
        // Also where the business lets its own sales go below zero.
        $this->business->forceFill(['settings' => ['allow_negative_stock' => true] + (array) $this->business->settings])->save();
        $this->stock('rice', 1, 80);
        $this->recipe('kacchi', '1', ['rice' => ['400', 'gram'], 'meat' => ['100', 'gram']]);
        $one = $this->sell(['kacchi' => 2]);
        $two = $this->sell(['kacchi' => 1]);
        $this->assertSame([200, 0], [$this->held('rice')[0], $this->held('meat')[0]]);
        $this->assertSame(['Meat', 'Rice'], WaitList::materials($this->business)->map(fn ($r) => $r->item->name)->all());
        $this->assertSame([['0.300', 2], ['0.400', 1]], WaitList::materials($this->business)->map(fn ($r) => [$r->qty, $r->sales])->all());

        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.dish_uses.index')))->assertSee('Meat')->assertSee('স্টকে যথেষ্ট ছিল না');
        $this->post(route('panel.dish_uses.cut'))->assertSessionHas('error');
        $this->stock('meat', 1, 800);
        $this->post(route('panel.dish_uses.cut'), ['item_id' => $this->goods['meat']])->assertSessionHas('success');
        $this->assertSame([700, 24000 + 6400], [$this->held('meat')[0], $this->net('5945')]);
        $this->assertBooksHoldTheStock();

        // The first sale is taken back with both of its vouchers; the second had one part waiting, that is gone with it.
        Vouchers::reverse($one, 'written by mistake', (string) $this->user->id);
        $this->assertSame([[1000, 8000], 900], [$this->held('rice'), $this->held('meat')[0]]);
        $this->assertSame(['Rice'], WaitList::materials($this->business)->map(fn ($r) => $r->item->name)->all());
        $this->post(route('panel.dish_uses.cut'))->assertSessionHas('success');
        $this->assertSame(600, $this->held('rice')[0]);
        Vouchers::reverse($two, 'written by mistake', (string) $this->user->id);
        $this->assertSame([[1000, 8000], [1000, 80000], 0, 0], [$this->held('rice'), $this->held('meat'), $this->net('5945'), WaitList::count($this->business)]);
        $this->assertBooksHoldTheStock();
    }

    public function test_a_sale_that_is_put_right_and_a_day_that_is_closed_since(): void
    {
        $this->stock('rice', 10, 800);
        $this->recipe('dal', '1', ['rice' => ['50', 'gram'], 'salt' => ['5', 'gram']]);
        $sale = $this->sell(['dal' => 4]);
        $line = $sale->lines->firstWhere('item_id', $this->goods['dal']);
        $new = Vouchers::correct($sale, 'three, not four', ['voucher_date' => '2027-01-20', 'party_id' => $sale->party_id, 'meta' => $sale->meta], [
            ['line_kind' => 'item', 'item_id' => $this->goods['dal'], 'qty' => '3', 'unit_id' => (string) $line->unit_id, 'factor' => '1', 'qty_base' => '3', 'rate_paisa' => 3000, 'amount_paisa' => 9000, 'meta' => $line->meta],
            ['line_kind' => 'payment', 'account_id' => (string) $sale->lines->firstWhere('line_kind', 'payment')->account_id, 'amount_paisa' => 9000],
        ], (string) $this->user->id);
        $this->assertSame([9850, 1200, 1], [$this->held('rice')[0], $this->net('5945'), WaitList::materials($this->business)[0]->sales]);
        $this->assertSame([(string) $new->id => 1200], Wasted::cost($this->business, [(string) $sale->id, (string) $new->id]));

        // The salt comes when the books of that day are closed: it goes out today.
        $this->clockAt('2027-02-03 12:00');
        DB::table('businesses')->where('id', $this->business->id)->update(['lock_date' => '2027-01-31']);
        $this->business->refresh();
        $this->stock('salt', 1, 40, '2027-02-02');
        $this->assertSame(['done' => 1, 'waiting' => 0], Uses::cut($this->business, null, (string) $this->user->id));
        $this->assertSame(['2027-02-03', 985], [$this->uses()->last()->voucher_date->toDateString(), $this->held('salt')[0]]);
        $this->assertBooksHoldTheStock();
    }

    public function test_leaving_out_and_the_switch(): void
    {
        $this->recipe('dal', '1', ['salt' => ['5', 'gram']]);
        $this->sell(['dal' => 3]);
        $this->asMember($this->user, $this->business);
        $this->post(route('panel.dish_uses.leave'), ['item_id' => $this->goods['salt']])->assertSessionHasNoErrors();
        $this->assertSame([0, 'off'], [WaitList::count($this->business), RestUseLine::query()->withoutGlobalScopes()->value('state')]);
        $this->post(route('panel.dish_uses.setting'), ['cut' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(CutSetting::on($this->business->refresh()));
        $this->clean($this->get(route('panel.dish_uses.index')))->assertSee('এখন বন্ধ আছে');
        $this->stock('salt', 1, 40);
        $this->sell(['dal' => 1]);
        $this->assertNull(Wasted::write($this->business, [$this->goods['dal'] => 2], '2027-01-20', 'spoilt', (string) $this->user->id, null));
        $this->assertSame([1000, 1], [$this->held('salt')[0], RestUse::query()->withoutGlobalScopes()->count()]);
        $this->post(route('panel.dish_uses.setting'), ['cut' => 1]);
        $this->sell(['dal' => 1]);
        $this->assertSame(995, $this->held('salt')[0]);
    }

    public function test_a_pinch_adds_up_over_many_bills(): void
    {
        $this->stock('salt', 1, 40);
        $this->recipe('dal', '10', ['salt' => ['4', 'gram']]);
        $sales = array_map(fn () => $this->sell(['dal' => 1]), range(1, 10));
        $this->assertSame([996, 4], [$this->held('salt')[0], $this->uses()->count()]);

        foreach (array_slice($sales, 0, 9) as $s) {
            Vouchers::reverse($s, 'written by mistake', (string) $this->user->id);
        }

        // One of ten stands: 0.4 gram, and the next nine make it four again.
        array_map(fn () => $this->sell(['dal' => 1]), range(1, 9));
        $this->assertSame(996, $this->held('salt')[0]);
        $this->assertBooksHoldTheStock();
    }

    public function test_a_unit_that_is_gone_stops_no_bill(): void
    {
        $this->stock('rice', 10, 800);
        $recipe = $this->recipe('dal', '1', ['rice' => ['50', 'gram']]);
        $piece = DB::table('units')->where('key', 'piece')->value('id');
        DB::table('bake_recipe_lines')->where('recipe_id', $recipe->id)->update(['unit_id' => $piece]);
        $sale = $this->sell(['dal' => 2]);
        $this->assertSame(['recipe', 10000], [RestUseLine::query()->withoutGlobalScopes()->value('why'), $this->held('rice')[0]]);
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.dish_uses.index')))->assertSee('একটা একক বদলে গেছে');
        $this->clean($this->get(route('panel.rest_recipes.show', $this->dish['dal'])))->assertSee('হিসাব করা যাচ্ছে না');
        $this->clean($this->get(route('panel.rest_recipes.index')));
        $this->post(route('panel.dish_uses.cut'))->assertSessionHas('error');
        DB::table('bake_recipe_lines')->where('recipe_id', $recipe->id)->update(['unit_id' => DB::table('units')->where('key', 'gram')->value('id')]);
        $this->post(route('panel.dish_uses.cut'))->assertSessionHas('success');
        $this->assertSame([9900, 0], [$this->held('rice')[0], WaitList::count($this->business)]);
        Vouchers::reverse($sale, 'written by mistake', (string) $this->user->id);
        $this->assertSame([10000, 80000], $this->held('rice'));
    }

    public function test_food_thrown_away(): void
    {
        $this->stock('rice', 10, 800);
        $this->recipe('kacchi', '1', ['rice' => ['200', 'gram'], 'meat' => ['100', 'gram']]);
        $key = (string) Str::uuid();
        $u = (string) $this->user->id;
        $v = Wasted::write($this->business, [$this->goods['kacchi_half'] => '2', $this->goods['cola'] => 1], '2027-01-19', 'left over', $u, $key);
        $this->assertSame([9800, 1600, 0], [$this->held('rice')[0], $this->net('5230'), $this->net('5945')]);
        $this->assertTrue($v->is(Wasted::write($this->business, [$this->goods['kacchi_half'] => '2'], '2027-01-19', 'left over', $u, $key)));
        $this->assertNull(Wasted::write($this->business, [$this->goods['dal'] => 1], '2027-01-19', 'left over', $u, null));
        $this->assertSame(1, WaitList::count($this->business));

        // Taken back on the page of vouchers: what waited goes too.
        Vouchers::reverse($v, 'written by mistake', $u);
        $this->assertSame([[10000, 80000], 0, 0], [$this->held('rice'), $this->net('5230'), WaitList::count($this->business)]);

        $key = (string) Str::uuid();
        Wasted::write($this->business, [$this->goods['kacchi'] => 1], '2027-01-20', 'fell', $u, $key);
        Wasted::undo($this->business, $key, 'wrong', $u);
        Wasted::undo($this->business, $key, 'wrong', $u);
        $this->assertSame([[10000, 80000], 0], [$this->held('rice'), WaitList::count($this->business)]);
        $this->assertBooksHoldTheStock();
    }

    public function test_a_dish_without_a_recipe_is_counted_and_a_return_gives_no_material_back(): void
    {
        $this->stock('rice', 10, 800);
        $this->recipe('dal', '1', ['rice' => ['50', 'gram']]);
        $this->sell(['kacchi' => 2, 'kacchi_half' => 1]);
        $this->assertSame([], $this->uses()->all());
        $this->assertSame([['Kacchi', 3000]], WaitList::withoutRecipe($this->business)->map(fn ($r) => [$r['size']->dish->name, $r['plates']])->all());

        $sale = $this->sell(['dal' => 2]);
        $line = $sale->lines->firstWhere('item_id', $this->goods['dal']);
        $cash = (string) PosOutlets::forUser($this->business, (string) $this->user->id)->first()->payment_account_id;
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2027-01-20', 'return_reason' => 'it was cold', 'lines' => [(string) $line->id => ['qty' => '1']], 'refunds' => [['account_id' => $cash, 'amount' => '30']]], (string) $this->user->id);
        $this->assertSame(9900, $this->held('rice')[0]);
    }

    public function test_a_long_bill_is_quick_and_a_line_more_costs_no_look_up_more(): void
    {
        $this->stock('rice', 100, 8000);
        $this->stock('meat', 100, 80000);
        $this->stock('salt', 100, 4000);
        MenuBook::addMany($this->business, ['section_new' => 'Long', 'kind' => 'cooked', 'unit' => 'plate'], array_map(fn (int $i) => ['name' => 'Dish '.$i, 'full' => '100', 'half' => null, 'why' => null], range(1, 20)), null);
        $plates = [];

        foreach (Menu::sizes($this->business)->filter(fn ($s) => str_starts_with($s->dish->name, 'Dish')) as $i => $s) {
            $this->goods['d'.$i] = (string) $s->item_id;
            $this->recipe('d'.$i, '1', ['rice' => ['100', 'gram'], 'meat' => ['50', 'gram'], 'salt' => ['2', 'gram']]);
            $plates['d'.$i] = 1;
        }

        $sale = $this->sell($plates);
        $this->assertSame([98000, 99000, 99960, 1], [$this->held('rice')[0], $this->held('meat')[0], $this->held('salt')[0], $this->uses()->count()]);
        Vouchers::reverse($sale, 'written by mistake', (string) $this->user->id);

        // Its own part alone, for a bill of one dish and of twenty.
        $of = function (array $plates): array {
            $sale = $this->sell($plates);
            $use = RestUse::query()->withoutGlobalScopes()->where('sale_voucher_id', $sale->id)->firstOrFail();
            DB::table('rest_uses')->where('id', $use->id)->update(['sale_voucher_id' => null]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $from = hrtime(true);
            Uses::sold($this->business, $sale->load('lines'));
            $ms = (hrtime(true) - $from) / 1e6;
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$n, $ms];
        };
        // The first look at a size or a unit is not counted.
        $of(array_slice($plates, 0, 1, true));
        [$few] = $of(array_slice($plates, 0, 1, true));
        [$many, $ms] = $of($plates);
        $this->assertSame($few, $many);
        $this->assertLessThan(1000, $ms);
    }
}
