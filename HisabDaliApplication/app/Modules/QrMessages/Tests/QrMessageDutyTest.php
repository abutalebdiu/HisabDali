<?php

namespace App\Modules\QrMessages\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Modules\QrMessages\Support\QrSender;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vehicles\Tests\VehicleTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M35.04 with M37.03: a complaint about a vehicle beside who was on duty that day. 2026-12-22 is a Tuesday. Added by hand (batch 23). */
class QrMessageDutyTest extends TestCase
{
    use RefreshDatabase, VehicleTestSetup;

    private User $user;

    private Business $business;

    private Asset $cng;

    protected function setUp(): void
    {
        parent::setUp();
        QrMessageSettings::fake();
        $this->clockAt('2026-12-22 12:00');
        [$this->user, $this->business] = $this->owner();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M35'], ['enabled' => true]);
        ModuleSwitch::flush();
        $this->cng = $this->vehicle($this->business);
    }

    protected function tearDown(): void
    {
        QrMessageSettings::fake(null);
        parent::tearDown();
    }

    private function complaint(string $topic = 'complaint', string $day = '2026-12-21'): QrMessage
    {
        $code = QrCodes::messages(QrCodes::make($this->business, $this->cng, (string) $this->user->id), true);

        return QrMessages::byLink(QrMessages::send($code, ['topic' => $topic, 'body' => 'খুব জোরে চালাচ্ছিল', 'happened_on' => $day, 'link' => QrMessages::newLink()], null, new QrSender(null, null)));
    }

    public function test_who_was_on_duty_that_day_and_the_night_before(): void
    {
        $this->duty($this->cng, $this->licensed($this->business, 'দিনের রহিম'), 'day', '2026-12-01');
        $this->duty($this->cng, $this->licensed($this->business, 'রাতের করিম'), 'night', '2026-12-01', ['to_on' => '2026-12-20']);
        $this->duty($this->vehicle($this->business, 'ঢাকা থ ১১-৯৯৯৯'), $this->licensed($this->business, 'অন্য গাড়ির সেলিম'), 'full', '2026-12-01');

        $this->get(route('panel.qr_messages.show', $this->complaint()->id))->assertOk()->assertSee(__('qr_messages.panel.duty'))->assertSee('দিনের রহিম')->assertSee('রাতের করিম')
            ->assertSee(__('qr_messages.panel.night_before'))->assertDontSee('অন্য গাড়ির সেলিম')->assertSee(__('qr_messages.panel.duty_help'));
        // Two days after the last night: only the day driver.
        $this->get(route('panel.qr_messages.show', $this->complaint(day: '2026-12-22')->id))->assertOk()->assertSee('দিনের রহিম')->assertDontSee('রাতের করিম');
        // Before anybody was on duty; and something that is no complaint.
        $this->get(route('panel.qr_messages.show', $this->complaint(day: '2026-11-25')->id))->assertOk()->assertSee(__('qr_messages.panel.duty_none'));
        $this->get(route('panel.qr_messages.show', $this->complaint('lights')->id))->assertOk()->assertDontSee(__('qr_messages.panel.duty'));
    }

    public function test_only_for_those_who_see_duties_and_while_the_module_is_on(): void
    {
        $this->duty($this->cng, $this->licensed($this->business, 'দিনের রহিম'), 'day', '2026-12-01');
        $message = $this->complaint();
        $staff = $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertSee('দিনের রহিম');
        $role = Membership::withoutGlobalScope('business')->where('user_id', $staff->id)->sole()->role;
        $role->permissions()->where('permission', 'transport.vehicle.duty.view')->delete();
        $this->freshAccess();
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertDontSee('দিনের রহিম')->assertDontSee(__('qr_messages.panel.duty'));

        $this->asMember($this->user, $this->business);
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->id, 'module' => 'M37'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->get(route('panel.qr_messages.show', $message->id))->assertOk()->assertDontSee('দিনের রহিম');
    }
}
