<?php

namespace App\Modules\LaundryPrices\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Items\Models\Item;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundryPrices\Database\Seeders\LaundryDemoSeeder;
use App\Modules\LaundryPrices\Models\LaundryGarment;
use App\Modules\LaundryPrices\Models\LaundryPrice;
use App\Modules\LaundryPrices\Models\LaundryWork;
use App\Modules\LaundryPrices\Support\Catalog;
use App\Modules\LaundryPrices\Support\LaundryException;
use App\Modules\LaundryPrices\Support\LaundryItems;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\LaundryPrices\Support\Prices;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M43.02 Clothes, kinds of work, prices, the express charge and rules. Added by hand (batch 27). */
class LaundryPriceTest extends TestCase
{
    use LaundrySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
    }

    public function test_a_price_is_for_a_garment_and_a_work_or_for_a_kilo(): void
    {
        [$shirt, $saree, $wash, $kilo] = [(string) $this->shirt->getKey(), (string) $this->saree->getKey(), (string) $this->washIron->getKey(), (string) $this->kiloWash->getKey()];
        $this->assertSame(3000, Prices::of($this->laundry, $shirt, $wash));
        $this->assertNull(Prices::of($this->laundry, $saree, $wash));
        $this->assertNull(Prices::of($this->laundry, null, $wash));
        $this->assertSame([8000, 8000], [Prices::of($this->laundry, null, $kilo), Prices::of($this->laundry, $shirt, $kilo)]);

        // Emptied and written again: one row stays one row.
        $this->assertSame(1, Prices::save($this->laundry, [$wash => [$shirt => null]]));
        $this->assertNull(Prices::of($this->laundry, $shirt, $wash));
        $this->assertSame(1, Prices::save($this->laundry, [$wash => [$shirt => 3500], $kilo => [$shirt => 100]]));
        $this->assertSame(0, Prices::save($this->laundry, [$wash => [$shirt => 3500]]));
        $this->assertSame(3, LaundryPrice::query()->count());
    }

    public function test_the_page_of_prices_takes_bangla_digits_and_leaves_the_rest(): void
    {
        $wash = (string) $this->washIron->getKey();
        $this->get(route('panel.laundry_prices.index'))->assertOk()->assertSee('শার্ট')->assertSee('value="৩০"', false)->assertSee('prices['.$this->kiloWash->getKey().'][kg]', false);
        $this->put(route('panel.laundry_prices.save'), ['prices' => [$wash => [(string) $this->shirt->getKey() => '৩৫.৫০', (string) $this->saree->getKey() => ''], (string) $this->kiloWash->getKey() => ['kg' => '৯০']]])
            ->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_prices.index'));
        $this->assertSame([3550, 9000, 15000], [Prices::of($this->laundry, (string) $this->shirt->getKey(), $wash), Prices::of($this->laundry, null, (string) $this->kiloWash->getKey()), Prices::of($this->laundry, (string) $this->saree->getKey(), (string) $this->dryWash->getKey())]);
        $this->put(route('panel.laundry_prices.save'), ['prices' => [$wash => [(string) $this->shirt->getKey() => '-5']]])->assertSessionHasErrors();
        $this->put(route('panel.laundry_prices.save'), ['prices' => [$wash => [(string) $this->shirt->getKey() => 'দশ']]])->assertSessionHasErrors();
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'service.laundry.price.updated')->where('summary', 'like', '%2%')->count());
    }

    public function test_the_garment_and_work_of_another_laundry_cannot_get_a_price(): void
    {
        $other = $this->signInOwner('laundry')['business'];
        $this->put(route('panel.laundry_prices.save'), ['prices' => [(string) $this->washIron->getKey() => [(string) $this->shirt->getKey() => '1']]])->assertRedirect();
        $this->assertSame(0, LaundryPrice::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->count());
        $this->get(route('panel.laundry_garments.edit', $this->shirt))->assertNotFound();
        $this->post(route('panel.laundry_works.off', $this->washIron))->assertNotFound();
        $this->assertSame(3000, Prices::of($this->laundry, (string) $this->shirt->getKey(), (string) $this->washIron->getKey()));
    }

    public function test_the_highest_fitting_express_charge(): void
    {
        $this->assertNull(Prices::express($this->laundry, 10000, 2));
        $this->put(route('panel.laundry_prices.settings.save'), ['express' => [['hours' => '২৪', 'type' => 'percent', 'value' => '৫০'], ['hours' => '৬', 'type' => 'amount', 'value' => '১০০'], ['hours' => '', 'type' => 'percent', 'value' => '']], 'closed_days' => ['5'], 'ready_hour' => '19:00', 'terms' => "এক\r\nদুই", 'photo_months' => '৬'])
            ->assertSessionHasNoErrors();
        $this->laundry->refresh();
        $this->assertSame([[5], '19:00', "এক\nদুই", 6], array_values(array_intersect_key(LaundrySettings::of($this->laundry), array_flip(['closed_days', 'ready_hour', 'terms', 'photo_months']))));
        $this->assertSame([10000, '৬ ঘণ্টার মধ্যে'], array_values(array_diff_key(Prices::express($this->laundry, 10000, 6), ['rule_id' => 0])));
        $this->assertSame(5000, Prices::express($this->laundry, 10000, 7)['paisa']);
        // Half of a big order is more than ৳100.
        $this->assertSame(50000, Prices::express($this->laundry, 100000, 6)['paisa']);
        $this->assertNull(Prices::express($this->laundry, 10000, 25));
        $this->get(route('panel.laundry_prices.settings'))->assertOk()->assertSee('নমুনা দেখুন, আইনজীবীকে দেখিয়ে নিন');
        $this->put(route('panel.laundry_prices.settings.save'), ['express' => [['hours' => '6', 'value' => '10'], ['hours' => '6', 'value' => '20']], 'ready_hour' => '19:00', 'photo_months' => '3'])->assertSessionHasErrors('express.1.hours');
        $this->put(route('panel.laundry_prices.settings.save'), ['express' => [['hours' => '6', 'value' => '']], 'ready_hour' => '19:00', 'photo_months' => '3'])->assertSessionHasErrors('express.0.value');
        $this->put(route('panel.laundry_prices.settings.save'), ['closed_days' => ['0', '1', '2', '3', '4', '5', '6'], 'ready_hour' => '19:00', 'photo_months' => '3'])->assertSessionHasErrors('closed_days');
    }

    public function test_names_from_the_samples_come_without_a_price_and_only_once(): void
    {
        $this->get(route('panel.laundry_prices.samples'))->assertOk()->assertSee('পাঞ্জাবি')->assertDontSee('৳');
        $this->post(route('panel.laundry_prices.samples.take'), ['garments' => ['shirt', 'suit', 'nothing'], 'works' => ['wash_iron', 'iron']])->assertRedirect(route('panel.laundry_prices.index'));
        // Shirt and wash and iron were there by name.
        $this->assertSame([4, 4], [LaundryGarment::query()->count(), LaundryWork::query()->count()]);
        $this->assertSame(2, LaundryGarment::query()->where('key', 'suit')->sole()->pieces);
        $this->assertSame(3, LaundryPrice::query()->count());
        $this->post(route('panel.laundry_prices.samples.take'), ['garments' => ['suit']]);
        $this->assertSame(4, LaundryGarment::query()->count());
        $this->post(route('panel.laundry_prices.samples.take'), [])->assertSessionHasErrors('samples');
    }

    public function test_clothes_are_added_changed_and_taken_out_of_use(): void
    {
        $this->get(route('panel.laundry_garments.create'))->assertOk();
        $this->post(route('panel.laundry_garments.store'), ['name_bn' => 'কোট প্যান্ট', 'name_en' => 'Suit', 'pieces' => '২', 'sort' => ''])->assertSessionHasNoErrors()->assertRedirect(route('panel.laundry_garments.index'));
        $row = LaundryGarment::query()->where('name_bn', 'কোট প্যান্ট')->sole();
        $this->assertSame(2, $row->pieces);
        $this->post(route('panel.laundry_garments.store'), ['name_bn' => ' কোট  প্যান্ট ', 'pieces' => '1'])->assertSessionHasErrors('name_bn');
        $this->post(route('panel.laundry_garments.store'), [])->assertSessionHasErrors(['name_bn', 'pieces']);
        $this->post(route('panel.laundry_garments.store'), ['name_bn' => 'লেপ', 'pieces' => '50'])->assertSessionHasErrors('pieces');
        $this->get(route('panel.laundry_garments.index'))->assertOk();
        $this->get(route('panel.laundry_garments.edit', $row))->assertOk()->assertSee('কোট প্যান্ট');
        $this->put(route('panel.laundry_garments.update', $row), ['name_bn' => 'স্যুট', 'pieces' => '3', 'sort' => '9'])->assertSessionHasNoErrors();
        $this->assertSame(['স্যুট', 3, 9], [$row->refresh()->name_bn, $row->pieces, $row->sort]);
        $this->post(route('panel.laundry_garments.off', $row))->assertRedirect();
        $this->assertFalse($row->refresh()->active);
        $this->get(route('panel.laundry_works.index'))->assertOk();
        $this->get(route('panel.laundry_garments.index'))->assertOk()->assertDontSee('স্যুট');
        $this->get(route('panel.laundry_garments.index', ['show' => 'off']))->assertOk()->assertSee('স্যুট');
        $this->post(route('panel.laundry_garments.store'), ['name_bn' => 'স্যুট', 'pieces' => '2'])->assertSessionHasNoErrors();
        $this->post(route('panel.laundry_garments.on', $row))->assertSessionHas('error');
    }

    public function test_a_kind_of_work_brings_its_item_and_keeps_its_unit(): void
    {
        $this->get(route('panel.laundry_works.create'))->assertOk();
        $this->post(route('panel.laundry_works.store'), ['name_bn' => 'রং করা', 'unit' => 'piece', 'days' => '৫'])->assertSessionHasNoErrors();
        $row = LaundryWork::query()->where('name_bn', 'রং করা')->sole();
        $this->assertSame(['service', 'রং করা', 'piece', 5], [$row->item->item_type, $row->item->name, $row->item->baseUnit->key, $row->days]);
        $this->assertSame('kg', $this->kiloWash->item->baseUnit->key);
        $this->put(route('panel.laundry_works.update', $row), ['name_bn' => 'রং ও ধোয়া', 'unit' => 'kg', 'days' => '6'])->assertSessionHasNoErrors();
        $this->assertSame(['রং ও ধোয়া', 'piece', 'রং ও ধোয়া'], [$row->refresh()->name_bn, $row->unit, $row->item()->first()->name]);
        $this->post(route('panel.laundry_works.store'), ['name_bn' => 'রং ও ধোয়া', 'unit' => 'piece', 'days' => '1'])->assertSessionHasErrors('name_bn');

        // Archived on the page of products: there again when it is to be sold.
        $row->item()->first()->forceFill(['status' => Item::ARCHIVED, 'archived_at' => now()])->save();
        $this->assertFalse(LaundryItems::of($row)->isArchived());
        $this->assertTrue(LaundryItems::isOurs($row->item));
        $this->assertSame(LaundryItems::express($this->laundry)->getKey(), LaundryItems::express($this->laundry->fresh())->getKey());
        $this->assertNotSame(LaundryItems::express($this->laundry)->getKey(), LaundryItems::carry($this->laundry)->getKey());
        $this->assertSame(1, Item::query()->where('name', 'জরুরি চার্জ')->count());
    }

    public function test_the_item_of_a_work_stays_a_service_on_the_page_of_products(): void
    {
        $item = $this->washIron->item;
        $this->put(route('panel.items.update', $item), ['item_type' => 'goods', 'name' => $item->name, 'category_id' => $item->category_id, 'base_unit_id' => $item->base_unit_id])->assertSessionHasErrors('item_type');
    }

    public function test_who_may_not_set_prices_only_reads_them(): void
    {
        $this->asLaundryStaff('data_entry');
        $this->get(route('panel.laundry_prices.index'))->assertOk()->assertSee('৳৩০')->assertDontSee('name="prices', false);
        $this->get(route('panel.laundry_garments.index'))->assertOk();
        $this->get(route('panel.laundry_prices.print'))->assertOk();
        $this->put(route('panel.laundry_prices.save'), ['prices' => []])->assertForbidden();
        $this->get(route('panel.laundry_prices.settings'))->assertForbidden();
        $this->get(route('panel.laundry_prices.samples'))->assertForbidden();
        $this->post(route('panel.laundry_garments.store'), ['name_bn' => 'x', 'pieces' => 1])->assertForbidden();
        $this->post(route('panel.laundry_works.off', $this->washIron))->assertForbidden();
        $this->asLaundryOwner();
        $this->laundryModule('M43', false);
        $this->get(route('panel.laundry_prices.index'))->assertRedirect();
    }

    public function test_the_price_list_on_paper_and_every_page_in_english(): void
    {
        $this->get(route('panel.laundry_prices.print'))->assertOk()->assertSee('শাড়ি')->assertSee('৳১৫০')->assertDontSee('কম্বল');
        LaundrySettings::save($this->laundry, ['express_rules' => [['id' => 'a', 'hours' => 24, 'type' => 'percent', 'value' => 5000]]]);

        foreach (['laundry_prices.index', 'laundry_prices.print', 'laundry_prices.samples', 'laundry_prices.settings', 'laundry_garments.index', 'laundry_garments.create', 'laundry_works.index', 'laundry_works.create'] as $page) {
            foreach (['bn', 'en'] as $locale) {
                $html = $this->withSession(['locale' => $locale])->get(route('panel.'.$page))->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\blaundry_(prices|garments|works)\.[a-z_]+\b(?!["\/])/', strip_tags($html), $page.' '.$locale);
            }
        }

        $this->withSession(['locale' => 'en'])->get(route('panel.laundry_prices.index'))->assertSee('Shirt')->assertSee('Within 24 hours');
    }

    public function test_a_full_list_refuses_politely(): void
    {
        config(['hisabdali.laundry.works_max' => 3]);
        $this->expectException(LaundryException::class);
        Catalog::saveWork($this->laundry, null, ['name_bn' => 'আরেকটা'], $this->laundryUserId);
    }

    public function test_the_demo_laundry_can_be_made_twice(): void
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(LaundryDemoSeeder::class);
        $this->seed(LaundryDemoSeeder::class);
        $business = LaundryDemoSeeder::business();
        $this->assertSame([9, 4], [LaundryGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count(), \App\Modules\LaundryOrders\Models\LaundryOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count()]);
    }
}
