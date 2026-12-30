<?php

namespace App\Modules\GarageReminders\Tests;

use App\Models\BusinessModule;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageReminders\Support\GarageSms;
use App\Modules\GarageReminders\Support\Reminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.05 The pages of next services: writing one from the vehicle, the lists, done and left out, who may what, no number of a customer where it may not be, both languages. Added by hand (batch 47). */
class ReminderPagesTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReminders();
    }

    public function test_written_from_the_vehicle_in_bangla_digits_changed_done_and_back(): void
    {
        $this->clean($this->get('/panel/garage_vehicles/'.$this->vehicle->getKey()))->assertSee('/panel/garage_reminders/create?vehicle='.$this->vehicle->getKey(), false);
        $this->clean($this->get('/panel/garage_reminders/create'))->assertSee(__('garage_reminders.pick.title'));
        $this->clean($this->get('/panel/garage_reminders/create?q=রহিম'))->assertSee('vehicle='.$this->vehicle->getKey(), false);
        $this->clean($this->get('/panel/garage_reminders/create?q=নেই'))->assertSee(__('garage_reminders.pick.none'));
        $form = '/panel/garage_reminders/create?vehicle='.$this->vehicle->getKey();
        $this->clean($this->get($form))->assertSee('১২,০০০');
        $data = ['vehicle_id' => (string) $this->vehicle->getKey(), 'form_key' => (string) Str::uuid(), 'work' => 'ইঞ্জিন অয়েল বদল', 'days' => '৬০', 'km' => '১,০০০'];
        $this->from($form)->post('/panel/garage_reminders', ['days' => 'x', 'work' => ['y']] + $data)->assertSessionHasErrors(['days', 'work']);
        $this->clean($this->get($form));
        $this->post('/panel/garage_reminders', ['days' => '', 'km' => ''] + $data)->assertSessionHasErrors('days');
        $this->post('/panel/garage_reminders', $data)->assertSessionHasNoErrors();
        $row = GarageReminder::query()->sole();
        $page = '/panel/garage_reminders/'.$row->getKey();
        $this->assertSame(['2027-02-24', 13000], [$row->due_on->toDateString(), $row->due_km]);
        $this->clean($this->get($page))->assertSee('ইঞ্জিন অয়েল বদল')->assertSee('আর ১,০০০ কিমি');
        $this->put($page, ['form_key' => (string) Str::uuid(), 'work' => 'তেল', 'on' => '2026-12-28', 'at_km' => '১৩,৫০০'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-28', 13500], [$row->refresh()->due_on->toDateString(), $row->due_km]);
        $this->clean($this->get('/panel/garage_reminders'))->assertSee('তেল');
        foreach (['month', 'km'] as $tab) {
            $this->clean($this->get('/panel/garage_reminders?tab='.$tab))->assertSee('তেল');
        }
        $this->clean($this->get('/panel/garage_reminders?tab=over'))->assertSee(__('garage_reminders.none.over'));
        // It has passed: the other facts can still be changed.
        $this->clock('2027-01-02 11:00');
        $this->put($page, ['form_key' => (string) Str::uuid(), 'work' => 'তেল ও ফিল্টার', 'on' => '2026-12-28', 'at_km' => '13500'])->assertSessionHasNoErrors();
        $this->clean($this->get('/panel/garage_reminders?tab=over'))->assertSee('তেল ও ফিল্টার');
        $this->post($page.'/close', ['state' => 'open'])->assertSessionHasErrors('state');
        $this->post($page.'/close', ['state' => 'done'])->assertSessionHas('success');
        $this->post($page.'/close', ['state' => 'done'])->assertSessionHas('error');
        $this->clean($this->get('/panel/garage_reminders?tab=closed'))->assertSee('তেল ও ফিল্টার');
        $this->clean($this->get($page));
        $this->post($page.'/reopen')->assertSessionHas('success');
        $this->assertSame('open', $row->refresh()->state);
        $this->assertSame(0, DB::table('audit_logs')->where('summary', 'like', '%'.substr((string) $this->rahim->mobile, 4).'%')->count());
    }

    public function test_every_page_in_english(): void
    {
        $row = $this->remind(['days' => 3, 'km' => 100]);
        $this->smsOn();
        $this->withSession(['locale' => 'en']);

        foreach (['', '?tab=month', '?tab=over', '?tab=km', '?tab=closed', '/create', '/create?vehicle='.$this->vehicle->getKey(), '/'.$row->getKey()] as $url) {
            $this->clean($this->get('/panel/garage_reminders'.$url))->assertDontSee('garage_sms.');
        }

        $this->clean($this->get('/panel/garage_sms'))->assertDontSee('garage_sms.')->assertSee('SMS when the vehicle is ready');
        $this->clean($this->get('/panel/garage_vehicles/'.$this->vehicle->getKey()))->assertSee('Next service');
    }

    public function test_who_may_what_and_no_number_where_it_may_not_be(): void
    {
        $row = $this->remind(['days' => 3]);
        $page = '/panel/garage_reminders/'.$row->getKey();
        $mobile = (string) $this->rahim->mobile;
        $this->get('/panel/garage_reminders')->assertOk()->assertSee('tel:'.$mobile, false);
        $this->only(['service.garage.reminder.view']);
        $this->get('/panel/garage_reminders')->assertOk()->assertSee('রহিম')->assertDontSee(substr($mobile, 4));
        $this->get($page)->assertOk()->assertDontSee(substr($mobile, 4))->assertDontSee('/close', false);

        foreach ([['post', $page.'/close'], ['post', $page.'/reopen'], ['post', $page.'/told'], ['post', $page.'/sms'], ['put', $page], ['post', '/panel/garage_reminders'], ['get', '/panel/garage_reminders/create'], ['get', '/panel/garage_sms'], ['put', '/panel/garage_sms'], ['post', '/panel/garage_sms/consent/'.$this->rahim->getKey()]] as [$how, $url]) {
            $this->{$how}($url)->assertForbidden();
        }

        // The front desk calls and writes, but an SMS costs money.
        $this->only(['service.garage.reminder.view', 'service.garage.job.record']);
        $this->get('/panel/garage_reminders/create')->assertOk();
        $this->get('/panel/garage_reminders')->assertOk()->assertSee('tel:'.$mobile, false);
        $this->post($page.'/sms')->assertForbidden();
        $this->post($page.'/told')->assertSessionHas('success');
        $this->assertNotNull($row->refresh()->told_at);
        $this->get('/panel/garage_reminders')->assertSee(__('garage_reminders.told.told'));
        $this->delete($page.'/told')->assertSessionHas('success');
        $this->assertNull($row->refresh()->told_at);
        $this->only(['service.garage.job.view']);
        $this->get('/panel/garage_reminders')->assertForbidden();

        $other = $this->signInOwner('garage')['business'];
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M84'], ['enabled' => true]);
        $this->freshAccess();
        $this->get('/panel/garage_reminders?tab=month')->assertOk()->assertDontSee('রহিম');
        $this->get($page)->assertNotFound();
        $this->post($page.'/close', ['state' => 'done'])->assertNotFound();
        $this->post('/panel/garage_reminders', ['vehicle_id' => (string) $this->vehicle->getKey(), 'form_key' => (string) Str::uuid(), 'work' => 'x', 'days' => 3])->assertSessionHas('error');
        $this->post('/panel/garage_sms/consent/'.$this->rahim->getKey(), ['yes' => 1])->assertNotFound();
    }

    public function test_the_lists_do_not_ask_more_for_more_rows(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/panel/garage_reminders?tab=km')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->remind(['at_km' => 13000]);
        $count();
        $one = $count();

        foreach (range(1, 5) as $n) {
            Reminders::write($this->job()->vehicle, ['work' => 'নমুনা '.$n, 'at_km' => 13000 + $n], $this->by);
        }

        $this->assertLessThanOrEqual($one + 1, $count());
    }

    public function test_the_owner_deletes_the_account(): void
    {
        $this->remind(['days' => 3]);
        $this->agrees();
        DB::table('businesses')->where('id', $this->garage->getKey())->update(['status' => 'closed']);
        GarageSms::forget($this->by);
        Reminders::forget($this->by);
        $this->assertDatabaseCount('garage_reminders', 0);
        $this->assertDatabaseCount('garage_consents', 0);
    }
}
