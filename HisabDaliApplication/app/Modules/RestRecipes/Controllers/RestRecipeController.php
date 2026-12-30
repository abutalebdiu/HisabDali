<?php

namespace App\Modules\RestRecipes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BakeRecipes\Models\BakeRecipe;
use App\Modules\BakeRecipes\Support\Recipes;
use App\Modules\Items\Models\Item;
use App\Modules\RestMenu\Controllers\MenuRefuses;
use App\Modules\RestMenu\Support\MenuSettings;
use App\Modules\RestRecipes\Requests\RestRecipeRequest;
use App\Modules\RestRecipes\Support\DishRecipes;
use App\Modules\RestRecipes\Support\RestHouse;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M82.03 Recipes of a restaurant, by dish: the list with cost and what is
 * left, one dish with its sizes, writing. Written by hand (batch 46): the
 * tables and their generated pages are those of the bakery (M67.01), the
 * engine is BakeRecipes\Support\Recipes. Every route asks for recipe.view.
 */
class RestRecipeController extends Controller
{
    use MenuRefuses;

    public function index(Request $request): View
    {
        $b = CurrentBusiness::get();
        $dishes = DishRecipes::dishes($b);
        $factors = Recipes::factors($b, array_filter(array_column($dishes, 'recipe')));
        $rows = collect($dishes)->map(function (array $d) use ($b, $factors) {
            $f = DishRecipes::figures($b, $d, $factors);

            return $d + ['f' => $f, 'one' => $f['sizes'][(string) $d['anchor']->item_id] ?? null];
        });
        $sort = in_array($request->query('sort'), ['cost', 'left'], true) ? $request->query('sort') : 'menu';
        // Dearest first; least left first. What has no figure stands at the end.
        $sort === 'cost' && $rows = $rows->sortBy(fn (array $r) => ($r['one']['cost'] ?? null) === null ? PHP_INT_MAX : -$r['one']['cost']);
        $sort === 'left' && $rows = $rows->sortBy(fn (array $r) => ($r['one']['percent'] ?? null) === null ? PHP_INT_MAX : (float) $r['one']['percent']);

        return view('rest_recipes::rest_recipes.index', ['rows' => $rows->values(), 'sort' => $sort, 'mayManage' => $this->mayManage()]);
    }

    public function show(string $restDish): View
    {
        $b = CurrentBusiness::get();
        $d = $this->dish($restDish);

        return view('rest_recipes::rest_recipes.show', $d + [
            'f' => DishRecipes::figures($b, $d), 'mayManage' => $this->mayManage(),
            'versions' => Recipes::versions($b, (string) $d['anchor']->item_id)->load(['lines.item', 'lines.unit'])->reject(fn (BakeRecipe $r) => $r->isUsed())->values(),
        ]);
    }

    public function edit(string $restDish): View
    {
        $b = CurrentBusiness::get();
        $d = $this->dish($restDish);
        $items = DishRecipes::materialQuery($b)->limit(1000)->get();
        // What stands in the recipe is offered even when it left the list.
        $options = $items->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => $i->name])->all() + ($d['recipe']?->lines->mapWithKeys(fn ($l) => [(string) $l->item_id => (string) $l->item->name])->all() ?? []);

        return view('rest_recipes::rest_recipes.edit', $d + [
            'materials' => $options, 'units' => Recipes::units($b, $items), 'mayAdd' => Access::allows('core.inventory.item.create'),
            'rows' => min((int) MenuSettings::get('recipe_max'), max((int) MenuSettings::get('recipe_rows'), ($d['recipe']?->lines->count() ?? 0) + 4)),
        ]);
    }

    public function update(RestRecipeRequest $request, string $restDish): RedirectResponse
    {
        return $this->doing(function () use ($request, $restDish) {
            $d = $this->dish($restDish);
            Recipes::save(CurrentBusiness::get(), ['item_id' => (string) $d['anchor']->item_id] + $request->validated(), (string) $request->user()->getKey(), new RestHouse);

            return redirect()->route('panel.rest_recipes.show', $d['dish'])->with('success', __('rest_recipes.saved'));
        });
    }

    public function stop(string $restDish): RedirectResponse
    {
        $d = $this->dish($restDish);
        $d['recipe'] === null || Recipes::stop($d['recipe'], new RestHouse);

        return redirect()->route('panel.rest_recipes.show', $d['dish'])->with('success', __('rest_recipes.stopped'));
    }

    /** A raw material that is not on the list yet: only name and unit. */
    public function material(Request $request, string $restDish): RedirectResponse
    {
        $d = $this->dish($restDish);
        $data = $request->validateWithBag('raw', ['raw_name' => ['required', ...FieldRules::shortText(100)], 'raw_unit' => ['required', ...FieldRules::oneOf((array) MenuSettings::get('raw_units'))]], [], ['raw_name' => __('rest_recipes.fields.raw_name'), 'raw_unit' => __('rest_recipes.fields.raw_unit')]);

        return $this->doing(function () use ($d, $data) {
            $item = DishRecipes::addMaterial(CurrentBusiness::get(), trim((string) \App\Support\BanglaInput::text($data['raw_name'])), $data['raw_unit']);

            return redirect()->route('panel.rest_recipes.edit', $d['dish'])->with('success', __('rest_recipes.raw_added', ['name' => $item->name]));
        });
    }

    /** @return array<string, mixed> */
    private function dish(string $id): array
    {
        return DishRecipes::dish(CurrentBusiness::get(), $id) ?? abort(404);
    }

    private function mayManage(): bool
    {
        return Access::allows('service.restaurant.recipe.manage');
    }
}
