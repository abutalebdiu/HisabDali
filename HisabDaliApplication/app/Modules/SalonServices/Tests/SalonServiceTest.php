<?php

namespace App\Modules\SalonServices\Tests;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Support\SalonException;
use App\Modules\SalonServices\Support\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M42.01 Services and prices of a salon. Added by hand (batch 26). */
class SalonServiceTest extends TestCase
{
    use RefreshDatabase;
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSalon();
    }

    private function form(array $over = []): array
    {
        return $over + ['name_bn' => 'হেয়ার স্পা', 'name_en' => 'Hair spa', 'kind' => 'hair', 'for_whom' => 'women', 'minutes' => '৪৫', 'price' => '৮৫০.৫০', 'note' => '', 'sort' => '৩'];
    }

    public function test_a_service_is_written_with_bangla_digits_and_stands_on_an_item(): void
    {
        $this->post(route('panel.salon_services.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('panel.salon_services.index'));

        $service = Services::active($this->salon)->firstWhere('name_bn', 'হেয়ার স্পা');
        $this->assertSame([45, 85050, 3, true], [$service->minutes, $service->price_paisa, $service->sort, $service->active]);
        $item = Services::item($service);
        $this->assertSame(['service', '850.50', false, 'active'], [$item->item_type, $item->sell_price, $item->track_stock, $item->status]);
        $this->assertTrue(Services::ofItem((string) $item->getKey())->is($service));
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.salon.service.created']);
    }

    public function test_what_is_missing_or_wrong_is_said(): void
    {
        $this->post(route('panel.salon_services.store'), $this->form(['name_bn' => '', 'kind' => 'cars', 'minutes' => '2', 'price' => '-5']))->assertSessionHasErrors(['name_bn', 'kind', 'minutes', 'price']);
        $this->post(route('panel.salon_services.store'), $this->form(['name_bn' => ' চুল  কাটা ']))->assertSessionHasErrors('name_bn');
        $this->assertCount(3, Services::all($this->salon));
    }

    public function test_a_change_on_either_page_is_one_price(): void
    {
        $this->put(route('panel.salon_services.update', $this->haircut), $this->form(['name_bn' => 'চুল কাটা', 'price' => '২৫০', 'price_from' => '1']))->assertSessionHasNoErrors();
        $service = $this->haircut->fresh();
        $this->assertSame([25000, true], [$service->price_paisa, $service->price_from]);
        $this->assertStringContainsString('থেকে', $service->priceText());

        Item::query()->findOrFail($service->item_id)->update(['sell_price' => '300']);
        $this->assertSame(30000, $service->fresh()->price_paisa);

        // Without a price there is no "from".
        $this->put(route('panel.salon_services.update', $this->haircut), $this->form(['name_bn' => 'চুল কাটা', 'price' => '', 'price_from' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([null, false], [$this->haircut->fresh()->price_paisa, $this->haircut->fresh()->price_from]);
    }

    public function test_the_products_page_cannot_make_goods_of_a_service(): void
    {
        $item = $this->haircut->item;
        $data = ['item_type' => 'goods', 'name' => $item->name, 'category_id' => $item->category_id, 'base_unit_id' => $item->base_unit_id, 'track_stock' => '1', 'sell_price' => '200'];
        $this->put(route('panel.items.update', $item), $data)->assertSessionHasErrors('item_type');
        $this->put(route('panel.items.update', $item), ['item_type' => 'service', 'sell_price' => '220'] + $data)->assertSessionHasNoErrors();
        $this->assertSame(22000, $this->haircut->fresh()->price_paisa);
    }

    public function test_income_of_a_package_is_shared_by_usual_prices(): void
    {
        $shares = fn () => array_column(Services::parts($this->bridal->fresh()), 'share_bp');
        // ৳200 and ৳1,000.
        $this->assertSame([1667, 8333], $shares());
        $this->assertSame([10000], array_column(Services::parts($this->haircut), 'share_bp'));

        Services::prices($this->salon, [(string) $this->haircut->getKey() => null, (string) $this->facial->getKey() => null]);
        $this->assertSame([5000, 5000], $shares());

        $third = $this->service('মেহেদি', 'henna', 60, 10000);
        $this->put(route('panel.salon_services.update', $this->bridal), $this->form(['name_bn' => 'বউ সাজ', 'kind' => 'bridal', 'is_package' => '1', 'parts' => [(string) $this->haircut->getKey(), (string) $this->facial->getKey(), (string) $third->getKey()]]))->assertSessionHasNoErrors();
        Services::prices($this->salon, [(string) $this->haircut->getKey() => 10000, (string) $this->facial->getKey() => 10000]);
        $this->assertSame(10000, array_sum($shares()));
        $this->assertSame([3334, 3333, 3333], $shares());
    }

    public function test_a_package_needs_two_single_services_of_this_salon(): void
    {
        $package = fn (array $parts) => $this->form(['name_bn' => 'নতুন সাজ', 'is_package' => '1', 'parts' => $parts]);
        $this->post(route('panel.salon_services.store'), $package([(string) $this->haircut->getKey()]))->assertSessionHasErrors('parts');
        $this->post(route('panel.salon_services.store'), $package([(string) $this->haircut->getKey(), (string) $this->bridal->getKey()]))->assertSessionHasErrors('parts');
        $this->assertFalse(Item::query()->where('name', 'নতুন সাজ')->exists());
    }

    public function test_out_of_use_and_back(): void
    {
        $this->post(route('panel.salon_services.off', $this->haircut))->assertSessionHas('error');
        $this->assertTrue($this->haircut->fresh()->active);

        $this->post(route('panel.salon_services.off', $this->bridal))->assertSessionHas('success');
        $this->post(route('panel.salon_services.off', $this->haircut))->assertSessionHas('success');
        $this->assertSame(['ফেসিয়াল'], Services::active($this->salon)->pluck('name_bn')->all());
        $this->assertSame(1, SalonService::query()->active()->count());
        $this->assertSame('archived', Item::query()->findOrFail($this->haircut->item_id)->status);

        $this->post(route('panel.salon_services.on', $this->bridal))->assertSessionHas('error');
        $this->service('চুল কাটা', 'hair', 30, 30000);
        $this->post(route('panel.salon_services.on', $this->haircut))->assertSessionHas('error');
        $this->get(route('panel.salon_services.index', ['show' => 'off']))->assertOk()->assertSee('বউ সাজ')->assertDontSee('ফেসিয়াল</a>', false);
    }

    public function test_the_sample_list_brings_names_without_prices(): void
    {
        $this->post(route('panel.salon_services.samples.take'), [])->assertSessionHasErrors('keys');
        $this->post(route('panel.salon_services.samples.take'), ['keys' => ['facial', 'shave', 'mehedi', 'no_such']])->assertRedirect(route('panel.salon_services.prices'));
        $this->assertSame(1, Item::query()->where('name', 'ফেসিয়াল')->count());
        $shave = Services::active($this->salon)->firstWhere('name_bn', 'শেভ');
        $this->assertSame([15, null, 'beard', 'men'], [$shave->minutes, $shave->price_paisa, $shave->kind, $shave->for_whom]);

        foreach ((array) config('hisabdali.salon.samples') as $sample) {
            $this->assertSame(['bn', 'en', 'kind', 'for', 'minutes'], array_keys($sample));
            $this->assertContains($sample['kind'], config('hisabdali.salon.kinds'));
        }

        $this->put(route('panel.salon_services.prices.save'), ['prices' => [(string) $shave->getKey() => '৮০', (string) $this->facial->getKey() => '1000.00']])->assertSessionHas('success', '১ টা দাম বদলানো হয়েছে।');
        $this->assertSame(8000, $shave->fresh()->price_paisa);
        $this->put(route('panel.salon_services.prices.save'), ['prices' => [(string) $shave->getKey() => 'অনেক']])->assertSessionHasErrors();
    }

    public function test_a_service_already_on_the_list_of_products_is_taken_over(): void
    {
        $old = (new Item(['item_type' => 'service', 'track_stock' => false, 'category_id' => $this->haircut->item->category_id, 'base_unit_id' => $this->haircut->item->base_unit_id, 'name' => 'হেয়ার স্পা', 'sell_price' => '750.00']))
            ->forceFill(['business_id' => $this->salon->id]);
        $old->save();

        $row = Services::save($this->salon, null, ['name_bn' => ' হেয়ার  স্পা', 'kind' => 'hair', 'minutes' => 60, 'price_paisa' => null], (string) $this->salonOwner->id);
        $this->assertSame([(string) $old->id, 75000], [(string) $row->item_id, $row->refresh()->price_paisa]);
        $this->assertSame(1, Item::query()->where('item_type', 'service')->where('status', Item::ACTIVE)->get()->filter(fn (Item $i) => Item::normalizeName($i->name) === Item::normalizeName('হেয়ার স্পা'))->count());

        // It is in the salon's list now: the same name once more is refused.
        $this->expectException(SalonException::class);
        Services::save($this->salon, null, ['name_bn' => 'হেয়ার স্পা', 'kind' => 'hair', 'minutes' => 60, 'price_paisa' => null], (string) $this->salonOwner->id);
    }

    public function test_the_price_list_on_paper(): void
    {
        $this->service('শেভ', 'beard', 15, 8000, ['for_whom' => 'men']);
        $this->service('ওয়াক্সিং', 'skin', 45, null);
        $this->get(route('panel.salon_services.print'))->assertOk()->assertSee('বউ সাজ')->assertSee('৳১২,০০০')->assertSee('শেভ')->assertDontSee('ওয়াক্সিং')->assertSee('১ টা সেবার দাম লেখা নেই');
        $this->get(route('panel.salon_services.print', ['for' => 'men']))->assertOk()->assertSee('চুল কাটা')->assertSee('শেভ')->assertDontSee('ফেসিয়াল');
    }

    public function test_who_may_what(): void
    {
        $this->asSalonStaff('data_entry');
        $this->get(route('panel.salon_services.index'))->assertOk()->assertSee('চুল কাটা')->assertDontSee(route('panel.salon_services.create'));
        $this->get(route('panel.salon_services.edit', $this->haircut))->assertForbidden();
        $this->post(route('panel.salon_services.store'), $this->form())->assertForbidden();
        $this->put(route('panel.salon_services.prices.save'), ['prices' => []])->assertForbidden();
        $this->get(route('panel.salon_services.settings'))->assertForbidden();
        $this->asSalonStaff('manager');
        $this->get(route('panel.salon_services.edit', $this->haircut))->assertOk();
    }

    public function test_another_business_sees_and_changes_nothing(): void
    {
        ['business' => $other] = $this->signInOwner('salon');
        $this->get(route('panel.salon_services.index'))->assertOk()->assertDontSee('চুল কাটা');
        $this->get(route('panel.salon_services.edit', $this->haircut))->assertNotFound();
        $this->put(route('panel.salon_services.update', $this->haircut), $this->form())->assertNotFound();
        $this->post(route('panel.salon_services.off', $this->facial))->assertNotFound();
        $this->put(route('panel.salon_services.prices.save'), ['prices' => [(string) $this->haircut->getKey() => '1']]);
        $this->assertSame(20000, SalonService::query()->withoutGlobalScope('business')->findOrFail($this->haircut->getKey())->price_paisa);
        $this->assertThrows(fn () => Services::save($other, null, ['name_bn' => 'ক', 'kind' => 'hair', 'minutes' => 10, 'price_paisa' => null, 'is_package' => true, 'parts' => [(string) $this->haircut->getKey(), (string) $this->facial->getKey()]], (string) $other->owner_id), SalonException::class);
    }

    public function test_module_off_closes_the_pages(): void
    {
        $this->salonModule('M42', false);
        $this->assertNotSame(200, $this->get(route('panel.salon_services.index'))->getStatusCode());
    }

    public function test_every_page_reads_in_english(): void
    {
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach (['index', 'create', 'samples', 'prices', 'print', 'staff.index', 'staff.create', 'settings'] as $page) {
            $html = $this->get(route('panel.salon_services.'.$page))->assertOk()->getContent();
            $this->assertStringNotContainsString('salon_services.', preg_replace('/"[^"]*"/', '', strip_tags($html, '<x>')), $page);
        }

        $this->get(route('panel.salon_services.create', ['package' => 1]))->assertOk();
        $this->get(route('panel.salon_services.edit', $this->bridal))->assertOk();
        $this->get(route('panel.salon_services.staff.edit', $this->mitu))->assertOk();
        $this->assertSame([], array_diff_key(\Illuminate\Support\Arr::dot(__('salon_services', [], 'bn')), \Illuminate\Support\Arr::dot(__('salon_services', [], 'en'))));
        $this->assertSame([], array_diff_key(\Illuminate\Support\Arr::dot(__('salon_services', [], 'en')), \Illuminate\Support\Arr::dot(__('salon_services', [], 'bn'))));
    }

    public function test_a_salon_without_anything_opens(): void
    {
        $this->signInOwner('salon');
        $this->get(route('panel.salon_services.index'))->assertOk()->assertSee('নমুনা তালিকা থেকে নিন');
        $this->get(route('panel.salon_services.staff.index'))->assertOk();
        $this->get(route('panel.salon_services.create', ['package' => 1]))->assertOk()->assertSee('অন্তত দুইটা');
        $this->get(route('panel.salon_services.print'))->assertOk();
    }

    public function test_the_list_does_not_ask_the_database_for_each_row(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Services::all($this->salon)->each(fn (SalonService $s) => [$s->label(), $s->priceText(), $s->parts->count()]);

            return count(DB::getQueryLog());
        };
        $before = $count();
        foreach (range(1, 5) as $i) {
            $this->service('সেবা '.$i);
        }
        $this->assertSame($before, $count());
        $this->assertInstanceOf(Business::class, $this->salon);
    }
}
