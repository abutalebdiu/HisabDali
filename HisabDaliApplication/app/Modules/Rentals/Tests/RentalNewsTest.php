<?php

namespace App\Modules\Rentals\Tests;

use App\Models\Document;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\Drivers\Support\Drivers;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Rentals\Support\RentalNews;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Rentals\Support\Warnings;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** M39.01 Notices in the app, and what is said before a vehicle goes out. Added by hand (batch 24). */
class RentalNewsTest extends TestCase
{
    use RefreshDatabase;
    use RentalTestSetup;

    public function test_tomorrow_is_told_once_in_the_evening(): void
    {
        $this->booking(['from_at' => $this->at('2026-12-25 09:00'), 'to_at' => $this->at('2026-12-25 20:00')]);
        $second = $this->vehicle('ঢাকা মেট্রো গ ৯৯-৯৯৯৯');
        $this->booking(['asset_id' => (string) $second->getKey(), 'from_at' => $this->at('2026-12-25 00:00'), 'to_at' => $this->at('2026-12-25 05:00')]);
        $this->booking(['from_at' => $this->at('2026-12-26 00:00'), 'to_at' => $this->at('2026-12-26 05:00')]);
        $this->clock('2026-12-24 17:45');
        $this->assertSame(['tomorrow' => 0, 'late' => 0], RentalNews::run());
        $this->clock('2026-12-24 18:00');
        $this->assertSame(['tomorrow' => 1, 'late' => 0], RentalNews::run());
        $this->assertSame(['tomorrow' => 0, 'late' => 0], RentalNews::run());
        $told = $this->told();
        $this->assertCount(1, $told);
        $this->assertStringContainsString('২', $told[0]->title);
        $this->assertStringContainsString('১২-৩৪৫৬', Display::digits($told[0]->body));
    }

    public function test_a_late_vehicle_is_told_once_by_day_and_again_after_a_new_time(): void
    {
        $rental = $this->booking(['to_at' => $this->at('2026-12-24 21:50')]);
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $this->clock('2026-12-24 23:00');
        $this->assertSame(0, RentalNews::run()['late'], 'nobody is woken');
        $this->clock('2026-12-25 07:00');
        $this->assertSame(1, RentalNews::run()['late']);
        $this->assertSame(0, RentalNews::run()['late']);
        Bookings::prolong($rental, $this->at('2026-12-25 12:00'), 600000, null, null);
        $this->clock('2026-12-25 12:29');
        $this->assertSame(0, RentalNews::run()['late']);
        $this->clock('2026-12-25 12:30');
        $this->assertSame(1, RentalNews::run()['late']);
        $this->assertCount(2, $this->told());
        $this->assertStringContainsString(route('panel.rentals.show', $rental, false), (string) $this->told()[0]->url);
    }

    public function test_none_when_the_business_wants_none(): void
    {
        RentalSettings::save($this->business, ['notice' => 0]);
        $this->booking(['from_at' => $this->at('2026-12-25 09:00'), 'to_at' => $this->at('2026-12-25 20:00')]);
        $this->clock('2026-12-24 19:00');
        $this->assertSame(['tomorrow' => 0, 'late' => 0], RentalNews::run());
        $this->assertCount(0, $this->told());
    }

    public function test_what_is_said_before_it_goes_out(): void
    {
        [$from, $to] = [$this->at('2026-12-26 09:00'), $this->at('2026-12-27 20:00')];
        $of = fn ($driver = null) => implode("\n", Warnings::of($this->business->fresh(), $this->car, $from, $to, $driver));
        $papers = $of();
        $this->assertStringContainsString(__('rentals.warnings.paper_missing', ['paper' => Document::kindLabel('fitness')]), $papers);

        $driver = Drivers::create($this->business, ['name' => 'রহিম', 'mobile' => null, 'joined_on' => '2026-01-01', 'licence_ends_on' => '2026-12-26', 'agreed' => true], [], (string) $this->user->getKey());
        Duties::give($this->business, ['asset_id' => (string) $this->car->getKey(), 'driver_id' => (string) $driver->getKey(), 'shift' => 'full', 'from_on' => '2026-12-01'], (string) $this->user->getKey());
        $this->assertStringContainsString(__('rentals.warnings.duties', ['name' => 'রহিম', 'count' => '২']), $of());

        (new AssetService)->forceFill(['business_id' => $this->business->getKey(), 'asset_id' => $this->car->getKey(), 'name' => 'মবিল বদল', 'next_on' => '2026-12-27', 'start_on' => '2026-12-01', 'every_n' => 1, 'every_unit' => 'month'])->save();
        $this->assertStringContainsString('মবিল বদল', $of());

        // The driver of the rental is on another one, and his licence ends before.
        $other = $this->vehicle('ঢাকা মেট্রো গ ৯৯-৯৯৯৯');
        $taken = $this->booking(['asset_id' => (string) $other->getKey(), 'with_driver' => true, 'driver_id' => (string) $driver->getKey(), 'from_at' => $this->at('2026-12-27 09:00'), 'to_at' => $this->at('2026-12-27 12:00')]);
        $said = $of($driver);
        $this->assertStringContainsString(Display::digits($taken->code()), $said);
        $this->assertStringContainsString(__('rentals.warnings.licence', ['name' => 'রহিম', 'day' => '২৬-১২-২০২৬']), $said);

        // Said, not refused.
        $rental = $this->booking(['from_at' => $from, 'to_at' => $to]);
        $this->get(route('panel.rentals.show', $rental))->assertOk()->assertSee(__('rentals.warnings.title'));
    }

    /** @return Collection<int, Notification> */
    private function told(): Collection
    {
        return Notification::query()->where('type', 'rental.due')->where('channel', Notification::IN_APP)->orderByDesc('created_at')->get();
    }
}
