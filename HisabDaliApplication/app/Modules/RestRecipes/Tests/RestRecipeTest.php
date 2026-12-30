<?php

namespace App\Modules\RestRecipes\Tests;

use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Items\Models\Item;
use App\Modules\RestMenu\Models\RestDishSize;
use App\Modules\RestMenu\Support\Menu;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\RestMenu\Tests\MenuSetup;
use App\Modules\RestRecipes\Support\DishRecipes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M82.03 Recipes of dishes: one for all sizes, cost and what is left, versions after a sale, who may see them. Added by hand (batch 46). */
class RestRecipeTest extends TestCase
{
    use MenuSetup, RefreshDatabase;

    /** @param array<string, array{0: string, 1: string}> $lines @return list<array<string, string>> */
    private function lines(array $lines): array
    {
        $unit = DB::table('units')->pluck('id', 'key');

        return array_map(fn (string $k, array $l) => ['item_id' => $this->goods[$k], 'qty' => $l[0], 'unit_id' => $unit[$l[1]]], array_keys($lines), $lines);
    }

    public function test_one_recipe_for_all_sizes_with_cost_and_what_is_left(): void
    {
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.rest_recipes.edit', $this->dish['kacchi'])))->assertSee('Rice')->assertDontSee('Cola');
        $this->put(route('panel.rest_recipes.update', $this->dish['kacchi']), ['yield_qty' => '১০', 'lines' => [...$this->lines(['rice' => ['২', 'kg'], 'meat' => ['১৫০০', 'gram']]), ['item_id' => '', 'qty' => '']]])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.rest_recipes.show', $this->dish['kacchi'])))->assertSee('এগুলোর কেনা দাম এখনো জানা নেই');
        $this->stock('rice', 10, 800);
        $this->stock('meat', 3, 2400);

        // 2 kg at 80 and 1.5 kg at 800 for ten: 136 taka a plate, 68 for a half.
        $f = DishRecipes::figures($this->business, DishRecipes::dish($this->business, (string) $this->dish['kacchi']->id));
        $this->assertSame([['cost' => 13600, 'price' => 20000, 'left' => 6400, 'percent' => '32.0'], ['cost' => 6800, 'price' => 11000, 'left' => 4200, 'percent' => '38.2']], array_values($f['sizes']));
        $this->assertSame([20, 'Meat'], [$f['most'], $f['first']->name]);
        $this->assertSame([$this->goods['kacchi'] => 13600, $this->goods['kacchi_half'] => 6800, $this->goods['dal'] => null], DishRecipes::costs($this->business, [$this->goods['kacchi'], $this->goods['kacchi_half'], $this->goods['dal']]));
        $this->clean($this->get(route('panel.rest_recipes.show', $this->dish['kacchi'])))->assertSee('১৩৬')->assertSee('২০ প্লেট হবে');
        $this->clean($this->get(route('panel.rest_recipes.index', ['sort' => 'cost'])))->assertSeeInOrder(['Kacchi', 'Dal']);
        $this->clean($this->get(route('panel.rest_recipes.index', ['sort' => 'left'])));

        // A full size that is put away, or one that comes later, takes the recipe nowhere.
        RestDishSize::query()->withoutGlobalScopes()->where('item_id', $this->goods['kacchi'])->update(['in_use' => false]);
        $this->assertSame(6800, DishRecipes::costs($this->business, [$this->goods['kacchi_half']])[$this->goods['kacchi_half']]);
    }

    public function test_what_cannot_stand_in_a_recipe(): void
    {
        $this->asMember($this->user, $this->business);
        $put = fn (string $dish, array $lines) => $this->put(route('panel.rest_recipes.update', $this->dish[$dish]), ['yield_qty' => '1', 'lines' => $lines]);
        $put('kacchi', [])->assertSessionHasErrors('lines');
        $put('kacchi', $this->lines(['rice' => ['1', 'kg'], 'cola' => ['1', 'piece']]))->assertSessionHasErrors('lines.1.item_id');
        $put('kacchi', $this->lines(['dal' => ['1', 'plate']]))->assertSessionHasErrors('lines.0.item_id');
        $put('kacchi', $this->lines(['rice' => ['1', 'litre']]))->assertSessionHasErrors('lines.0.unit_id');
        // Bought and sold as it is: no recipe.
        $this->get(route('panel.rest_recipes.edit', $this->dish['cola']))->assertNotFound();

        $this->post(route('panel.rest_recipes.material', $this->dish['dal']), ['raw_name' => 'মসুর ডাল', 'raw_unit' => 'kg'])->assertSessionHasNoErrors();
        $this->assertTrue(Item::query()->withoutGlobalScopes()->where('name', 'মসুর ডাল')->firstOrFail()->track_stock);
        $this->post(route('panel.rest_recipes.material', $this->dish['dal']), ['raw_name' => 'মসুর ডাল', 'raw_unit' => 'kg'])->assertSessionHasErrors('raw_name');
        $this->post(route('panel.rest_recipes.material', $this->dish['dal']), ['raw_name' => 'x', 'raw_unit' => 'ton'])->assertSessionHasErrorsIn('raw', 'raw_unit');

        [, $other] = $this->owner('restaurant');
        $this->kitchenOn($other);
        $this->get(route('panel.rest_recipes.show', $this->dish['kacchi']))->assertNotFound();
        $this->put(route('panel.rest_recipes.update', $this->dish['kacchi']), ['yield_qty' => '1', 'lines' => $this->lines(['rice' => ['1', 'kg']])])->assertNotFound();
    }

    public function test_a_change_after_a_sale_keeps_the_old_one_and_its_words_stay_secret(): void
    {
        $this->stock('rice', 10, 800);
        $first = $this->recipe('kacchi', '1', ['rice' => ['200', 'gram']]);
        $this->assertTrue($this->recipe('kacchi', '1', ['rice' => ['210', 'gram']])->is($first));
        $this->clockAt('2027-01-20 12:05');
        $this->sell(['kacchi_half' => 1]);
        $second = $this->recipe('kacchi', '1', ['rice' => ['220', 'gram']]);
        $this->assertSame([2, BakeRecipe::OLD], [$second->version, $first->refresh()->state]);
        $this->asMember($this->user, $this->business);
        $this->clean($this->get(route('panel.rest_recipes.show', $this->dish['kacchi'])))->assertSee('২১০ গ্রাম');
        $this->post(route('panel.rest_recipes.stop', $this->dish['kacchi']))->assertSessionHasNoErrors();
        $this->assertNull(Recipes::current($this->business, $this->goods['kacchi']));

        $audit = DB::table('audit_logs')->where('event', 'like', 'service.restaurant.recipe.%')->get();
        $this->assertSame([], $audit->filter(fn ($a) => str_contains($a->summary.$a->meta.$a->changes, 'Rice') || str_contains($a->summary.$a->meta, '220'))->all());
        $this->assertSame(4, $audit->count());

        $this->only(['service.restaurant.menu.view', 'service.restaurant.menu.manage', 'service.restaurant.order.record', 'service.restaurant.market.record']);
        $this->get(route('panel.rest_recipes.index'))->assertForbidden();
        $this->get(route('panel.rest_recipes.show', $this->dish['kacchi']))->assertForbidden();
        $this->get(route('panel.dish_uses.index'))->assertForbidden();
        $this->only(['service.restaurant.recipe.view']);
        $this->clean($this->get(route('panel.rest_recipes.show', $this->dish['kacchi'])));
        $this->get(route('panel.rest_recipes.edit', $this->dish['kacchi']))->assertForbidden();
        $this->post(route('panel.dish_uses.cut'))->assertForbidden();
        $this->post(route('panel.dish_uses.setting'), ['cut' => 0])->assertForbidden();
    }

    public function test_the_list_of_many_recipes_asks_the_database_few_questions(): void
    {
        MenuBook::addMany($this->business, ['section_new' => 'Long', 'kind' => 'cooked', 'unit' => 'plate', 'half_share' => '0.5'], array_map(fn (int $i) => ['name' => 'Dish '.$i, 'full' => '100', 'half' => '60', 'why' => null], range(1, 30)), null);
        $this->stock('rice', 10, 800);

        foreach (Menu::sizes($this->business)->filter(fn ($s) => $s->size === 'full' && str_starts_with($s->dish->name, 'Dish')) as $s) {
            $this->goods['x'] = (string) $s->item_id;
            $this->recipe('x', '1', ['rice' => ['100', 'gram'], 'salt' => ['5', 'gram']]);
        }

        $this->asMember($this->user, $this->business);
        $this->get(route('panel.rest_recipes.index'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('panel.rest_recipes.index'))->assertOk();
        // The menu at the side looks up the modules by itself.
        $this->assertLessThan(45, collect(DB::getQueryLog())->reject(fn (array $q) => str_contains($q['query'], 'from "business_modules"'))->count());
        DB::disableQueryLog();
    }
}
