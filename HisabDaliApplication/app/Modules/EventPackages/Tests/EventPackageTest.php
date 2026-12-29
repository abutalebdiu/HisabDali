<?php

namespace App\Modules\EventPackages\Tests;

use App\Modules\EventHalls\Support\Halls;
use App\Modules\EventHalls\Support\Shifts;
use App\Modules\EventHalls\Tests\HallSetup;
use App\Modules\EventPackages\Database\Seeders\EventPackageDemo;
use App\Modules\EventPackages\Models\EventPackage;
use App\Modules\EventPackages\Support\Packages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M68.02 Menus and decorations: price by guest or fixed, what is in them, copy, sheet. Added by hand (batch 40) in place of the generated CRUD tests. */
class EventPackageTest extends TestCase
{
    use HallSetup;
    use RefreshDatabase;

    /** @param array<string, mixed> $data */
    private function package(array $data = []): EventPackage
    {
        return Packages::save($this->business, null, $data + ['kind' => 'menu', 'name' => 'Kacchi', 'price_by' => 'per_guest', 'price_paisa' => 45000, 'least_guests' => 100, 'note' => null, 'is_active' => true, 'items' => ['Biryani', 'Borhani']], $this->by());
    }

    public function test_a_menu_is_written_with_bangla_digits_and_what_is_in_it(): void
    {
        $this->clean($this->get(route('panel.event_packages.index')))->assertSee(__('event_packages.none'));
        $this->clean($this->get(route('panel.event_packages.create', ['kind' => 'decor'])));
        $this->post(route('panel.event_packages.store'), ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'per_guest', 'price' => '৪৫০.৫০', 'least_guests' => '১০০', 'items' => "কাচ্চি বিরিয়ানি\n\n বোরহানি ", 'is_active' => '1'])->assertSessionHasNoErrors();
        $p = Packages::options($this->business)->sole();
        $this->assertSame([45050, 100, ['কাচ্চি বিরিয়ানি', 'বোরহানি']], [$p->price_paisa, $p->least_guests, $p->items->pluck('words')->all()]);

        $this->clean($this->get(route('panel.event_packages.show', [$p, 'guests' => '৮০'])))->assertSee('৪৫,০৫০');
        $this->post(route('panel.event_packages.store'), ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'fixed', 'price' => '10'])->assertSessionHasErrors('name');
        $this->post(route('panel.event_packages.store'), ['kind' => 'cake', 'name' => '', 'price_by' => 'x', 'price' => '0'])->assertSessionHasErrors(['kind', 'name', 'price_by', 'price']);
        $this->post(route('panel.event_packages.store'), ['kind' => 'menu', 'name' => 'লম্বা', 'price_by' => 'fixed', 'price' => '10', 'items' => implode("\n", range(1, 41))])->assertSessionHasErrors('items');

        // One price: no least number of guests is kept; not offered any more, still found.
        $this->clean($this->get(route('panel.event_packages.edit', $p)))->assertSee('বোরহানি');
        $this->put(route('panel.event_packages.update', $p), ['kind' => 'menu', 'name' => 'কাচ্চি মেনু', 'price_by' => 'fixed', 'price' => '9000', 'least_guests' => '50', 'items' => 'বোরহানি'])->assertSessionHasNoErrors();
        $p = Packages::find($this->business, (string) $p->id);
        $this->assertSame([900000, null, false, ['বোরহানি']], [$p->price_paisa, $p->least_guests, $p->is_active, $p->items->pluck('words')->all()]);
        $this->assertCount(0, Packages::options($this->business));
        $this->get(route('panel.event_packages.index', ['all' => 1]))->assertOk()->assertSee('কাচ্চি মেনু');
    }

    public function test_a_list_where_words_belong_is_refused(): void
    {
        $this->from(route('panel.event_packages.create'))->post(route('panel.event_packages.store'), ['kind' => 'menu', 'name' => 'Kacchi', 'price_by' => 'fixed', 'price' => '5', 'items' => ['a', 'b']])->assertRedirect(route('panel.event_packages.create'))->assertSessionHasErrors('items');
        $this->assertSame(0, EventPackage::query()->count());
    }

    public function test_the_price_for_so_many_guests(): void
    {
        $menu = $this->package();
        $this->assertSame(['unit' => 'per_guest', 'qty' => 250, 'rate' => 45000, 'paisa' => 11250000], Packages::price($menu, 250));
        $this->assertSame(['unit' => 'per_guest', 'qty' => 100, 'rate' => 45000, 'paisa' => 4500000], Packages::price($menu, 60));
        $this->assertSame(['unit' => 'fixed', 'qty' => 1, 'rate' => 1500000, 'paisa' => 1500000], Packages::price($this->package(['name' => 'Stage', 'kind' => 'decor', 'price_by' => 'fixed', 'price_paisa' => 1500000]), 250));
    }

    public function test_a_copy_and_a_sheet_with_and_without_prices(): void
    {
        $menu = $this->package();
        $this->post(route('panel.event_packages.copy', $menu))->assertRedirect();
        $this->post(route('panel.event_packages.copy', $menu))->assertRedirect();
        $this->assertEqualsCanonicalizing(['Kacchi', 'Kacchi (কপি)', 'Kacchi (কপি ২)'], EventPackage::query()->pluck('name')->all());
        $this->assertSame(['Biryani', 'Borhani'], EventPackage::query()->where('name', 'Kacchi (কপি)')->sole()->items->pluck('words')->all());

        $this->clean($this->get(route('panel.event_packages.sheet', ['package' => $menu->id])))->assertSee('৪৫০')->assertSee('Borhani');
        $this->clean($this->get(route('panel.event_packages.sheet', ['package' => $menu->id, 'prices' => 0])))->assertDontSee('৪৫০')->assertSee('Borhani');
        $this->clean($this->get(route('panel.event_packages.sheet', ['kind' => 'decor'])))->assertSee(__('event_packages.sheet.none'));
        $this->get(route('panel.event_packages.sheet', ['package' => 'x']))->assertNotFound();
    }

    public function test_keys_and_another_business(): void
    {
        $mine = $this->package();
        $theirs = (new EventPackage)->forceFill(['business_id' => $this->otherBusiness()->id, 'name' => 'Somebody else', 'price_paisa' => 100]);
        $theirs->save();
        $this->get(route('panel.event_packages.show', $theirs))->assertNotFound();
        $this->get(route('panel.event_packages.sheet', ['package' => $theirs->id]))->assertNotFound();
        $this->get(route('panel.event_packages.index', ['all' => 1]))->assertDontSee('Somebody else');

        $this->only(['service.events.package.view']);
        $this->get(route('panel.event_packages.show', $mine))->assertOk();
        $this->get(route('panel.event_packages.edit', $mine))->assertForbidden();
        $this->post(route('panel.event_packages.copy', $mine))->assertForbidden();
        $this->only(['service.events.booking.view']);
        $this->get(route('panel.event_packages.index'))->assertForbidden();
    }

    public function test_the_demo_runs_twice(): void
    {
        EventPackageDemo::fill($this->business, $this->by());
        EventPackageDemo::fill($this->business, $this->by());
        $this->assertCount(2, Halls::all($this->business));
        $this->assertCount(3, Shifts::all($this->business));
        $this->assertSame(['menu' => 3, 'decor' => 2], Packages::options($this->business)->countBy('kind')->all());
    }

    public function test_every_page_in_english(): void
    {
        $p = $this->package();

        foreach ([route('panel.event_packages.index'), route('panel.event_packages.create'), route('panel.event_packages.edit', $p), route('panel.event_packages.show', [$p, 'guests' => 5]), route('panel.event_packages.sheet')] as $url) {
            $this->english($url);
        }
    }
}
