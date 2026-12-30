<?php

namespace App\Modules\DishUses\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DishUses\Support\CutSetting;
use App\Modules\DishUses\Support\Uses;
use App\Modules\DishUses\Support\WaitList;
use App\Modules\RestMenu\Controllers\MenuRefuses;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M82.03 "স্টকে নেই, তবু বিক্রি হয়েছে": raw material that waits, dishes sold without a recipe, and the switch. Asks for recipe.view, since it names what is in the food. Added by hand (batch 46). */
class DishUseController extends Controller
{
    use MenuRefuses;

    public function index(): View
    {
        $b = CurrentBusiness::get();

        return view('dish_uses::dish_uses.index', ['on' => CutSetting::on($b), 'waits' => WaitList::materials($b), 'without' => WaitList::withoutRecipe($b), 'mayPress' => Access::allowsAny(['service.restaurant.recipe.manage', 'service.restaurant.market.record']), 'mayManage' => Access::allows('service.restaurant.recipe.manage')]);
    }

    /** "এখন কাটুন", for one material or for all. */
    public function cut(Request $request): RedirectResponse
    {
        $item = $request->validate(['item_id' => ['nullable', 'uuid']])['item_id'] ?? null;

        return $this->doing(function () use ($request, $item) {
            $r = Uses::cut(CurrentBusiness::get(), $item, (string) $request->user()->getKey());

            return redirect()->route('panel.dish_uses.index')->with($r['done'] > 0 ? 'success' : 'error', __(match (true) {
                $r['done'] === 0 => 'dish_uses.cut.none', $r['waiting'] > 0 => 'dish_uses.cut.some', default => 'dish_uses.cut.all',
            }, ['n' => Display::number($r['waiting'])]));
        });
    }

    public function leave(Request $request): RedirectResponse
    {
        $data = $request->validate(['item_id' => ['required', 'uuid']]);
        Uses::leave(CurrentBusiness::get(), $data['item_id']);

        return redirect()->route('panel.dish_uses.index')->with('success', __('dish_uses.left'));
    }

    public function setting(Request $request): RedirectResponse
    {
        $data = $request->validate(['cut' => ['required', 'boolean']]);
        CutSetting::set(CurrentBusiness::get(), (bool) $data['cut']);

        return redirect()->route('panel.dish_uses.index')->with('success', __($data['cut'] ? 'dish_uses.setting.is_on' : 'dish_uses.setting.is_off'));
    }
}
