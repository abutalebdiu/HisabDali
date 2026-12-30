<?php

namespace App\Modules\GarageReminders\Tests;

use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageReminders\Support\GarageSms;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M84 What a garage tells whom: papers of a new owner, SMS to who has his vehicle back or is out of the list. Added by hand (batch 47, review). */
class GaragePrivacyReviewTest extends TestCase
{
    use RefreshDatabase, ReminderSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReminders();
    }

    /** A vehicle without a number is called by a name in own words, and that often names the owner of that time. */
    public function test_the_papers_of_a_new_owner_do_not_name_the_one_before(): void
    {
        $job = $this->readyJob(['reg_no' => null, 'name' => 'সাদা পিকআপ, রহিম ভাই', 'kind' => 'pickup', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '+8801711556601']);
        $first = $this->bill($job, ['deliver' => true]);
        $this->get(route('panel.garage_bills.paper', $first))->assertOk()->assertSee('সাদা পিকআপ, রহিম ভাই');

        $v = $job->vehicle;
        $this->clock('2027-01-10 10:00');
        Vehicles::changeOwner($v, ['owner_name' => 'সেলিম রেজা', 'mobile' => '+8801911556603'], null, $this->by);
        $new = $this->job(['vehicle_id' => (string) $v->getKey(), 'km' => null]);
        $this->labour($new, 200, 'তেল বদল');
        $this->assertSame('সেলিম রেজা', $new->party->name);

        foreach (['panel.garage_vehicles.history' => $v, 'panel.garage_jobs.slip' => $new, 'panel.garage_jobs.estimate' => $new, 'panel.garage_bills.draft' => $new] as $route => $of) {
            $body = preg_replace('/<a class="alt".*?<\/a>/su', '', (string) $this->get(route($route, $of))->assertOk()->getContent());
            $this->assertStringNotContainsString('রহিম', $body, $route);
            $this->assertStringContainsString(__('garage_vehicles.options.kind.pickup'), $body, $route);
        }

        // The text he is sent, too; in the garage everybody still calls it by its name.
        $page = (string) $this->get(route('panel.garage_jobs.show', $new))->assertOk()->assertSee('সাদা পিকআপ, রহিম ভাই')->getContent();
        preg_match('/<p class="mt-2 select-all[^>]*>(.*?)<\/p>/su', $page, $text);
        $this->assertStringNotContainsString('রহিম', $text[1] ?? 'রহিম');

        $this->ready($new);
        $bill = $this->bill($new->refresh());
        $body = preg_replace('/<a class="alt".*?<\/a>/su', '', (string) $this->get(route('panel.garage_bills.paper', $bill))->assertOk()->getContent());
        $this->assertStringNotContainsString('রহিম', $body);
    }

    /** The bill is taken back to put it right: the customer has had his vehicle since yesterday. */
    public function test_no_sms_that_it_is_ready_to_who_has_it_back_already(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->labour($this->job, 300);
        $job = $this->ready($this->job);
        $bill = $this->bill($job, ['deliver' => true]);
        $this->clock('2026-12-27 10:00');
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_ready'));

        JobMoney::undo($bill, 'দাম ভুল ছিল', $this->by);
        $this->assertSame(GarageJob::READY, $job->refresh()->state);
        $this->clock('2026-12-27 10:30');
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_ready'), 'the vehicle went home yesterday');
    }

    public function test_no_sms_to_a_customer_who_was_put_away(): void
    {
        $this->smsOn();
        $this->agrees();
        $this->labour($this->job, 300);
        $this->ready($this->job);
        $this->rahim->forceFill(['status' => Party::ARCHIVED])->save();
        $this->clock('2026-12-26 12:00');
        GarageSms::run();
        $this->assertSame([], $this->sent('garage_ready'));
        $this->get(route('panel.garage_jobs.show', $this->job))->assertOk();

        $this->rahim->forceFill(['status' => Party::ACTIVE])->save();
        GarageSms::run();
        $this->assertCount(1, $this->sent('garage_ready'));
    }
}
