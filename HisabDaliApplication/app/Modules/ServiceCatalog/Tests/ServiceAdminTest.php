<?php

namespace App\Modules\ServiceCatalog\Tests;

use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M81.01 to M81.03 The admin's pages of services: options, what is in use stays, closed areas, the rules; who may. Added by hand (batch 22). */
class ServiceAdminTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        ServiceSettings::fake(null);
    }

    protected function tearDown(): void
    {
        ServiceSettings::fake(null);
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    private function events(string $event): int
    {
        return DB::table('audit_logs')->where('event', $event)->count();
    }

    /** The form of the rules as it stands. @param array<string, mixed> $over @return array<string, mixed> */
    private function rules(array $over = []): array
    {
        $now = ServiceSettings::all();
        $form = array_intersect_key($now, ServiceSettings::RANGES) + ['slots' => implode("\n", $now['slots']), 'visit_max' => ''];

        foreach (ServiceSettings::SWITCHES as $key) {
            if ($now[$key]) {
                $form[$key] = '1';
            }
        }

        return array_filter($over + $form, fn ($v) => $v !== null);
    }

    private function save(array $over = []): TestResponse
    {
        return $this->put(route('admin.services.settings.save'), $this->rules($over));
    }

    public function test_options_are_kept_on_the_page_of_the_service(): void
    {
        $this->signInAdmin(['super']);
        $item = $this->serviceItem('ac-wash', options: []);
        $page = route('admin.service_items.show', $item);
        $this->get($page)->assertOk()->assertSee(__('service_catalog.option.missing'));
        $new = ['name_bn' => '১ টন', 'name_en' => '1 ton', 'min_price' => '৫০০', 'max_price' => '১,৫০০.৫০', 'suggest_price' => '৮০০', 'position' => '১০', 'is_active' => '1'];
        $this->post(route('admin.service_options.store', $item), ['max_price' => '৪০০'] + $new)->assertSessionHasErrors('max_price');
        $this->post(route('admin.service_options.store', $item), ['suggest_price' => '২০০০'] + $new)->assertSessionHasErrors('suggest_price');
        $this->post(route('admin.service_options.store', $item), $new)->assertSessionHasNoErrors()->assertRedirect($page.'#options');
        $option = ServiceOption::query()->sole();
        $this->assertSame([50000, 150050, 80000, 10, true], [$option->min_paisa, $option->max_paisa, $option->suggest_paisa, $option->position, $option->is_active]);
        $this->get($page)->assertOk()->assertSee('৳১,৫০০.৫০')->assertDontSee(__('service_catalog.option.missing'));

        $this->get(route('admin.service_options.edit', [$item, $option]))->assertOk()->assertSee('১ টন');
        $this->put(route('admin.service_options.update', [$item, $option]), ['name_bn' => '১.৫ টন', 'max_price' => ''] + $new)->assertSessionHasNoErrors();
        $this->assertSame(['১.৫ টন', null], [$option->refresh()->name_bn, $option->max_paisa]);
        // Never by way of another service.
        $this->get(route('admin.service_options.edit', [$this->serviceItem('other'), $option]))->assertNotFound();

        $this->delete(route('admin.service_options.destroy', [$item, $option]))->assertRedirect($page.'#options');
        $this->assertModelMissing($option);
        $this->assertSame([1, 1, 1], [$this->events('platform.service_options.created'), $this->events('platform.service_options.updated'), $this->events('platform.service_options.deleted')]);
    }

    public function test_what_providers_use_is_switched_off_not_deleted(): void
    {
        $item = $this->serviceItem('ac-wash');
        $this->provider([[$item, [800, null]]]);
        $this->signInAdmin(['super']);
        [$used, $free] = $item->options->all();
        $back = route('admin.service_items.show', $item);
        $this->from($back)->delete(route('admin.service_options.destroy', [$item, $used]))->assertRedirect($back)->assertSessionHas('error');
        $this->delete(route('admin.service_options.destroy', [$item, $free]))->assertSessionHas('success');
        $this->from($back)->delete(route('admin.service_items.destroy', $item))->assertRedirect($back)->assertSessionHas('error');
        $this->from($back)->delete(route('admin.service_categories.destroy', $item->category))->assertRedirect($back)->assertSessionHas('error');
        $this->assertModelExists($used);
        $this->assertModelExists($item);

        $form = ['service_category_id' => $item->service_category_id, 'name_bn' => 'ধোয়া', 'name_en' => 'Wash', 'price_type' => 'hourly', 'minutes' => '৬০', 'position' => '1'];
        $this->put(route('admin.service_items.update', $item), $form)->assertSessionHasErrors('price_type');
        // Without its tick it is off; the kind of price may stay as it is.
        $this->put(route('admin.service_items.update', $item), ['price_type' => 'fixed'] + $form)->assertSessionHasNoErrors();
        $this->assertFalse($item->refresh()->is_active);
        $this->get(route('services.show', 'ac-wash'))->assertNotFound();
    }

    public function test_codes_that_belong_to_other_pages_are_refused(): void
    {
        $this->signInAdmin(['super']);
        $kind = ServiceCategory::create(['slug' => 'ac', 'name_bn' => 'এসি', 'name_en' => 'AC']);
        $form = ['service_category_id' => $kind->id, 'name_bn' => 'ক', 'name_en' => 'A', 'price_type' => 'fixed', 'minutes' => '60', 'position' => '1', 'is_active' => '1'];
        foreach (['policy', 'partner', 'AC wash', 'ac_wash', '-ac'] as $slug) {
            $this->post(route('admin.service_items.store'), $form + ['slug' => $slug])->assertSessionHasErrors('slug');
        }
        $this->post(route('admin.service_items.store'), $form + ['slug' => 'ac-wash-2'])->assertSessionHasNoErrors();
        $this->post(route('admin.service_categories.store'), ['slug' => 'x', 'name_bn' => 'ক', 'name_en' => 'A', 'position' => '1', 'min_price' => '500', 'max_price' => '400'])->assertSessionHasErrors('max_price');
    }

    public function test_a_place_is_shut_and_opened_again(): void
    {
        $admin = $this->signInAdmin(['operations']);
        $item = $this->serviceItem();
        $url = route('admin.service_closed_areas.index');
        $this->get($url)->assertOk()->assertSee(__('service_catalog.areas.none'));
        $form = ['district' => 'dhaka', 'upazila' => 'সাভার', 'service_category_id' => $item->service_category_id, 'reason' => 'বন্যা'];
        $this->post(route('admin.service_closed_areas.store'), ['upazila' => 'শ্রীপুর নেই'] + $form)->assertSessionHasErrors('upazila');
        $this->post(route('admin.service_closed_areas.store'), ['reason' => ''] + $form)->assertSessionHasErrors('reason');
        $this->post(route('admin.service_closed_areas.store'), $form)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->post(route('admin.service_closed_areas.store'), $form)->assertSessionHasErrors('district');
        $this->post(route('admin.service_closed_areas.store'), ['district' => 'dhaka', 'upazila' => '', 'service_category_id' => '', 'reason' => 'বন্যা'])->assertSessionHasNoErrors();
        $this->assertSame(2, ServiceClosedArea::query()->count());
        $this->get($url)->assertOk()->assertSee('সাভার, ঢাকা')->assertSee('ঢাকা (পুরো জেলা)')->assertSee($admin->name)->assertSee('বন্যা');
        $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee('Savar, Dhaka')->assertDontSee('service_catalog.');
        $this->withSession(['locale' => 'bn']);

        foreach (ServiceClosedArea::query()->pluck('id') as $id) {
            $this->delete(route('admin.service_closed_areas.destroy', $id))->assertRedirect($url);
        }
        $this->assertSame([0, 2, 2], [ServiceClosedArea::query()->count(), $this->events('platform.service_area.shut'), $this->events('platform.service_area.opened')]);
    }

    public function test_the_rules_are_saved_with_bangla_digits_and_times_that_fit(): void
    {
        $this->signInAdmin(['super']);
        $this->get(route('admin.services.settings'))->assertOk()->assertSee(__('service_settings.title'))->assertDontSee('commission');
        $this->save(['confirm_minutes' => '৪৫', 'warranty_days' => '১০', 'slots' => "৯-১১\n১৪-১৬, 11-13", 'open' => null])->assertSessionHasNoErrors()->assertRedirect(route('admin.services.settings'));
        ServiceSettings::fake(null);
        $this->assertSame([45, 10, 0], [ServiceSettings::get('confirm_minutes'), ServiceSettings::get('warranty_days'), ServiceSettings::get('open')]);
        $this->assertSame(['09-11', '11-13', '14-16'], Slots::all());
        $this->assertSame(1, $this->events('platform.service.settings.updated'));

        foreach (['11-9', '9-11 10-12', 'সকাল', '', '25-26'] as $wrong) {
            $this->save(['slots' => $wrong])->assertSessionHasErrors('slots');
        }
        $this->save(['confirm_minutes' => '1'])->assertSessionHasErrors('confirm_minutes');
        $this->save(['days_ahead' => '999'])->assertSessionHasErrors('days_ahead');
        $this->assertSame(45, ServiceSettings::get('confirm_minutes'));
    }

    public function test_no_limit_without_a_number_and_no_sms_without_a_gateway(): void
    {
        $this->signInAdmin(['super']);
        $item = $this->serviceItem();
        $this->save(['limits_on' => '1', 'suggest_on' => '1', 'visit_limit_on' => '1'])->assertSessionHasErrors(['limits_on', 'suggest_on', 'visit_limit_on']);
        $item->category->update(['max_paisa' => 100000]);
        $item->options->first()->update(['suggest_paisa' => 80000]);
        $this->save(['limits_on' => '1', 'suggest_on' => '1', 'visit_limit_on' => '1', 'visit_max' => '৩০০'])->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 1, 30000], [ServiceSettings::get('limits_on'), ServiceSettings::get('suggest_on'), ServiceSettings::get('visit_limit_on'), ServiceSettings::get('visit_max_paisa')]);

        // A server that cannot send SMS: the switch stays off.
        CodeSms::$fakeMode = 'off';
        $this->get(route('admin.services.settings'))->assertOk()->assertSee(__('service_settings.errors.no_gateway'));
        $this->save(['sms_new' => '1', 'visit_max' => '300'])->assertSessionHasErrors('sms_new');
        $this->assertSame(0, ServiceSettings::get('sms_new'));
        CodeSms::$fakeMode = 'sms';
        $this->save(['sms_new' => '1', 'visit_max' => '300'])->assertSessionHasNoErrors();
        $this->assertSame(1, ServiceSettings::get('sms_new'));
    }

    public function test_who_may_look_and_who_may_change(): void
    {
        $this->seed(ServiceCatalogSeeder::class);
        $item = ServiceItem::query()->where('slug', 'ac-basic-service')->firstOrFail();
        $pages = [route('admin.service_items.index'), route('admin.service_items.show', $item), route('admin.service_categories.index'), route('admin.service_categories.show', $item->category), route('admin.service_closed_areas.index'), route('admin.services.settings')];
        $changes = [route('admin.service_items.create'), route('admin.service_items.edit', $item), route('admin.service_categories.create'), route('admin.service_options.edit', [$item, $item->options->first()])];

        $this->signInAdmin(['support']);
        foreach ($pages as $page) {
            $this->get($page)->assertOk();
        }
        foreach ($changes as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->put(route('admin.services.settings.save'), $this->rules())->assertForbidden();
        $this->post(route('admin.service_closed_areas.store'), [])->assertForbidden();
        $this->delete(route('admin.service_items.destroy', $item))->assertForbidden();

        $this->signInAdmin(['finance']);
        $this->get($pages[0])->assertForbidden();

        // Every page in English with all its words.
        $this->signInAdmin(['super']);
        foreach ([...$pages, ...$changes, route('admin.service_items.index', ['kind' => $item->service_category_id, 'q' => 'jet'])] as $page) {
            $html = (string) $this->withSession(['locale' => 'en'])->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(service_catalog|service_items|service_categories|service_settings|services_public)\.[a-z_]+/', (string) preg_replace('/(name|href|action|id|for|class)="[^"]*"/', '', $html), $page);
        }
        $this->assertStringContainsString('AC jet wash', $html);
        $this->assertStringNotContainsString('AC basic service', $html);
    }
}
