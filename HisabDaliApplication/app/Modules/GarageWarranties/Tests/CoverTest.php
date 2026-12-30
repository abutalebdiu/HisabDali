<?php

namespace App\Modules\GarageWarranties\Tests;

use App\Models\BusinessModule;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageWarranties\Models\GarageWarranty;
use App\Modules\GarageWarranties\Models\GarageWarrantyTerm;
use App\Modules\GarageWarranties\Support\Cover;
use App\Modules\GarageWarranties\Support\Terms;
use App\Modules\GarageWarranties\Support\WarrantyException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** M84.05 The warranty said at a bill: for the job or a line, days and km, what still runs, the owner's usual ones, the bill taken back, changed later. Added by hand (batch 47). */
class CoverTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    /** @return list<string> */
    private function running(GarageJob $job, string $day, ?int $km): array
    {
        return Cover::running($job->vehicle, $day, $km)->map(fn (GarageWarranty $w) => $w->workText())->all();
    }

    public function test_said_for_the_job_and_for_a_line_and_the_first_of_day_and_km_ends_it(): void
    {
        $job = $this->job();
        $line = $this->labour($job, 300);
        $this->part($job);
        $this->ready($job);
        $this->bill($job->refresh(), ['warranty' => ['all' => ['days' => '30', 'km' => '', 'covers' => 'labour'], (string) $line->getKey() => ['days' => 90, 'km' => 3000, 'covers' => 'labour_parts', 'words' => 'পানি ঢুকলে নেই'], 'x' => ['days' => 9]]]);
        $this->assertDatabaseCount('garage_warranties', 2);
        $this->assertDatabaseHas('garage_warranties', ['job_id' => $job->getKey(), 'job_line_id' => $line->getKey(), 'whole' => false, 'name' => 'ব্রেক ঠিক করা', 'starts_on' => '2026-12-26', 'start_km' => 12000, 'until_on' => '2027-03-26', 'until_km' => 15000, 'covers' => 'labour_parts', 'state' => 'stands']);
        $this->assertDatabaseHas('garage_warranties', ['job_id' => $job->getKey(), 'whole' => true, 'until_on' => '2027-01-25', 'until_km' => null, 'covers' => 'labour']);

        // Both run; the job for 30 days, the line until its day or its km.
        $this->assertCount(2, $this->running($job, '2027-01-25', 14000));
        $this->assertSame(['ব্রেক ঠিক করা'], $this->running($job, '2027-01-26', 15000));
        $this->assertSame([], $this->running($job, '2027-01-26', 15001));
        $this->assertSame([], $this->running($job, '2027-03-27', 12500));
        // Without km the last reading counts.
        $this->assertCount(1, $this->running($job, '2027-02-01', null));

        // The words for the paper of the customer: no promise, no sum.
        $words = Cover::words($job);
        $this->assertSame('পুরো কাজ: ২৫-০১-২০২৭ পর্যন্ত। শুধু মজুরি', $words[0]);
        $this->assertSame('ব্রেক ঠিক করা: ২৬-০৩-২০২৭ বা ১৫,০০০ কিমি পর্যন্ত, যেটা আগে আসে। মজুরি ও পার্টস। পানি ঢুকলে নেই', $words[1]);
    }

    public function test_km_need_a_meter_and_nothing_written_is_no_warranty(): void
    {
        $job = $this->readyJob(['km' => null]);

        try {
            $this->bill($job, ['warranty' => ['all' => ['km' => 500]]]);
            $this->fail('km without a meter');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warranty.all.km', $e->errors());
        }

        $this->assertDatabaseCount('garage_bills', 0);
        $this->bill($job->refresh(), ['warranty' => ['all' => ['days' => null, 'km' => null, 'covers' => 'labour', 'words' => 'কথা']]]);
        $this->assertDatabaseCount('garage_warranties', 0);
        $this->assertSame([], Cover::words($job));
    }

    public function test_the_usual_ones_of_the_owner_are_filled_in_and_nothing_else(): void
    {
        $job = $this->job();
        $line = $this->labour($job, 300, 'ব্রেক  ঠিক করা');
        $other = $this->labour($job, 100, 'তেল বদল');
        $empty = Cover::form($job->refresh());
        $this->assertFalse($empty['open']);
        $this->assertNull($empty['all']['days']);
        Terms::save($this->garage, null, ['name' => 'ব্রেক ঠিক করা', 'days' => 45, 'km' => 1000, 'covers' => 'labour_parts', 'words' => null]);
        $form = Cover::form($job);
        $this->assertTrue($form['open']);
        $this->assertSame(['id' => (string) $line->getKey(), 'name' => $line->name, 'days' => 45, 'km' => 1000, 'covers' => 'labour_parts', 'words' => null], $form['lines'][0]);
        $this->assertSame([(string) $other->getKey(), null], [$form['lines'][1]['id'], $form['lines'][1]['days']]);
        // The owner's list changes: what was said before stays.
        $this->ready($job);
        $this->bill($job->refresh(), ['warranty' => [(string) $line->getKey() => ['days' => 45, 'covers' => 'labour']]]);
        Terms::save($this->garage, GarageWarrantyTerm::query()->sole(), ['name' => 'ব্রেক ঠিক করা', 'days' => 5, 'km' => null, 'covers' => 'labour']);
        $this->assertDatabaseHas('garage_warranties', ['until_on' => '2027-02-09']);
    }

    public function test_the_bill_taken_back_takes_the_warranty_with_it_and_a_new_bill_starts_with_the_same_words(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job, ['warranty' => ['all' => ['days' => 30, 'km' => 2000, 'covers' => 'labour']]]);
        JobMoney::undo($bill, 'ভুল হয়েছিল', $this->by);
        $this->assertDatabaseHas('garage_warranties', ['bill_id' => $bill->getKey(), 'state' => 'gone']);
        $this->assertSame([], $this->running($job, '2026-12-27', 12000));
        $form = Cover::form($job->refresh());
        $this->assertSame([30, 2000], [$form['all']['days'], $form['all']['km']]);
        $this->bill($job, ['warranty' => ['all' => ['days' => 10, 'covers' => 'labour']]]);
        $this->assertCount(1, $this->running($job, '2027-01-05', 12000));
        $this->assertCount(0, $this->running($job, '2027-01-06', 12000));
    }

    public function test_changed_or_forgotten_at_the_bill(): void
    {
        $job = $this->readyJob();
        $bill = $this->bill($job);
        $url = '/panel/garage_warranties/bill/'.$bill->getKey();
        $this->clean($this->get($url))->assertSee(__('garage_warranties.bill.all'));
        $this->put($url, ['warranty' => ['all' => ['days' => '৬০', 'km' => '২,৫০০', 'covers' => 'labour_parts', 'words' => 'নমুনা']]])->assertRedirect('/panel/garage_warranties');
        $this->assertDatabaseHas('garage_warranties', ['bill_id' => $bill->getKey(), 'until_on' => '2027-02-24', 'until_km' => 14500, 'created_by' => $this->by]);
        $this->clean($this->get('/panel/garage_warranties'))->assertSee('ঢাকা মেট্রো-ল')->assertSee('১৪,৫০০');
        $this->clean($this->get('/panel/garage_warranties?tab=over'))->assertDontSee('১৪,৫০০');
        $this->clean($this->get('/panel/garage_warranties?q=ল+১১-২২'))->assertSee('১৪,৫০০');
        $this->clean($this->get('/panel/garage_warranties?q=কেউ+না'))->assertSee(__('garage_warranties.none.found'));
        // Refused values come back into the form, a list where one value belongs too.
        $this->put($url, ['warranty' => ['all' => ['days' => 'অনেক']]])->assertSessionHasErrors('warranty.all.days');
        $this->from($url)->put($url, ['warranty' => ['all' => ['days' => ['1'], 'covers' => ['x']]]])->assertRedirect($url);
        $this->clean($this->get($url));
        // Emptied: it goes, and can be written again.
        $this->put($url, ['warranty' => ['all' => ['days' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([], $this->running($job, '2026-12-27', 12000));
        $this->put($url, ['warranty' => ['all' => ['days' => '7']]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('garage_warranties', 1);
        $this->clock('2027-01-10 11:00');
        $this->clean($this->get('/panel/garage_warranties?tab=over'))->assertSee('ঢাকা মেট্রো-ল');
        JobMoney::undo($bill, 'ভুল হয়েছিল', $this->by);
        $this->get($url)->assertNotFound();
        $this->expectException(WarrantyException::class);
        Cover::rewrite($bill, ['warranty' => []], $this->by);
    }

    public function test_the_whole_way_through_the_form_of_the_bill_in_bangla_and_english(): void
    {
        $job = $this->readyJob();
        $line = $job->lines->firstWhere('kind', 'labour');
        $this->get(route('panel.garage_bills.create', $job))->assertOk()->assertSee('warranty[all][days]', false)->assertSee('reminder[rows][0][work]', false);
        $this->post(route('panel.garage_bills.store', $job), ['form_key' => (string) Str::uuid(), 'rates' => [], 'warranty' => ['all' => ['days' => ''], (string) $line->getKey() => ['days' => '৩০', 'covers' => 'labour']], 'reminder' => ['rows' => [['work' => 'ইঞ্জিন অয়েল', 'days' => '৯০', 'on' => '', 'km' => '১,৫০০']]]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('garage_warranties', ['job_line_id' => $line->getKey(), 'until_on' => '2027-01-25']);
        $this->assertDatabaseHas('garage_reminders', ['job_id' => $job->getKey(), 'work' => 'ইঞ্জিন অয়েল', 'due_on' => '2027-03-26', 'due_km' => 13500, 'state' => 'open']);
        // The paper of the customer has both.
        $bill = GarageBill::query()->sole();
        $this->get(route('panel.garage_bills.show', $bill))->assertOk()->assertSee('২৫-০১-২০২৭')->assertSee('ইঞ্জিন অয়েল');
        $this->withSession(['locale' => 'en']);
        $this->clean($this->get(route('panel.garage_warranties.edit', $bill)))->assertSee('For the whole job');
        $this->clean($this->get('/panel/garage_warranties'))->assertSee('until 25-01-2027');
    }

    public function test_another_garage_and_somebody_without_the_key_see_nothing(): void
    {
        $bill = $this->bill($this->readyJob(), ['warranty' => ['all' => ['days' => 30, 'covers' => 'labour']]]);
        $url = '/panel/garage_warranties/bill/'.$bill->getKey();
        $this->only(['service.garage.reminder.view']);
        $this->get('/panel/garage_warranties')->assertOk()->assertDontSee($url)->assertDontSee('01711556');
        $this->get('/panel/garage_warranties/back')->assertOk();
        $this->get('/panel/garage_warranty_terms')->assertOk();
        $this->get('/panel/garage_warranty_terms/create')->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->put($url, ['warranty' => ['all' => ['days' => 1]]])->assertForbidden();
        $this->only(['service.garage.job.view']);
        $this->get('/panel/garage_warranties')->assertForbidden();
        $other = $this->signInOwner('garage')['business'];
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M84'], ['enabled' => true]);
        $this->freshAccess();
        $this->get($url)->assertNotFound();
        $this->get('/panel/garage_warranties')->assertOk()->assertDontSee('ঢাকা মেট্রো-ল');
        $this->assertSame(1, GarageVehicle::query()->withoutGlobalScope('business')->count());
    }
}
