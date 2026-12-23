<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\ServiceCatalog\Database\Seeders\ServiceCatalogSeeder;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Database\Seeders\ServiceProviderDemoSeeder;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderArea;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M81.02, M81.05 A provider at the admin and in public, how to join, the end of an account, the copy of the data and the demo. Added by hand (batch 22). */
class ProviderPagesTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->startProviderClock();
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    // ---------------------------------------------------------- the admin

    public function test_an_admin_lets_in_sends_back_pauses_and_opens_again(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]], ['state' => 'waiting']);
        $owner = (string) $p->business->owner_id;
        $admin = $this->signInAdmin(['verification']);
        $url = route('admin.service_providers.decide', $p);

        $this->get(route('admin.service_providers.index'))->assertOk()->assertSee($p->name)->assertSee('SP-00001');
        $this->get(route('admin.service_providers.show', $p))->assertOk()->assertSee('৳৮০০.০০')->assertSee('ঢাকা (পুরো জেলা)')->assertSee('সকাল ৯টা');

        $this->post($url, ['decision' => 'refuse'])->assertSessionHasErrors('reason');
        $this->post($url, ['decision' => 'pause', 'reason' => 'ভুল বোতাম'])->assertSessionHas('error');
        $this->post($url, ['decision' => 'refuse', 'reason' => 'দাম ঠিক করে লিখুন'])->assertSessionHas('success');
        $this->assertSame(['refused', 'দাম ঠিক করে লিখুন', (string) $admin->id], [$p->refresh()->state, $p->reason, (string) $p->decided_by]);
        $this->assertStringContainsString('দাম ঠিক করে লিখুন', (string) DB::table('notifications')->where('user_id', $owner)->where('type', 'service.provider_state')->where('channel', 'in_app')->value('body'));

        Providers::send($p);
        $this->assertNull($p->refresh()->reason);
        $this->post($url, ['decision' => 'let_in', 'reason' => 'লাগবে না'])->assertSessionHas('success');
        $this->assertSame(['active', null], [$p->refresh()->state, $p->reason]);
        $this->post($url, ['decision' => 'let_in'])->assertSessionHas('error');

        // A new name shows until the next decision.
        Providers::save($p->business, ['name' => 'নতুন নামের মিস্ত্রি']);
        $this->get(route('admin.service_providers.index', ['status' => 'active']))->assertSee('নাম বদলেছেন');
        $this->get(route('admin.service_providers.show', $p))->assertSee('পরীক্ষার মিস্ত্রি')->assertSee('নতুন নামের মিস্ত্রি');
        $this->get(route('admin.service_providers.index', ['status' => 'active', 'q' => 'পরীক্ষার মিস্ত্রি']))->assertSee('নতুন নামের মিস্ত্রি');
        $this->get(route('admin.service_providers.index', ['status' => 'active', 'q' => '%']))->assertDontSee('নতুন নামের মিস্ত্রি');

        $this->travel(1)->minutes();
        $this->post($url, ['decision' => 'pause', 'reason' => 'অভিযোগ এসেছে'])->assertSessionHas('success');
        $this->assertSame(['paused', null], [$p->refresh()->state, $p->old_name]);
        $this->assertCount(0, Offers::cards($item, 'dhaka', 'সাভার'));
        $this->post($url, ['decision' => 'open'])->assertSessionHas('success');
        $this->assertCount(1, Offers::cards($item, 'dhaka', 'সাভার'));
        $this->assertSame(4, DB::table('notifications')->where('user_id', $owner)->where('type', 'service.provider_state')->where('channel', 'in_app')->count());
        $this->assertSame(['admin.service_provider.open', 'admin.service_provider.pause'], AuditLog::query()->where('event', 'like', 'admin.service_provider.%')->latest('id')->limit(2)->pluck('event')->all());
        $this->withSession(['locale' => 'en'])->get(route('admin.service_providers.show', $p))->assertOk()->assertSee('What happened')->assertDontSee('service_providers.admin')->assertDontSee('service_providers.fields');
    }

    public function test_the_admin_cannot_let_in_what_is_not_whole_closed_or_their_own(): void
    {
        $item = $this->serviceItem();
        $bare = $this->provider([], ['state' => 'waiting']);
        $closed = $this->provider([[$item, [800, 900]]], ['state' => 'waiting']);
        $closed->business->forceFill(['status' => 'suspended'])->save();
        $admin = $this->signInAdmin();
        $own = $this->provider([[$item, [800, 900]]], ['state' => 'waiting', 'owner' => $admin]);

        foreach ([$bare, $closed, $own] as $p) {
            $this->post(route('admin.service_providers.decide', $p), ['decision' => 'let_in'])->assertSessionHas('error');
            $this->assertSame('waiting', $p->refresh()->state);
        }

        $this->get(route('admin.service_providers.show', $own))->assertSee(__('service_providers.admin.own'))->assertDontSee('name="decision"', false);
        // Those who wait: the oldest first.
        $bare->forceFill(['applied_at' => now()->subDay(), 'name' => 'আগের জন'])->save();
        $closed->forceFill(['applied_at' => now(), 'name' => 'পরের জন'])->save();
        $this->get(route('admin.service_providers.index'))->assertSeeInOrder(['আগের জন', 'পরের জন']);
    }

    public function test_which_admins_may_look_and_decide(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]], ['state' => 'waiting']);
        $mobile = Display::digits((string) $p->business->owner->localMobile());
        $this->signInAdmin(['support']);
        $this->get(route('admin.service_providers.show', $p))->assertOk()->assertDontSee('name="decision"', false)->assertDontSee($mobile);
        $this->post(route('admin.service_providers.decide', $p), ['decision' => 'let_in'])->assertForbidden();
        $this->signInAdmin(['finance']);
        $this->get(route('admin.service_providers.index'))->assertForbidden();
        $this->signInAdmin(['operations']);
        $this->get(route('admin.service_providers.show', $p))->assertSee($mobile);
        $this->get(route('admin.service_providers.show', '01a2a02e-6558-7570-a966-755e1d6c362a'))->assertNotFound();
    }

    // ---------------------------------------------------------- in public

    public function test_the_public_page_and_what_never_stands_on_it(): void
    {
        $wash = $this->serviceItem();
        $look = $this->serviceItem('test-repair', ServiceItem::VISIT_QUOTE, []);
        $off = $this->serviceItem('test-off');
        $p = $this->provider([[$wash, [800, null]], [$look, null], [$off, [5, 5]]], ['visit' => 250, 'about' => 'সময়মতো যাই।']);
        ServiceOffer::query()->where('service_item_id', $off->id)->update(['is_on' => false]);
        Offers::saveRates($p, [['id' => null, 'kind' => 'part', 'name' => 'কপার পাইপ', 'unit' => 'ফুট', 'price_paisa' => 22000, 'category_id' => null]]);
        $p->business->forceFill(['address' => 'গোপন গলি ৭'])->save();
        $url = route('services.provider', $p->slug);

        $page = $this->get($url)->assertOk()->assertSee($p->name)->assertSee('সময়মতো যাই।')->assertSee('৳৮০০.০০')->assertSee('৳২৫০.০০')->assertSee('কপার পাইপ')->assertSee('ঢাকা (পুরো জেলা)')
            ->assertSee('নতুন')->assertSee('২৭-১২-২০২৬')->assertSee(e(route('services.book', [$wash->slug, 'provider' => $p->slug])), false)
            ->assertDontSee('গোপন গলি')->assertDontSee($off->name_bn)->assertDontSee('২ টন')->assertDontSee($p->business->name);
        $owner = $p->business->owner;
        foreach ([$owner->localMobile(), Display::digits((string) $owner->localMobile()), $owner->mobile] as $number) {
            $page->assertDontSee((string) $number);
        }
        $this->withSession(['locale' => 'en'])->get($url)->assertSee('1 ton')->assertSee('Dhaka (whole district)')->assertDontSee('service_providers.');
        $this->withSession(['locale' => 'bn']);

        // Resting: the page stays, nobody can book. Bookings shut by HisabDali: the same.
        Providers::rest($p, true);
        $this->get($url)->assertOk()->assertSee('এখন নতুন কাজ নিচ্ছেন না')->assertDontSee('/book?', false);
        Providers::rest($p, false);
        ServiceSettings::fake(['open' => 0]);
        $this->get($url)->assertOk()->assertDontSee('/book?', false);
        ServiceSettings::fake();

        foreach ([['paused'], ['waiting'], ['draft'], ['refused']] as [$state]) {
            $p->forceFill(['state' => $state])->save();
            $this->get($url)->assertNotFound();
        }
        $p->forceFill(['state' => 'active'])->save();
        $p->business->forceFill(['status' => 'suspended'])->save();
        $this->get($url)->assertNotFound();
        $p->business->forceFill(['status' => 'active'])->save();
        $p->business->modules()->where('module', 'M81')->update(['enabled' => false]);
        $this->get($url)->assertNotFound();
        $this->get(route('services.provider', 'nobody'))->assertNotFound();
    }

    public function test_the_business_looks_at_its_own_page_before_it_is_open(): void
    {
        $p = $this->provider([[$this->serviceItem(), [800, 900]]], ['state' => 'draft']);
        $this->actingAs(User::factory()->create())->get(route('services.provider', $p->slug))->assertNotFound();
        $this->actingAs($p->business->owner)->get(route('services.provider', $p->slug))->assertOk()->assertSee(__('service_providers.public.preview'))->assertDontSee('/book?', false);
    }

    public function test_the_card(): void
    {
        $hour = $this->serviceItem('test-helper', ServiceItem::HOURLY, [['একজন লোক', 'One person']]);
        $free = $this->serviceItem('test-free', ServiceItem::VISIT_QUOTE, []);
        $wash = $this->serviceItem();
        $p = $this->provider([[$hour, [150]], [$free, 0], [$wash, [800, 900]]]);
        $show = fn ($item, array $with = [], ...$more) => view('service_providers::partials.card', ['card' => Offers::cards($item, 'dhaka', 'সাভার', ...$more)->first()] + $with)->render();

        $this->assertStringContainsString('৩ ঘণ্টা, ঘণ্টায় ৳১৫০.০০', $show($hour, [], option: $hour->options[0], quantity: 3));
        $this->assertStringContainsString('৳৪৫০.০০', $show($hour, [], option: $hour->options[0], quantity: 3));
        $this->assertStringContainsString('দেখতে যাওয়া ফ্রি', $show($free));
        $this->assertStringContainsString('৳৮০০.০০ থেকে', $show($wash));
        $plain = $show($wash, [], option: $wash->options[0]);
        $this->assertStringContainsString('নতুন', $plain);
        $this->assertStringContainsString('একই উপজেলা', $plain);
        $this->assertStringContainsString('/book?', $plain);
        $choice = $show($wash, ['choice' => ['name' => 'provider', 'checked' => true]], option: $wash->options[0]);
        $this->assertStringContainsString('value="'.$p->slug.'" checked', $choice);
        $this->assertStringNotContainsString('/book?', $choice);
        $this->assertStringNotContainsString('/book?', $show($wash, ['button' => false]));
        app()->setLocale('en');
        $this->assertStringNotContainsString('service_providers.', $show($hour, [], option: $hour->options[0], quantity: 2));
    }

    public function test_how_to_join(): void
    {
        $url = route('services.partner');
        $this->get($url)->assertOk()->assertSee(route('register'))->assertSee('৩০ মিনিট')->assertDontSee(':minutes');
        $this->withSession(['locale' => 'en'])->get($url)->assertSee('Join as a provider')->assertDontSee('service_providers.');
        $this->actingAs(User::factory()->create())->get($url)->assertSee(route('register.setup'));
        $this->signInOwner('retail');
        $this->get($url)->assertSee(route('panel.modules.index'));
        ['business' => $business] = $this->signInOwner('repair');
        $this->get($url)->assertSee(route('panel.service_provider.show', ['business' => $business->id]));
    }

    // ------------------------------------------------ the end, the copy, the demo

    public function test_the_page_goes_with_the_account_of_its_owner(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]], ['about' => 'আমার কথা']);
        $other = $this->provider([[$item, [700, 900]]], ['name' => 'অন্যজন']);
        Offers::saveRates($p, [['id' => null, 'kind' => 'part', 'name' => 'তার', 'unit' => null, 'price_paisa' => 100, 'category_id' => null]]);
        $request = AccountDeletion::request($p->business->owner, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));

        $this->assertSame(DeletionRequest::COMPLETED, $request->refresh()->status);
        $p = Provider::query()->findOrFail($p->id);
        $this->assertSame(['paused', null, []], [$p->state, $p->about, $p->week]);
        $this->assertNotSame('পরীক্ষার মিস্ত্রি', $p->name);
        foreach ([ProviderArea::class, ServiceOffer::class, ServiceRate::class] as $model) {
            $this->assertSame(0, $model::query()->where('service_provider_id', $p->id)->count());
        }
        $this->get(route('services.provider', $p->slug))->assertNotFound();
        $this->get(route('services.provider', $other->slug))->assertOk();
    }

    public function test_the_copy_of_the_business_has_its_own_rows_only(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        $this->provider([[$item, [700, 750]]], ['name' => 'অন্যজন']);
        Providers::setDayOff($p, '2026-12-30', ['09-11'], 'ছুটি');
        $sets = collect(ExportSets::business($p->business)['sets'])->keyBy('key');

        $this->assertSame([$p->number], $sets['service_providers']['query']->pluck('number')->all());
        $this->assertEqualsCanonicalizing([80000, 90000], $sets['service_prices']['query']->get()->pluck('price_paisa')->all());
        $this->assertSame(0, $sets['service_rates']['query']->count());
        $this->assertSame(1, $sets['service_provider_areas']['query']->count());
        $this->assertSame(1, $sets['service_days_off']['query']->count());
    }

    public function test_the_demo_runs_twice_and_every_service_of_the_list_can_be_priced(): void
    {
        // M81.10: the demo draws its pictures.
        Storage::fake((string) SellerSettings::get('paper_disk'));
        $this->seed(ServiceCatalogSeeder::class);
        $this->signInAdmin();
        User::factory()->create(['mobile' => '+8801711000009']);
        $this->seed(ServiceProviderDemoSeeder::class);
        $this->seed(ServiceProviderDemoSeeder::class);

        $this->assertSame(['active' => 5, 'waiting' => 1], Provider::query()->toBase()->selectRaw('state, count(*) as n')->groupBy('state')->orderBy('state')->pluck('n', 'state')->all());
        $this->assertSame([], Provider::query()->get()->flatMap(fn (Provider $p) => Providers::missing($p))->all());
        $slugs = collect(ServiceProviderDemoSeeder::rows())->flatMap(fn ($r) => array_keys($r['prices']))->unique();
        $this->assertSame([], $slugs->diff(Catalog::items()->pluck('slug'))->values()->all());
        $this->assertCount(2, Offers::cards(Catalog::find('ac-basic-service'), 'dhaka'));
        $this->get(route('services.provider', Provider::query()->orderBy('number')->value('slug')))->assertOk();
    }
}
