<?php

namespace App\Modules\VehicleIncidents\Tests;

use App\Models\User;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\Notifications\Models\Notification;
use App\Modules\VehicleIncidents\Database\Seeders\VehicleIncidentDemoSeeder;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M37.06 A driver who may see the own account (M38.06) hears of his part of an accident in the app; nobody else does. Added by hand (batch 24). */
class DriverNewsTest extends TestCase
{
    use IncidentTestSetup, RefreshDatabase;

    public function test_only_a_driver_who_sees_the_own_account_is_told(): void
    {
        [$owner, $business, $driver, $duty] = $this->ready(700, '+8801711223344');
        $user = User::factory()->create(['mobile' => '+8801711223344', 'mobile_verified_at' => now()]);
        $incident = $this->incident($business, $duty);
        $this->post(route('panel.vehicle_incidents.cost', $incident), $this->costForm($business, '1000'))->assertSessionHasNoErrors();
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('100'))->assertSessionHasNoErrors();
        $told = fn () => Notification::query()->withoutGlobalScopes()->where('type', 'transport.driver_share')->where('channel', Notification::IN_APP)->orderBy('created_at')->orderBy('id')->get();
        $this->assertCount(0, $told());

        // The business opens it, he agrees, the business says it is him.
        $view = DriverViews::open($driver, (string) $owner->id);
        DriverViews::answer($user, (string) $view->getKey(), true);
        DriverViews::confirm($driver, (string) $view->getKey(), (string) $owner->id);
        $this->asMember($owner, $business);
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('250'))->assertSessionHasNoErrors();
        $this->assertSame([[(string) $user->id, null, '/account/driver_accounts']], $told()->map(fn ($n) => [(string) $n->user_id, $n->business_id, $n->url])->all());
        $this->assertStringContainsString('দুর্ঘটনা', $told()[0]->body);
        // No sum on the screen of a phone.
        $this->assertStringNotContainsString('২৫০', $told()[0]->title.$told()[0]->body);

        $this->post(route('panel.vehicle_incidents.money.reverse', [$incident, $this->lastMoney('share')]), ['reason' => 'মালিক মাফ করেছেন'])->assertSessionHasNoErrors();
        $this->assertCount(2, $told());
        $this->assertStringContainsString('বাদ দিয়েছে', $told()[1]->body);
        DriverViews::close($driver, 'business', (string) $owner->id);
        $this->post(route('panel.vehicle_incidents.share', $incident), $this->shareForm('50'))->assertSessionHasNoErrors();
        $this->assertCount(2, $told());
    }

    public function test_the_demo_rows_can_be_filled(): void
    {
        [, $business, $driver] = $this->ready();
        $this->vehicle($business, 'ঢাকা থ ২২-২২২২');
        VehicleIncidentDemoSeeder::fill($business);
        VehicleIncidentDemoSeeder::fill($business);
        $this->assertSame([2, 100000, 350000], [VehicleIncident::query()->count(), -$this->book($business, '5960'), $this->book($business, '5955')]);
        $this->assertGreaterThanOrEqual(100000, $this->owes($business, $driver));
    }
}
