<?php

namespace App\Modules\RestMenu\Tests;

use App\Modules\DishUses\Support\WaitList;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Pos\Support\PosForms;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\RestMenu\Support\MenuBook;
use App\Modules\Stock\Models\StockLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M82.01, M82.03 Every link and button of the menu, the recipes and the raw material, odd things typed, and the counter beside them. Added by hand (batch 46). */
class MenuPagesTest extends TestCase
{
    use MenuSetup, PageWalk, RefreshDatabase;

    /** @return list<string> */
    private function filled(): array
    {
        $this->stock('rice', 1, 80);
        $this->recipe('kacchi', '1', ['rice' => ['200', 'gram'], 'meat' => ['100', 'gram']]);
        $this->sell(['kacchi' => 1, 'dal' => 1]);
        $this->clockAt('2027-01-20 12:10');
        $this->recipe('kacchi', '2', ['rice' => ['450', 'gram'], 'meat' => ['200', 'gram']]);
        MenuBook::out($this->dish['dal'], true);
        $this->asMember($this->user, $this->business);

        return [route('panel.rest_menu.index'), route('panel.rest_recipes.index'), route('panel.dish_uses.index')];
    }

    public function test_every_link_and_button_in_both_languages(): void
    {
        $starts = $this->filled();

        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages($starts, '#^/panel/(rest_menu|rest_recipes|dish_uses)#', $locale, ['Kacchi (হাফ)', 'হাফ', 'Kacchi', 'Dal', 'Cola', 'Rice', 'Meat', 'Salt', 'Biryani', 'Curry', 'Drinks', $this->business->name, $this->user->name]);
            $this->assertSame([], $walk['faults']);
            $this->assertGreaterThan(12, $walk['pages']);
        }
    }

    public function test_odd_things_typed_end_in_plain_words(): void
    {
        $starts = $this->filled();
        $this->assertSame([], $this->sendOddForms([...$starts, route('panel.rest_menu.create'), route('panel.rest_menu.edit', $this->dish['kacchi']), route('panel.rest_menu.paste'), route('panel.rest_menu.take_form'), route('panel.rest_menu.prices'), route('panel.rest_menu.sections'), route('panel.rest_recipes.edit', $this->dish['dal']), route('panel.rest_recipes.show', $this->dish['kacchi'])]));
    }

    public function test_the_counter_shows_what_is_finished_and_takes_from_its_own_store(): void
    {
        $this->filled();
        $outlet = PosOutlets::forUser($this->business, (string) $this->user->id)->first();
        $names = array_column(PosForms::items($this->business, $outlet), 'name');
        $this->assertContains('Dal (আজ শেষ)', $names);
        $this->assertContains('Kacchi', $names);

        // A second counter with a store of its own: rice of the main store is not its to take.
        $this->assertSame(['Meat'], WaitList::materials($this->business)->map(fn ($r) => $r->item->name)->all());
        $store = (new StockLocation)->forceFill(['business_id' => $this->business->id, 'name' => 'Second', 'status' => 'active']);
        $store->save();
        $outlet->forceFill(['stock_location_id' => $store->id])->save();
        $before = $this->held('rice')[0];
        $this->sell(['kacchi' => 1]);
        $this->assertSame([$before, ['Meat', 'Rice']], [$this->held('rice')[0], WaitList::materials($this->business)->map(fn ($r) => $r->item->name)->all()]);
    }
}
