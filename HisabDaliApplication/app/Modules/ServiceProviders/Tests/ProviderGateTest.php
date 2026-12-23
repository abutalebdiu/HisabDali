<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Models\User;
use App\Modules\IdentityChecks\Models\IdentityCheck;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Models\ProviderSkill;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.10 What a missing check closes for buyers and what it does not: per kind of service, with time to catch up when a rule becomes stricter. Added by hand (batch 23). */
class ProviderGateTest extends TestCase
{
    use ProviderCheckTestSetup, RefreshDatabase;

    /** Buyers, lists, "from" prices and the words of ProviderChecks::kinds() all say the same. */
    private function assertOpen(bool $open, Provider $p, ServiceItem $item): void
    {
        $id = (string) $item->getKey();
        $this->assertSame($open, Offers::quote($p, $item, null, 1) !== null, 'quote');
        $this->assertSame($open, Offers::cards($item, 'dhaka', 'সাভার')->contains(fn ($c) => $c->provider->is($p)), 'cards');
        $this->assertSame($open, isset(Offers::from([$id], 'dhaka')[$id]), 'from');
        $this->assertSame($open, Offers::shown($p)->contains(fn ($o) => (string) $o->service_item_id === $id), 'shown');
        $this->assertSame($open, ProviderChecks::kinds($p->refresh())[(string) $item->service_category_id]['open'], 'words');
    }

    /** What the page of prices sends for one service. */
    private function offer(Provider $p, ServiceItem $item): void
    {
        Offers::save($p, collect([$item]), [(string) $item->id => ['on' => true, 'visit_paisa' => null, 'note' => null, 'prices' => [(string) $item->options[0]->id => 50000]]]);
    }

    public function test_a_new_kind_waits_for_its_own_check(): void
    {
        $wash = $this->serviceItem();
        $tap = $this->serviceItem('test-tap', kind: 'test-plumbing');
        $p = $this->provider([[$wash, [800, 900]]]);
        $admin = $this->checker();
        $this->assertSame(0, ProviderChecks::waitingCount());

        $this->offer($p, $tap);
        $this->assertOpen(true, $p, $wash);
        $this->assertOpen(false, $p, $tap);
        $this->assertSame(1, $this->heard($admin, 'service.for_support'));
        $this->assertSame([1, 'waiting'], [ProviderChecks::waitingCount(), ProviderChecks::kinds($p)[(string) $tap->service_category_id]['closed']]);
        $this->asOwner($p);
        $this->get(route('panel.service_prices.index'))->assertOk()->assertSee('এখনো খোলা নয়')->assertSee(route('panel.service_checks.index'));
        $this->get(route('services.provider', $p->slug))->assertDontSee($tap->name_bn);

        $this->signInAdmin(['verification']);
        $this->get(route('admin.service_providers.index', ['status' => 'to_check']))->assertOk()->assertSee($p->name);
        ProviderChecks::skill($p, (string) $tap->service_category_id, false, 'met', 'আবার শিখে আসুন', $admin);
        $this->assertOpen(false, $p, $tap);
        $this->assertSame([0, 1], [ProviderChecks::waitingCount(), $this->heard((string) $p->business->owner_id)]);
        ProviderChecks::skill($p, (string) $tap->service_category_id, true, 'work', null, $admin);
        $this->assertOpen(true, $p, $tap);
        $this->assertSame(2, $this->heard((string) $p->business->owner_id));

        // Where no skill check is needed, nobody waits.
        ProviderSkill::query()->delete();
        $this->assertOpen(false, $p, $wash);
        ServiceSettings::fake(['skill_needed' => 0]);
        $this->assertOpen(true, $p, $wash);
    }

    public function test_the_mark_is_for_the_kind_that_was_checked(): void
    {
        $wash = $this->serviceItem();
        $tap = $this->serviceItem('test-tap', kind: 'test-plumbing');
        $p = $this->provider([[$wash, [800, 900]], [$tap, [100, 200]]], ['checked' => false]);
        ProviderSkill::query()->insert([['id' => (string) Str::uuid7(), 'service_provider_id' => $p->id, 'service_category_id' => $wash->service_category_id, 'state' => 'passed', 'how' => 'met', 'checked_at' => now()]]);
        ProviderSkill::query()->insert([['id' => (string) Str::uuid7(), 'service_provider_id' => $p->id, 'service_category_id' => $tap->service_category_id, 'state' => 'old']]);
        $p->forceFill(['grace_until' => '2027-01-10'])->save();
        $verified = fn (ServiceItem $i) => Offers::cards($i, 'dhaka', 'সাভার')->first()->verified;

        $this->assertSame([false, false], [$verified($wash), $verified($tap)]);
        $this->verifyOwner($p);
        $this->assertSame([true, false], [$verified($wash), $verified($tap)]);
        $page = $this->get(route('services.provider', $p->slug))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, e(__('service_provider_checks.mark.means'))));
        ProviderSkill::query()->update(['state' => 'passed', 'how' => 'met', 'checked_at' => now()]);
        $page = $this->get(route('services.provider', $p->slug))->getContent();
        $this->assertSame(1, substr_count($page, e(__('service_provider_checks.mark.means'))));
        $this->assertTrue($verified($tap));
    }

    public function test_a_lost_mark_of_the_owner_stops_bookings(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        $this->assertTrue($p->isBookable());
        IdentityCheck::query()->update(['state' => 'ended']);
        $this->assertFalse($p->isBookable());
        $this->assertCount(0, Offers::cards($item, 'dhaka', 'সাভার'));
        $this->assertSame(['identity'], ProviderChecks::stops($p));
        $this->get(route('services.provider', $p->slug))->assertOk()->assertDontSee('/book?', false);
        $this->asOwner($p);
        foreach (['panel.service_checks.index', 'panel.service_provider.show'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('মালিকের পরিচয় যাচাই');
        }
        ServiceSettings::fake(['nid_needed' => 0]);
        $this->assertTrue($p->isBookable());
    }

    public function test_police_clearance_where_a_kind_needs_it(): void
    {
        $wash = $this->serviceItem();
        $home = $this->serviceItem('test-facial', kind: 'test-parlour');
        $p = $this->provider([[$wash, [800, 900]], [$home, [500, 600]]]);
        $this->assertFalse(ProviderChecks::policeNeeded($p));
        DB::table('service_categories')->where('id', $home->service_category_id)->update(['police_required' => true]);

        $this->assertTrue(ProviderChecks::policeNeeded($p));
        $this->assertSame([['police'], ['police']], [ProviderChecks::missing($p), ProviderChecks::toSend($p)]);
        $this->assertOpen(true, $p, $wash);
        $this->assertOpen(false, $p, $home);
        $paper = $this->clearance($p, 11);
        $this->assertOpen(true, $p, $home);
        $this->assertSame([], ProviderChecks::missing($p));
        $this->asOwner($p);
        $this->get(route('panel.service_checks.index'))->assertSee('২৭-০১-২০২৭ পর্যন্ত চলবে')->assertSee('৩০ দিন আগে');

        // Two days after the month before its end began: asked once, still open.
        $this->travel(2)->days();
        $this->assertSame(1, ProviderChecks::run()['asked']);
        $this->assertSame(0, ProviderChecks::run()['asked']);
        $this->assertSame(1, $this->heard((string) $p->business->owner_id));
        $this->assertOpen(true, $p, $home);
        $this->travelTo('2027-01-27 12:00:00');
        $this->assertOpen(true, $p, $home);
        $this->travelTo('2027-01-28 12:00:00');
        $this->assertOpen(false, $p, $home);
        $this->assertOpen(true, $p, $wash);
        $this->assertSame(['police'], ProviderChecks::stops($p));
        $this->assertTrue($paper->refresh()->state === 'passed' && ProviderChecks::marks($p)['police']);

        // The general rule says needed, this kind says no.
        ServiceSettings::fake(['police_rule' => 'required']);
        $this->assertOpen(false, $p, $wash);
        DB::table('service_categories')->where('id', $wash->service_category_id)->update(['police_required' => false]);
        $this->assertOpen(true, $p, $wash);
    }

    public function test_an_old_clearance_nobody_needs_is_only_told(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        $this->clearance($p, 11);
        $this->travel(5)->days();
        $this->assertSame(0, ProviderChecks::run()['asked']);
        $this->travel(40)->days();
        $this->assertSame(1, ProviderChecks::run()['asked']);
        $this->assertOpen(true, $p, $item);
    }

    public function test_a_stricter_rule_gives_time_and_the_admin_can_give_more(): void
    {
        $item = $this->serviceItem();
        ServiceSettings::fake(['nid_needed' => 0, 'skill_needed' => 0]);
        $p = $this->provider([[$item, [800, 900]]], ['checked' => false]);
        $done = $this->provider([[$item, [700, 900]]], ['name' => 'সব আছে']);
        $draft = $this->provider([[$item, [600, 900]]], ['name' => 'খসড়া', 'checked' => false, 'state' => 'draft']);
        ServiceSettings::save(['nid_needed' => 1, 'skill_needed' => 1]);

        $this->assertSame(['2027-02-25', null, null], [$p->refresh()->grace_until->toDateString(), $done->refresh()->grace_until, $draft->refresh()->grace_until]);
        $this->assertOpen(true, $p, $item);
        $this->assertTrue($p->isBookable());
        $this->assertSame(['old', 'identity,skill'], [ProviderChecks::kinds($p)->first()['state'], implode(',', ProviderChecks::stops($p))]);
        $this->asOwner($p);
        $this->get(route('panel.service_checks.index'))->assertSee('২৫-০২-২০২৭');

        // A kind it takes up now has no such time.
        $new = $this->serviceItem('test-tap', kind: 'test-plumbing');
        $this->offer($p, $new);
        $this->assertSame('waiting', ProviderChecks::kinds($p)[(string) $new->service_category_id]['closed']);

        $this->travelTo('2027-02-12 12:00:00');
        $this->assertSame(1, ProviderChecks::run()['told']);
        $this->assertSame(0, ProviderChecks::run()['told']);
        $this->signInAdmin(['verification']);
        $this->get(route('admin.service_providers.show', $p))->assertSee('২৫-০২-২০২৭');
        $this->post(route('admin.service_providers.grace', $p), ['grace_until' => '2027-02-01'])->assertSessionHasErrors('grace_until');
        $this->post(route('admin.service_providers.grace', $p), ['grace_until' => '2027-03-10'])->assertSessionHas('success');
        $this->travelTo('2027-03-10 12:00:00');
        $this->assertTrue($p->refresh()->isBookable());
        $this->travelTo('2027-03-11 12:00:00');
        $this->assertFalse($p->isBookable());
        $this->assertFalse(ProviderChecks::kinds($p)->first()['open']);
        $this->assertTrue($done->isBookable());
    }

    public function test_police_becomes_needed_for_all_or_for_one_kind(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        $has = $this->provider([[$item, [700, 900]]], ['name' => 'কাগজ আছে', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর']);
        $this->clearance($has);
        ServiceCategory::query()->findOrFail($item->service_category_id)->forceFill(['police_required' => true])->save();
        $this->assertSame(['2027-02-25', null], [$p->refresh()->grace_until?->toDateString(), $has->refresh()->grace_until]);
        $this->assertOpen(true, $p, $item);

        $p->forceFill(['grace_until' => null])->save();
        $this->assertOpen(false, $p, $item);
        ServiceCategory::query()->findOrFail($item->service_category_id)->forceFill(['police_required' => null])->save();
        $this->assertOpen(true, $p, $item);
        ServiceSettings::save(['police_rule' => 'required']);
        $this->assertSame('2027-02-25', $p->refresh()->grace_until?->toDateString());
        // It was needed already: nobody gets more time by the same rule in other words.
        $p->forceFill(['grace_until' => null])->save();
        ServiceCategory::query()->findOrFail($item->service_category_id)->forceFill(['police_required' => true])->save();
        $this->assertNull($p->refresh()->grace_until);
    }

    public function test_the_buyer_sees_who_is_coming_once_it_is_confirmed(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]]);
        ProviderChecks::pass(ProviderChecks::send($p, 'face', $this->drawn(), null, null, (string) $p->business->owner_id), $this->checker());
        $buyer = User::factory()->create(['mobile' => '+8801755667788', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $booking = Bookings::place($buyer, $item, ['option' => (string) $item->options[0]->id, 'quantity' => 1, 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাড়ি ১২, কলেজ রোড', 'day' => '2026-12-28', 'slot' => '11-13', 'provider' => $p->slug,
            'seen' => null, 'problem' => null, 'name' => 'করিম', 'mobile' => '+8801755667788', 'payment' => 'cash', 'form_key' => (string) Str::uuid()])->refresh();
        $photo = route('services.booking.provider_photo', $booking->number);

        $this->actingAs($buyer)->get(route('services.booking', $booking->number))->assertOk()->assertDontSee($photo);
        $this->get($photo)->assertNotFound();
        $booking->forceFill(['state' => ServiceBooking::CONFIRMED])->save();
        $this->get(route('services.booking', $booking->number))->assertSee($photo)->assertSee('কে আসছেন');
        $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $booking->forceFill(['state' => ServiceBooking::DONE, 'done_at' => now()->subDays(6)])->save();
        $this->get($photo)->assertOk();
        $booking->forceFill(['done_at' => now()->subDays(9)])->save();
        $this->get($photo)->assertNotFound();
        $booking->forceFill(['state' => ServiceBooking::CONFIRMED])->save();
        $this->actingAs(User::factory()->create())->get($photo)->assertNotFound();
    }

    public function test_the_lists_do_not_ask_more_for_more_providers(): void
    {
        $item = $this->serviceItem();
        $count = function () use ($item): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Offers::cards($item, 'dhaka', 'সাভার');
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->provider([[$item, [800, 900]]]);
        $one = $count();
        foreach (range(1, 4) as $i) {
            $this->provider([[$item, [700 + $i, 900]]], ['name' => 'আরেকজন '.$i]);
        }
        $this->assertSame($one, $count());
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertCount(5, ProviderChecks::marksOf(Provider::query()->get()));
        $this->assertCount(2, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_the_tables_go_and_come_back_and_nobody_is_switched_off(): void
    {
        $wash = $this->serviceItem();
        $tap = $this->serviceItem('test-tap', kind: 'test-plumbing');
        $p = $this->provider([[$wash, [800, 900]], [$tap, [100, 200]]]);
        $waits = $this->provider([[$wash, [800, 900]]], ['name' => 'অপেক্ষায়', 'state' => 'waiting']);
        IdentityCheck::query()->delete();
        $this->clearance($p);
        $migration = require app_path('Modules/ServiceProviders/Database/Migrations/2026_12_28_105000_create_service_provider_checks.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('service_provider_papers'));
        $this->assertFalse(Schema::hasColumn('service_providers', 'grace_until'));
        $migration->up();

        $this->assertSame([2, 0, 0], [ProviderSkill::query()->where('service_provider_id', $p->id)->where('state', 'old')->count(), ProviderSkill::query()->where('service_provider_id', $waits->id)->count(), ProviderPaper::query()->count()]);
        $p = Provider::query()->findOrFail($p->id);
        $this->assertSame(['2027-02-25', null], [$p->grace_until->toDateString(), Provider::query()->findOrFail($waits->id)->grace_until]);
        $this->assertTrue($p->isBookable());
        $this->assertOpen(true, $p, $wash);
        $this->assertOpen(true, $p, $tap);
        $this->assertSame(['identity' => false, 'skill' => false, 'police' => false, 'police_on' => null], ProviderChecks::marks($p));
        $this->assertSame(1, ProviderChecks::waitingCount());
    }
}
