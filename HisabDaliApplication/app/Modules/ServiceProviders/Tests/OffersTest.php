<?php

namespace App\Modules\ServiceProviders\Tests;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Models\ServiceClosedArea;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderCard;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.05 Quotes, the list a buyer picks from, "from ৳...", and when a provider is free. Added by hand (batch 22). */
class OffersTest extends TestCase
{
    use ProviderTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startProviderClock();
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    private function booking(Provider $p, ServiceItem $item, string $day, string $slot, string $state = ServiceBooking::CONFIRMED): ServiceBooking
    {
        $b = (new ServiceBooking)->forceFill([
            'number' => 'SB-'.Str::random(8), 'state' => $state, 'service_item_id' => $item->id, 'service_name' => $item->names(), 'price_type' => $item->price_type, 'service_provider_id' => $p->id, 'business_id' => $p->business_id,
            'provider_name' => $p->name, 'day' => $day, 'slot' => $slot, 'starts_at' => Slots::starts($day, $slot), 'ends_at' => Slots::ends($day, $slot), 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'পরীক্ষার ঠিকানা', 'buyer_name' => 'করিম', 'buyer_mobile' => '+8801700000000', 'form_key' => (string) Str::uuid(),
        ]);
        $b->save();

        return $b;
    }

    /** @param iterable<ProviderCard> $cards @return list<string> */
    private function names(iterable $cards): array
    {
        return collect($cards)->map(fn (ProviderCard $c) => $c->provider->name)->all();
    }

    public function test_quotes_by_kind_of_price(): void
    {
        $wash = $this->serviceItem();
        $hour = $this->serviceItem('test-helper', ServiceItem::HOURLY, [['একজন লোক', 'One person']]);
        $look = $this->serviceItem('test-repair', ServiceItem::VISIT_QUOTE, [['পরিবার', 'Family']]);
        $free = $this->serviceItem('test-free', ServiceItem::VISIT_QUOTE, []);
        $p = $this->provider([[$wash, [800, null]], [$hour, [150]], [$look, null], [$free, 0]], ['visit' => 200]);

        $this->assertSame(['unit_paisa' => 80000, 'visit_paisa' => null, 'estimate_paisa' => 240000], Offers::quote($p, $wash, $wash->options[0], 3));
        $this->assertNull(Offers::quote($p, $wash, $wash->options[1], 1));
        $this->assertNull(Offers::quote($p, $wash, $hour->options[0], 1));
        $this->assertSame(80000, Offers::quote($p, $wash, null, 1)['unit_paisa']);
        $this->assertSame(60000, Offers::quote($p, $hour, $hour->options[0], 4)['estimate_paisa']);
        // For a look the quantity does not count; the general charge, or the service's own (0 = for nothing).
        $this->assertSame(['unit_paisa' => null, 'visit_paisa' => 20000, 'estimate_paisa' => 20000], Offers::quote($p, $look, $look->options[0], 3));
        $this->assertSame(0, Offers::quote($p, $free, null, 1)['estimate_paisa']);

        // An option switched off by the admin, a service switched off by the provider, a service it never had.
        $wash->options[0]->forceFill(['is_active' => false])->save();
        $this->assertNull(Offers::quote($p, $wash->refresh(), $wash->options[0]->refresh(), 1));
        $this->assertNull(Offers::quote($p, $wash, null, 1));
        ServiceOffer::query()->where('service_item_id', $hour->id)->update(['is_on' => false]);
        $this->assertNull(Offers::quote($p, $hour, $hour->options[0], 1));
        $this->assertNull(Offers::quote($p, $this->serviceItem('test-other'), null, 1));
    }

    public function test_only_who_can_really_come_is_in_the_list(): void
    {
        $item = $this->serviceItem();
        $one = $item->options[0];
        $this->provider([[$item, [800, 1000]]], ['name' => 'সাভারের']);
        $this->provider([[$item, [700, null]]], ['name' => 'ধামরাইয়ের', 'upazila' => 'ধামরাই']);
        $this->provider([[$item, [600, 900]]], ['name' => 'গাজীপুরের', 'district' => 'gazipur', 'upazila' => 'শ্রীপুর', 'areas' => [['gazipur', null], ['dhaka', 'সাভার']]]);
        $this->provider([[$item, [100, 100]]], ['name' => 'শুধু ধামরাই যায়', 'areas' => [['dhaka', 'ধামরাই']]]);
        $this->provider([[$item, [100, 100]]], ['name' => 'অপেক্ষায়', 'state' => 'waiting']);
        $this->provider([[$item, [100, 100]]], ['name' => 'থামানো', 'state' => 'paused']);
        Providers::rest($this->provider([[$item, [100, 100]]], ['name' => 'বিশ্রামে']), true);
        $this->provider([[$item, [100, 100]]], ['name' => 'স্থগিত ব্যবসা'])->business->forceFill(['status' => 'suspended'])->save();
        $this->provider([[$item, [100, 100]]], ['name' => 'অংশ বন্ধ'])->business->modules()->where('module', 'M81')->update(['enabled' => false]);
        $this->provider([], ['name' => 'দাম নেই']);

        $cards = Offers::cards($item, 'dhaka', 'সাভার', $one, 2);
        $this->assertSame(['সাভারের', 'ধামরাইয়ের', 'গাজীপুরের'], $this->names($cards));
        $this->assertSame([0, 1, 2], $cards->pluck('near')->all());
        $this->assertSame([160000, 140000, 120000], $cards->pluck('estimate')->all());
        $this->assertSame(['day' => '2026-12-27', 'slot' => '11-13'], $cards[0]->next);
        // The owner's mark and the skill of this kind passed (ProviderTestSetup::passChecks).
        $this->assertTrue($cards[0]->verified);
        $this->assertSame(['গাজীপুরের', 'ধামরাইয়ের', 'সাভারের'], $this->names(Offers::cards($item, 'dhaka', 'সাভার', $one, sort: 'price')));
        // The second option has no price at one of them; without an option the lowest price counts, said as "from".
        $this->assertSame(['সাভারের', 'গাজীপুরের'], $this->names(Offers::cards($item, 'dhaka', 'সাভার', $item->options[1])));
        $loose = Offers::cards($item, 'dhaka', 'সাভার');
        $this->assertSame([[80000, true], [70000, false], [60000, true]], $loose->map(fn (ProviderCard $c) => [$c->unit, $c->from])->all());
        // Only a district is known: whoever works in a part of it stands there too.
        $this->assertContains('শুধু ধামরাই যায়', $this->names(Offers::cards($item, 'dhaka')));
        $this->assertSame([], $this->names(Offers::cards($item, 'khulna')));

        // Nobody has stars yet: by rating is as by nearness. With stars the best comes first, the new ones after.
        $this->assertSame($this->names($cards), $this->names(Offers::cards($item, 'dhaka', 'সাভার', $one, sort: 'rating')));
        Provider::query()->where('name', 'গাজীপুরের')->update(['rating_avg' => 4.5, 'rating_count' => 2]);
        // Batch 24 (M81.12): two ratings are too few to stand before the others, three are enough.
        $this->assertSame($this->names($cards), $this->names(Offers::cards($item, 'dhaka', 'সাভার', $one, sort: 'rating')));
        Provider::query()->where('name', 'গাজীপুরের')->update(['rating_count' => 3]);
        $this->assertSame(['গাজীপুরের', 'সাভারের', 'ধামরাইয়ের'], $this->names(Offers::cards($item, 'dhaka', 'সাভার', $one, sort: 'rating')));

        // HisabDali shut the upazila.
        ServiceClosedArea::query()->create(['district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->assertCount(0, Offers::cards($item, 'dhaka', 'সাভার', $one));
        $this->assertNotEmpty(Offers::cards($item, 'dhaka', 'ধামরাই', $one));
    }

    public function test_the_list_at_a_day_and_time(): void
    {
        $item = $this->serviceItem();
        $busy = $this->provider([[$item, [800, 900]]], ['name' => 'ব্যস্ত']);
        $two = $this->provider([[$item, [900, 900]]], ['name' => 'দুজনের দল', 'at_once' => 2]);
        $this->provider([[$item, [950, 950]]], ['name' => 'শুধু সোমবার', 'week' => [1 => ['09-11']]]);
        $this->booking($busy, $item, '2026-12-28', '09-11', ServiceBooking::REQUESTED);
        $this->booking($two, $item, '2026-12-28', '09-11');
        $at = fn (string $day, ?string $slot) => $this->names(Offers::cards($item, 'dhaka', 'সাভার', $item->options[0], day: $day, slot: $slot));

        $this->assertSame(['দুজনের দল', 'শুধু সোমবার'], $at('2026-12-28', '09-11'));
        $this->assertSame(['ব্যস্ত', 'দুজনের দল'], $at('2026-12-28', '11-13'));
        $this->assertSame(['ব্যস্ত', 'দুজনের দল', 'শুধু সোমবার'], $at('2026-12-28', null));
        // Too soon, over, too far ahead, and no day at all.
        $this->assertSame([], $at('2026-12-27', '09-11'));
        $this->assertSame([], $at('2026-12-26', '11-13'));
        $this->assertSame([], $at('2027-01-27', '11-13'));
        $this->assertSame([], $at('2026-02-31', '11-13'));
        $this->assertSame([], $at("x' or 1=1", null));

        $card = Offers::cards($item, 'dhaka', 'সাভার', $item->options[0], 2, '2026-12-28', '11-13')->first();
        $this->assertStringContainsString('provider='.$busy->slug, $card->bookUrl());
        $this->assertStringContainsString('slot=11-13', $card->bookUrl());
    }

    public function test_the_list_asks_the_database_as_often_for_one_as_for_many(): void
    {
        $item = $this->serviceItem();
        $count = function () use ($item): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $cards = Offers::cards($item, 'dhaka', 'সাভার', $item->options[0], day: '2026-12-28', slot: '11-13');
            $cards->each(fn (ProviderCard $c) => view('service_providers::partials.card', ['card' => $c])->render());
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->provider([[$item, [800, 900]]]);
        $one = $count();
        for ($i = 0; $i < 4; $i++) {
            $this->provider([[$item, [800 + $i, 900]]], ['name' => 'মিস্ত্রি '.['ক', 'খ', 'গ', 'ঘ'][$i]]);
        }
        $this->assertSame($one, $count());
        $this->assertCount(5, Offers::cards($item, 'dhaka', 'সাভার'));
    }

    public function test_from_prices(): void
    {
        $wash = $this->serviceItem();
        $look = $this->serviceItem('test-repair', ServiceItem::VISIT_QUOTE, []);
        $none = $this->serviceItem('test-none');
        $this->provider([[$wash, [800, 1000]], [$look, null]], ['visit' => 300]);
        $this->provider([[$wash, [600, null]], [$look, 150]], ['district' => 'gazipur', 'upazila' => Upazilas::names('gazipur')[1]]);
        $this->provider([[$wash, [5, 5]]], ['state' => 'waiting']);
        $ids = [(string) $wash->id, (string) $look->id, (string) $none->id];

        $this->assertEqualsCanonicalizing([(string) $wash->id => 60000, (string) $look->id => 15000], Offers::from($ids));
        $this->assertSame(80000, Offers::from($ids, 'dhaka')[(string) $wash->id]);
        $this->assertSame([], Offers::from($ids, 'khulna'));
        $this->assertSame([], Offers::from([]));
        // An option that is switched off gives no price.
        $wash->options[0]->forceFill(['is_active' => false])->save();
        $this->assertSame(100000, Offers::from($ids)[(string) $wash->id]);
    }

    public function test_free_times(): void
    {
        $item = $this->serviceItem();
        $p = $this->provider([[$item, [800, 900]]], ['week' => [0 => ['09-11', '11-13', '18-20'], 1 => ['09-11', '14-16']]]);

        // 8:00 with two hours before a slot: 11 is the first of today.
        $this->assertSame(['11-13', '18-20'], Availability::free($p, '2026-12-27'));
        $this->assertSame(['09-11', '14-16'], Availability::free($p, '2026-12-28'));
        $this->assertSame([], Availability::free($p, '2026-12-29'));
        $this->assertSame(['day' => '2026-12-27', 'slot' => '11-13'], Availability::next($p));

        // Exactly two hours before is still in time, a minute later is not; the days are those of Bangladesh.
        $this->travelTo(Carbon::parse('2026-12-27 09:00', 'Asia/Dhaka'));
        $this->assertTrue(Availability::isFree($p, '2026-12-27', '11-13'));
        $this->travelTo(Carbon::parse('2026-12-27 09:01', 'Asia/Dhaka'));
        $this->assertFalse(Availability::isFree($p, '2026-12-27', '11-13'));
        $this->travelTo(Carbon::parse('2026-12-28 01:00', 'Asia/Dhaka'));
        $this->assertSame([], Availability::free($p, '2026-12-27'));
        $this->assertSame(['09-11', '14-16'], Availability::free($p, '2026-12-28'));

        // Bookings that wait or are confirmed take a place, the others do not.
        $gone = $this->booking($p, $item, '2026-12-28', '09-11', ServiceBooking::PICK);
        $this->assertTrue(Availability::isFree($p, '2026-12-28', '09-11'));
        $gone->forceFill(['state' => ServiceBooking::REQUESTED])->save();
        $this->assertFalse(Availability::isFree($p, '2026-12-28', '09-11'));
        $this->assertFalse(Availability::hasRoom($p, '2026-12-28', '09-11'));
        $this->assertTrue(Availability::hasRoom($p, '2026-12-28', '09-11', (string) $gone->id));

        // Days off: some slots, then the whole day.
        Providers::setDayOff($p, '2026-12-28', ['14-16'], null);
        $this->assertSame([], Availability::free($p, '2026-12-28'));
        $this->assertSame(['day' => '2027-01-03', 'slot' => '09-11'], Availability::next($p));
        Providers::setDayOff($p, '2027-01-03', null, null);
        $this->assertSame(['day' => '2027-01-04', 'slot' => '09-11'], Availability::next($p));

        // A slot the admin took out of the list cannot be picked, though it stands in the week.
        ServiceSettings::fake(['slots' => ['14-16'], 'days_ahead' => 7]);
        $this->assertSame(['14-16'], Availability::free($p, '2027-01-04'));
        $this->assertSame([], Availability::free($p, '2027-01-11'));
        Providers::setWeek($p, []);
        $this->assertNull(Availability::next($p->refresh()));
    }
}
