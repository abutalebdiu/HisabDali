<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderDayOff;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Models\ServicePrice;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M81.02, M81.03 The provider's own pages: details, areas, prices, labour and parts, times, days off, and sending it to HisabDali. Added by hand (batch 22). */
class ProviderPanelTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->startProviderClock();
        $this->business = $this->signInOwner('repair')['business'];
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    /** @param array<string, mixed> $over */
    private function details(array $over = []): array
    {
        return array_replace(['name' => 'রাহাত এসি সার্ভিস', 'kind' => 'solo', 'experience_years' => '৮', 'about' => 'এসি আর ফ্রিজের কাজ করি।', 'district' => 'dhaka', 'upazila' => 'সাভার', 'visit' => '২০০.৫০', 'at_once' => '১'], $over);
    }

    private function mine(): ?Provider
    {
        return Providers::of($this->business);
    }

    public function test_the_pages_open_without_any_data_in_both_languages(): void
    {
        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            foreach (['panel.service_provider.show', 'panel.service_prices.index', 'panel.service_times.index'] as $route) {
                $this->get(route($route))->assertOk()->assertDontSee('service_providers.');
            }
        }

        $this->get(route('panel.service_prices.index'))->assertSee(route('panel.service_provider.show'));
        // Nothing can be written before the details are there.
        $this->put(route('panel.service_prices.save'), [])->assertNotFound();
        $this->put(route('panel.service_times.week'), ['quick' => 'all'])->assertNotFound();
        $this->post(route('panel.service_provider.send'))->assertNotFound();
        $this->assertNull($this->mine());
    }

    public function test_the_whole_way_from_nothing_to_sent(): void
    {
        $item = $this->serviceItem();
        $admin = $this->adminWhoHears();
        $this->put(route('panel.service_provider.save'), $this->details())->assertRedirect(route('panel.service_provider.show'))->assertSessionHasNoErrors();

        $p = $this->mine();
        $this->assertSame(['SP-00001', 'sp-00001', 'draft', 8, 20050, 1], [$p->number, $p->slug, $p->state, $p->experience_years, $p->visit_paisa, $p->at_once]);
        $this->assertSame('{}', DB::table('service_providers')->value('week'));
        $this->assertSame(['price', 'area', 'time'], Providers::missing($p));
        $this->get(route('panel.service_provider.show'))->assertSee('কমপক্ষে একটা এলাকা')->assertDontSee('HisabDali-তে পাঠান</button>', false);

        // Sent too early: it says what is missing and stays a draft.
        $this->post(route('panel.service_provider.send'))->assertSessionHas('error');
        $this->assertSame('draft', $this->mine()->state);

        $kapasia = Upazilas::names('gazipur')[4];
        $this->get(route('panel.service_provider.show', ['area' => 'gazipur']))->assertOk()->assertSee('শ্রীপুর')->assertSee('upazilas[]', false);
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'gazipur', 'upazilas' => [$kapasia, 'শ্রীপুর']])->assertSessionHas('success');
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'dhaka', 'whole' => '1'])->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([['dhaka', null], ['gazipur', $kapasia], ['gazipur', 'শ্রীপুর']], $this->mine()->areas->map(fn ($a) => [$a->district, $a->upazila])->all());

        $this->put(route('panel.service_prices.save'), ['offers' => [(string) $item->id => ['on' => '1', 'note' => 'সাথে মই আনি']], 'prices' => [(string) $item->options[0]->id => '৮০০', (string) $item->options[1]->id => '1,000.50']])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([80000, 100050], ServicePrice::query()->pluck('price_paisa')->all());

        $this->put(route('panel.service_times.week'), ['quick' => 'all'])->assertSessionHas('success');
        $this->assertSame(['09-11', '11-13', '14-16', '16-18', '18-20'], $this->mine()->week[5]);
        $this->assertSame([], Providers::missing($this->mine()));

        // M81.10: who comes is needed too, and a yes to the terms.
        $this->get(route('panel.service_provider.show'))->assertDontSee(route('panel.service_provider.send'))->assertSee(route('panel.service_checks.index').'#photo', false);
        $this->post(route('panel.service_provider.send'))->assertSessionHas('error');
        $this->passChecks($this->mine())->forceFill(['terms_version' => null, 'terms_at' => null])->save();
        $this->get(route('panel.service_provider.show'))->assertSee(route('panel.service_provider.send'))->assertSee('name="terms"', false);
        $this->post(route('panel.service_provider.send'))->assertSessionHas('error');
        $this->assertSame('draft', $this->mine()->state);
        $this->post(route('panel.service_provider.send'), ['terms' => '1'])->assertSessionHas('success');
        $this->assertNotNull($this->mine()->terms_at);
        $this->assertSame('waiting', $this->mine()->state);
        $this->assertNotNull($this->mine()->applied_at);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $admin)->where('type', 'service.for_support')->where('channel', 'in_app')->count());

        // A second press does nothing more.
        $this->post(route('panel.service_provider.send'))->assertSessionHas('error');
        $this->assertSame(1, AuditLog::query()->where('event', 'commerce.service_provider.sent')->count());
        // The page can still be changed while it waits; two saves make one provider.
        $this->put(route('panel.service_provider.save'), $this->details(['name' => 'রাহাত এসি']))->assertSessionHasNoErrors();
        $this->assertSame(['রাহাত এসি', null, 'waiting', 1], [$this->mine()->name, $this->mine()->old_name, $this->mine()->state, Provider::query()->count()]);
    }

    public function test_what_the_details_refuse(): void
    {
        foreach ([
            ['name' => ''], ['name' => 'কল করুন ০১৭১২৩৪৫৬৭৮'], ['about' => 'ফোন 01712-345678'], ['about' => 'দেখুন www.example.com'], ['kind' => 'robot'], ['experience_years' => '-1'], ['experience_years' => '৯৯'],
            ['district' => 'dhk'], ['upazila' => 'শ্রীপুর'], ['visit' => '-5'], ['at_once' => '০'], ['at_once' => '৫১'], ['at_once' => ''],
        ] as $bad) {
            $this->put(route('panel.service_provider.save'), $this->details($bad))->assertSessionHasErrors(array_keys($bad));
        }

        $this->assertNull($this->mine());
        $this->put(route('panel.service_provider.save'), $this->details(['visit' => '০', 'about' => '', 'experience_years' => '']))->assertSessionHasNoErrors();
        $this->assertSame([0, null, null], [$this->mine()->visit_paisa, $this->mine()->about, $this->mine()->experience_years]);
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'dhaka', 'upazilas' => ['শ্রীপুর']])->assertSessionHasErrors('upazilas.0');
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'nowhere', 'whole' => '1'])->assertSessionHasErrors('area_district');
    }

    public function test_areas_can_be_changed_and_taken_away(): void
    {
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'dhaka', 'upazilas' => ['সাভার', 'ধামরাই', 'সাভার']]);
        $this->assertCount(2, $this->mine()->areas);
        $this->get(route('panel.service_provider.show'))->assertSee('ঢাকা: ধামরাই, সাভার');
        // The whole district takes the place of its upazilas, ticked or not.
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'dhaka', 'whole' => '1', 'upazilas' => ['সাভার']]);
        $this->assertSame([null], $this->mine()->areas->pluck('upazila')->all());
        $this->withSession(['locale' => 'en'])->get(route('panel.service_provider.show'))->assertSee('Dhaka (whole district)');
        $this->put(route('panel.service_provider.areas'), ['area_district' => 'dhaka', 'remove' => '1']);
        $this->assertCount(0, $this->mine()->areas);
        $this->assertSame(3, AuditLog::query()->where('event', 'commerce.service_provider.areas')->count());
    }

    public function test_prices_are_refused_changed_kept_and_written_down(): void
    {
        $wash = $this->serviceItem();
        $repair = $this->serviceItem('test-ac-repair', ServiceItem::VISIT_QUOTE, []);
        $this->put(route('panel.service_provider.save'), $this->details(['visit' => '']));
        $url = route('panel.service_prices.save');
        [$one, $two] = $wash->options->map(fn ($o) => (string) $o->id)->all();

        // Ticked without a price; a visit without a charge.
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '1'], (string) $repair->id => ['on' => '1']]])
            ->assertSessionHasErrors(['offers.'.$wash->id.'.on', 'offers.'.$repair->id.'.visit']);
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '1']], 'prices' => [$one => '০']])->assertSessionHasErrors('prices.'.$one);
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '1']], 'prices' => [$one => 'অনেক']])->assertSessionHasErrors('prices.'.$one);
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '1', 'note' => 'কল 01812345678']], 'prices' => [$one => '৫']])->assertSessionHasErrors('offers.'.$wash->id.'.note');
        $this->assertSame(0, ServiceOffer::query()->count());

        // One price is enough; 0 for a visit is an answer.
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '1'], (string) $repair->id => ['on' => '1', 'visit' => '০']], 'prices' => [$one => '৮০০', $two => '']])->assertSessionHasNoErrors();
        $this->assertSame([80000], ServicePrice::query()->pluck('price_paisa')->all());
        $this->assertSame(0, ServiceOffer::query()->where('service_item_id', $repair->id)->value('visit_paisa'));
        $this->get(route('panel.service_prices.index'))->assertOk()->assertSee('value="৮০০"', false)->assertSee('দাম বদলালে শুধু নতুন বুকিংয়ে লাগবে');

        // Changed, and a service switched off keeps its price for later.
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '0']], 'prices' => [$one => '৯০০']]);
        $offer = ServiceOffer::query()->where('service_item_id', $wash->id)->first();
        $this->assertFalse($offer->is_on);
        $this->assertSame(90000, $offer->prices()->value('price_paisa'));
        $log = AuditLog::query()->where('event', 'commerce.service_provider.prices')->latest('id')->first();
        $this->assertSame(['800.00', '900.00'], $log->changes[$wash->name_bn.' · ১ টন']);
        $this->put($url, ['offers' => [(string) $wash->id => ['on' => '0']], 'prices' => [$one => '৯০০']])->assertSessionHas('success', __('service_providers.done.prices_none'));

        // The general charge cannot go away while a quoted service counts on it.
        $this->put(route('panel.service_provider.save'), $this->details(['visit' => '100']));
        $this->put($url, ['offers' => [(string) $repair->id => ['on' => '1', 'visit' => '']]])->assertSessionHasNoErrors();
        $this->put(route('panel.service_provider.save'), $this->details(['visit' => '']))->assertSessionHasErrors('visit');
    }

    public function test_limits_and_hints_of_the_admin(): void
    {
        $wash = $this->serviceItem();
        $repair = $this->serviceItem('test-ac-repair', ServiceItem::VISIT_QUOTE, []);
        $wash->category->forceFill(['min_paisa' => 50000, 'max_paisa' => 200000])->save();
        $wash->options[0]->forceFill(['suggest_paisa' => 75000])->save();
        $this->put(route('panel.service_provider.save'), $this->details());
        $one = (string) $wash->options[0]->id;
        $send = fn (string $taka) => $this->put(route('panel.service_prices.save'), ['offers' => [(string) $wash->id => ['on' => '1']], 'prices' => [$one => $taka]]);

        // Off at the start: every price is right and nothing is shown.
        $send('10')->assertSessionHasNoErrors();
        $this->get(route('panel.service_prices.index'))->assertDontSee('পরামর্শ দাম');

        ServiceSettings::fake(['limits_on' => 1, 'suggest_on' => 1, 'visit_limit_on' => 1, 'visit_max_paisa' => 30000]);
        $send('499.99')->assertSessionHasErrors('prices.'.$one);
        $send('২০০১')->assertSessionHasErrors('prices.'.$one);
        $send('৫০০')->assertSessionHasNoErrors();
        $this->get(route('panel.service_prices.index'))->assertSee('পরামর্শ দাম ৳৭৫০.০০')->assertSee('৳৫০০.০০ থেকে ৳২,০০০.০০');
        $this->put(route('panel.service_prices.save'), ['offers' => [(string) $repair->id => ['on' => '1', 'visit' => '৩০১']]])->assertSessionHasErrors('offers.'.$repair->id.'.visit');
        $this->put(route('panel.service_prices.save'), ['offers' => [(string) $repair->id => ['on' => '1', 'visit' => '']]])->assertSessionHasNoErrors();
        $this->put(route('panel.service_provider.save'), $this->details(['visit' => '৪০০']))->assertSessionHasErrors('visit');
    }

    public function test_the_list_of_labour_and_parts(): void
    {
        $item = $this->serviceItem();
        $this->put(route('panel.service_provider.save'), $this->details());
        $url = route('panel.service_prices.rates');
        $this->put($url, ['rates' => [
            ['kind' => 'labour', 'name' => 'ফ্যান লাগানো', 'unit' => 'প্রতিটা', 'price' => '২৫০', 'category' => (string) $item->service_category_id],
            ['kind' => 'part', 'name' => 'ক্যাপাসিটর', 'unit' => '', 'price' => '350.50', 'category' => ''], ['kind' => 'labour', 'name' => '', 'unit' => '', 'price' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([25000, 35050], ServiceRate::query()->pluck('price_paisa')->all());
        $this->get(route('panel.service_prices.index'))->assertSee('ক্যাপাসিটর')->assertSee('value="৩৫০.৫০"', false);

        $fan = ServiceRate::query()->where('kind', 'labour')->first();
        $part = ServiceRate::query()->where('kind', 'part')->first();
        // One changed, one emptied.
        $this->put($url, ['rates' => [['id' => $fan->id, 'kind' => 'labour', 'name' => 'ফ্যান লাগানো', 'price' => '৩০০'], ['id' => $part->id, 'kind' => 'part', 'name' => '', 'price' => '350.50']]])->assertSessionHasNoErrors();
        $this->assertSame([[(string) $fan->id, 30000]], ServiceRate::query()->get()->map(fn ($r) => [(string) $r->id, $r->price_paisa])->all());

        $this->put($url, ['rates' => [['kind' => 'labour', 'name' => 'কাজ', 'price' => '']]])->assertSessionHasErrors('rates.0.price');
        $this->put($url, ['rates' => [['kind' => 'labour', 'name' => '', 'price' => '5']]])->assertSessionHasErrors('rates.0.name');
        $this->put($url, ['rates' => [['kind' => 'labour', 'name' => 'ফোন ০১৭১২৩৪৫৬৭৮', 'price' => '5']]])->assertSessionHasErrors('rates.0.name');
        $this->put($url, ['rates' => [['kind' => 'gift', 'name' => 'কাজ', 'price' => '5']]])->assertSessionHasErrors('rates.0.kind');
        $this->assertSame(1, ServiceRate::query()->count());
    }

    public function test_the_line_of_another_provider_is_never_touched(): void
    {
        $other = $this->provider();
        Offers::saveRates($other, [['id' => null, 'kind' => 'part', 'name' => 'অন্যের তার', 'unit' => null, 'price_paisa' => 1000, 'category_id' => null]]);
        $theirs = $other->rates()->first();
        Providers::setDayOff($other, '2026-12-30', null, null);
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->put(route('panel.service_prices.rates'), ['rates' => [['id' => $theirs->id, 'kind' => 'part', 'name' => 'আমার তার', 'price' => '99']]])->assertSessionHasNoErrors();
        $this->delete(route('panel.service_times.day_back', $other->daysOff()->value('id')))->assertRedirect();

        $this->assertSame(['অন্যের তার', 1000], [$theirs->refresh()->name, $theirs->price_paisa]);
        $this->assertSame(1, $other->daysOff()->count());
        $this->assertSame('আমার তার', $this->mine()->rates()->value('name'));
    }

    public function test_the_week_and_days_off(): void
    {
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->put(route('panel.service_times.week'), ['week' => [0 => ['11-13', '09-11'], 3 => ['18-20']]])->assertSessionHasNoErrors();
        $this->assertSame([0 => ['09-11', '11-13'], 3 => ['18-20']], $this->mine()->week);
        $this->put(route('panel.service_times.week'), ['week' => [0 => ['03-05']]])->assertSessionHasErrors('week.0.0');
        $this->put(route('panel.service_times.week'), ['week' => [7 => ['09-11']]])->assertSessionHasErrors('week');

        // Sunday 27 December, 8 in the morning: the first slot is less than two hours away.
        $this->get(route('panel.service_times.index'))->assertOk()->assertSee('২৭-১২-২০২৬ (রবিবার)')->assertSee('সকাল ১১টা');

        $url = route('panel.service_times.day_off');
        $this->post($url, ['day' => '২০২৬-১২-৩০', 'slots' => ['18-20'], 'note' => 'দাওয়াত'])->assertSessionHasNoErrors();
        $this->assertSame(['18-20'], ProviderDayOff::query()->value('slots') === null ? null : ProviderDayOff::query()->first()->slots);
        // The same day again takes the place of the old one; no tick = the whole day.
        $this->post($url, ['day' => '2026-12-30'])->assertSessionHas('success');
        $this->assertSame([1, null], [ProviderDayOff::query()->count(), ProviderDayOff::query()->first()->slots]);
        $this->post($url, ['day' => '2026-12-26'])->assertSessionHasErrors('day');
        $this->post($url, ['day' => 'কাল'])->assertSessionHasErrors('day');
        $this->withSession(['locale' => 'en'])->get(route('panel.service_times.index'))->assertSee('Whole day')->assertSee('30-12-2026 (Wednesday)')->assertDontSee('service_providers.');

        $this->delete(route('panel.service_times.day_back', ProviderDayOff::query()->value('id')))->assertRedirect();
        $this->assertSame(0, ProviderDayOff::query()->count());
        $this->put(route('panel.service_times.week'), ['quick' => 'none']);
        $this->assertSame([], $this->mine()->week);
        $this->assertSame('{}', DB::table('service_providers')->value('week'));
    }

    public function test_who_may_do_what(): void
    {
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.service_prices.index'))->assertOk();
        $this->get(route('panel.service_provider.show'))->assertOk()->assertDontSee(route('panel.service_provider.areas'));
        $this->get(route('panel.service_times.index'))->assertOk();
        $this->put(route('panel.service_provider.save'), $this->details(['name' => 'চুরি']))->assertForbidden();
        $this->put(route('panel.service_times.week'), ['quick' => 'none'])->assertForbidden();
        $this->post(route('panel.service_provider.rest'), ['resting' => '1'])->assertForbidden();
        $this->signInStaff($this->business, 'manager');
        $this->put(route('panel.service_times.week'), ['quick' => 'all'])->assertSessionHas('success');

        // A business without this part has no such pages.
        $this->signInOwner('retail');
        $this->assertNotSame(200, $this->get(route('panel.service_provider.show'))->getStatusCode());
    }

    public function test_resting_and_a_new_name_after_it_was_let_in(): void
    {
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->mine()->forceFill(['state' => Provider::ACTIVE])->save();
        $this->post(route('panel.service_provider.rest'), ['resting' => '1'])->assertSessionHas('success');
        $this->assertTrue($this->mine()->resting);
        $this->get(route('panel.service_provider.show'))->assertSee('আপনি এখন নতুন কাজ নিচ্ছেন না');
        $this->post(route('panel.service_provider.rest'), ['resting' => '0']);
        $this->assertFalse($this->mine()->resting);

        $slug = $this->mine()->slug;
        $this->put(route('panel.service_provider.save'), $this->details(['name' => 'নতুন নাম']));
        $this->put(route('panel.service_provider.save'), $this->details(['name' => 'আরেক নাম']));
        $this->assertSame(['আরেক নাম', 'রাহাত এসি সার্ভিস', $slug], [$this->mine()->name, $this->mine()->old_name, $this->mine()->slug]);
        $this->assertSame(['নতুন নাম', 'আরেক নাম'], AuditLog::query()->where('event', 'commerce.service_provider.renamed')->latest('id')->first()->changes['name']);
        // Back to the name that was let in: nothing to look at any more.
        $this->put(route('panel.service_provider.save'), $this->details());
        $this->assertNull($this->mine()->old_name);
    }

    private function adminWhoHears(): string
    {
        $user = User::factory()->create();
        (new PlatformAdmin(['mobile' => $user->mobile, 'roles' => ['verification'], 'reason' => 'পরীক্ষার জন্য']))->forceFill(['user_id' => $user->id, 'name' => $user->name, 'status' => 'active'])->save();

        return (string) $user->id;
    }
}
