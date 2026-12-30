<?php

namespace App\Modules\GarageJobs\Tests;

use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Events\GarageReady;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\GarageJobException;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Problems;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageJobs\Support\Works;
use App\Modules\GarageVehicles\Models\GarageVehicleReading;
use App\Modules\GarageVehicles\Support\GarageVehicleException;
use App\Modules\GarageVehicles\Support\Vehicles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/** M84.02 The way of a job card: taken in, estimate, the yes, the steps and back, handing back, calling off. Added by hand (batch 47). */
class JobsTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    /** @param \Closure(): mixed $do */
    private function no(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (GarageJobException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('garage_jobs.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    private function step(GarageJob $job): GarageJob
    {
        return Steps::step($job, $job->step, $this->by);
    }

    public function test_a_vehicle_is_taken_in_once(): void
    {
        $key = (string) Str::uuid();
        $job = $this->job(['form_key' => $key, 'problems' => ['ব্রেক ধরে না', ' ', 'স্টার্ট নেয় না'], 'inside' => 'হেলমেট', 'promised_on' => '2026-12-28']);
        $again = $this->job(['form_key' => $key]);
        $this->assertTrue($job->is($again));
        $this->assertSame([1, 'planned', 'taken', '2026-12-26', 2], [$job->serial, $job->state, $job->step, $job->takenOn(), $job->problems()->count()]);
        $this->assertSame((string) $job->getKey(), (string) $job->operation_id);
        $this->assertSame(['garage_job', 'planned'], [$job->operation->refresh()->operation_type, $job->operation->status]);
        $this->assertStringNotContainsString('রহিম', (string) $job->operation->title);
        $this->assertSame(12000, Vehicles::lastKm($job->vehicle));
        $this->assertSame(1, DB::table('garage_vehicles')->count());

        // The next one of the same vehicle has the next number; a meter that says less needs a word.
        $this->clock('2026-12-30 09:00');
        $next = fn (array $more = []) => Jobs::open($this->garage, $more + ['vehicle_id' => (string) $job->vehicle_id, 'km' => 11000, 'problems' => ['শব্দ করে'], 'form_key' => (string) Str::uuid()], $this->by);

        try {
            $next();
            $this->fail('km_less');
        } catch (GarageVehicleException $e) {
            $this->assertSame('km_less', $e->reason);
        }

        $second = $next(['km_ok' => true]);
        $this->assertSame([2, 11000, true], [$second->serial, Vehicles::lastKm($job->vehicle), Vehicles::lastReading($job->vehicle)->odd]);
        Jobs::change($second, ['km' => 13000, 'marks' => 'ট্যাংকে দাগ'], $this->by);
        $this->assertSame([13000, false, 2], [Vehicles::lastKm($job->vehicle), Vehicles::lastReading($job->vehicle)->odd, GarageVehicleReading::query()->count()]);

        $this->no('problem', fn () => $next(['problems' => ['  '], 'km' => 13000]));
        $this->no('promised_on', fn () => $next(['promised_on' => '2026-12-29', 'km' => 13000]));
        $this->no('taken_on', fn () => $next(['taken_on' => '2026-12-31', 'km' => 13000]));
        $this->no('vehicle', fn () => $next(['vehicle_id' => (string) Str::uuid()]));
        $this->assertSame(2, GarageJob::query()->count());
        $this->assertSame('2026-12-27 12:00', $next(['taken_on' => '2026-12-27', 'km' => null])->taken_at->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'));
    }

    public function test_no_work_without_the_customer_and_a_new_yes_for_more(): void
    {
        $job = $this->job();
        $this->labour($job, 300);
        $part = $this->part($job, '1.5');
        $this->assertSame([82500, 30000, 52500, 0], array_values(Lines::sums(Lines::of($job))), 'ব্রেক শু ৳350 × 1.5');
        $this->step($job);
        $this->step($job);
        $this->assertSame(['waiting_yes', 'planned'], [$job->step, $job->state]);
        $this->no('yes_first', fn () => $this->step($job));
        $this->no('how', fn () => Consents::give($job, ['how' => 'letter'], $this->by));
        $this->no('said_on', fn () => Consents::give($job, ['how' => 'phone', 'said_on' => '2026-12-25'], $this->by));

        $yes = Consents::give($job, ['how' => 'phone', 'said_by' => 'ড্রাইভার কামাল', 'start' => true], $this->by);
        $this->assertSame([82500, 82500, 'working', 'active'], [$yes->agreed_paisa, $yes->estimate_paisa, $job->step, $job->operation->refresh()->status]);
        $this->assertFalse(Consents::missing($job));

        // A bit more: asked again, unless the owner allows it.
        $more = $this->labour($job, 50, 'তেল বদল');
        $this->assertSame('added', $more->stage);
        $this->assertTrue(Consents::missing($job));
        Settings::save($this->garage, ['more_kind' => 'taka', 'more_value' => '49.99']);
        $this->assertTrue(Consents::missing($job));
        Settings::save($this->garage, ['more_kind' => 'taka', 'more_value' => '50']);
        $this->assertFalse(Consents::missing($job));
        // 6.06 percent of ৳825 is ৳49.995: cut to the paisa, so ৳50 is over it; 6.07 is enough.
        Settings::save($this->garage, ['more_kind' => 'percent', 'more_value' => '6.06']);
        $this->assertSame([87499, true], [Consents::limit($job), Consents::missing($job)]);
        Settings::save($this->garage, ['more_value' => '6.07']);
        $this->assertFalse(Consents::missing($job));
        Settings::save($this->garage, ['more_kind' => 'any', 'more_value' => '0']);
        Lines::drop($more);
        $this->assertFalse(Consents::missing($job));
        Lines::drop($more, true);
        Consents::give($job, ['how' => 'paper'], $this->by);
        $this->assertSame([82500, 87500], $job->consents()->pluck('agreed_paisa')->all());

        try {
            $yes->forceFill(['agreed_paisa' => 1])->save();
            $this->fail('A consent is never changed.');
        } catch (LogicException) {
            $this->assertSame(82500, $yes->refresh()->agreed_paisa);
        }

        // Without the rule nobody is asked.
        $free = $this->job();
        $this->labour($free, 900);
        Settings::save($this->garage, ['ask_yes' => 0]);
        $this->assertFalse(Consents::missing($free));
        $this->step($free);
        $this->assertSame('working', $this->step($free)->step);
        $this->assertNotNull($part->refresh());
    }

    public function test_one_press_on_and_one_press_back(): void
    {
        Event::fake([GarageReady::class]);
        $job = $this->job(['problems' => ['ব্রেক ধরে না', 'হর্ন বাজে না']]);
        $a = $this->labour($job, 300);
        $b = $this->labour($job, 100, 'হর্ন');
        Lines::done($a, true, $this->by);
        $done = $a->refresh()->done_at;
        Consents::give($job, ['how' => 'here', 'start' => true], $this->by);
        $this->no('wait_words', fn () => Steps::waitForParts($job, ' ', $this->by));
        Steps::waitForParts($job, 'হর্নের রিলে', $this->by);
        $this->assertSame(['waiting_parts', 'হর্নের রিলে'], [$job->step, $job->wait_words]);
        $this->no('moved', fn () => Steps::step($job, 'working', $this->by));
        $this->step($job);
        $this->assertSame(['working', null], [$job->step, $job->wait_words]);
        Steps::back($job);
        $this->assertSame(['waiting_parts', 'হর্নের রিলে'], [$job->step, $job->wait_words]);
        $this->step($job);

        [$first, $second] = $job->problems()->get()->all();
        $this->no('not_done_reason', fn () => Problems::write($second, ['state' => 'not_done']));
        Problems::write($second, ['state' => 'not_done', 'reason' => 'পার্টস নেই', 'found' => 'রিলে পোড়া']);
        $this->step($job);
        $this->assertSame(['ready', 'done', 'ready'], [$job->step, $job->outcome, $job->operation->refresh()->status]);
        $this->assertSame(['done', 'not_done'], [$first->refresh()->state, $second->refresh()->state]);
        $this->assertNotNull($b->refresh()->done_at);
        Event::assertDispatchedTimes(GarageReady::class, 1);

        Steps::back($job);
        $this->assertSame(['working', null, 'active'], [$job->step, $job->outcome, $job->operation->refresh()->status]);
        $this->assertSame(['open', 'not_done'], [$first->refresh()->state, $second->refresh()->state]);
        $this->assertNull($b->refresh()->done_at, 'what this press had said is taken back');
        $this->assertTrue($done->eq($a->refresh()->done_at), 'what was said before stays');

        for ($i = 0; $i < 4; $i++) {
            $job->step === 'taken' || Steps::back($job);
        }

        $this->assertSame(['taken', 'planned'], [$job->step, $job->state]);
        $this->no('nothing_back', fn () => Steps::back($job));
    }

    public function test_the_customer_does_not_want_the_work(): void
    {
        $job = $this->job();
        $labour = $this->labour($job, 5000);
        Settings::save($this->garage, ['look_words' => 'দেখার চার্জ']);
        Steps::refuse($job, 'খরচ বেশি', 20000, $this->by);
        $this->assertSame(['ready', 'refused', 'খরচ বেশি'], [$job->step, $job->outcome, $job->out_reason]);
        $this->assertSame([['দেখার চার্জ', 20000]], Lines::of($job)->map(fn ($l) => [$l->name, $l->price_paisa])->all());
        $this->assertFalse(Consents::missing($job));
        $this->assertTrue(Jobs::needsBill($job));
        $this->no('refused', fn () => $this->labour($job, 10));
        Steps::back($job);
        $this->assertSame([['ব্রেক ঠিক করা', 500000]], Lines::of($job)->map(fn ($l) => [$l->name, $l->price_paisa])->all());
        $this->assertSame(['taken', null], [$job->step, $job->outcome]);
        $this->assertSame('open', $job->problems()->first()->state);

        // Without a fee there is nothing to bill: it goes home as it came.
        Steps::refuse($job, null, null, $this->by);
        Jobs::deliver($job, null, $this->by, 'ছোট ভাই');
        $this->assertSame(['delivered', '2026-12-26', 'ছোট ভাই', 'delivered'], [$job->step, $job->delivered_on->toDateString(), $job->taken_by, $job->operation->refresh()->status]);
        Jobs::undeliver($job, $this->by);
        $this->assertSame(['ready', null, 'ready'], [$job->step, $job->delivered_on, $job->operation->refresh()->status]);
        $this->assertSame('dropped', $labour->refresh()->state);
    }

    public function test_it_goes_home_only_with_the_bill(): void
    {
        $job = $this->job();
        $this->labour($job, 300);
        $this->no('not_ready', fn () => Jobs::deliver($job, null, $this->by));
        $this->ready($job);
        $this->no('bill_first', fn () => Jobs::deliver($job, null, $this->by));
        $this->no('bill_first', fn () => $this->post(route('panel.garage_jobs.deliver', $job))->assertSessionHasErrors('form') && Jobs::deliver($job, null, $this->by));
        $bill = $this->bill($job);
        $this->no('billed', fn () => Steps::back($job));
        $this->no('billed', fn () => $this->labour($job, 10));
        $this->no('billed', fn () => Jobs::cancel($job, 'ভুলে খোলা', $this->by));
        $this->no('given_on', fn () => Jobs::deliver($job, '2026-12-27', $this->by));
        Jobs::deliver($job, null, $this->by);
        $this->assertSame('delivered', $job->step);
        $this->assertTrue($bill->refresh()->stands());

        // Work that came back: a card of its own from the first one.
        $this->clock('2027-01-06 10:00');
        $again = Jobs::open($this->garage, ['parent_id' => (string) $job->getKey(), 'free' => true, 'problems' => ['আবার শব্দ'], 'form_key' => (string) Str::uuid()], $this->by);
        $this->assertSame([(string) $job->getKey(), true, (string) $job->vehicle_id], [(string) $again->parent_id, $again->free, (string) $again->vehicle_id]);
        $this->labour($again, 300);
        $this->assertSame(0, Lines::estimate($again), 'labour under warranty costs nothing');
        $this->assertFalse(Consents::missing($again));
        $this->no('parent', fn () => Jobs::open($this->garage, ['parent_id' => (string) $again->getKey(), 'problems' => ['x'], 'form_key' => (string) Str::uuid()], $this->by));
        $this->no('no_parent', fn () => Jobs::warranty($this->job(), true, $this->by));
    }

    public function test_a_card_is_called_off_only_when_nothing_hangs_on_it(): void
    {
        $job = $this->job();
        $this->no('reason', fn () => Jobs::cancel($job, 'x', $this->by));
        JobMoney::take($job, ['form_key' => (string) Str::uuid(), 'amount' => '500', 'account_id' => $this->cash], $this->by);
        $this->no('advance', fn () => Jobs::cancel($job, 'ভুলে খোলা', $this->by));

        $other = $this->job();
        Jobs::cancel($other, 'ভুলে খোলা', $this->by);
        $this->assertSame(['cancelled', 'cancelled', 'cancelled'], [$other->state, $other->step, $other->operation->refresh()->status]);
        $this->assertNull(Vehicles::lastKm($other->vehicle), 'its meter goes too');
        $this->no('state', fn () => $this->labour($other, 10));

        $third = $this->job();
        $line = Lines::add($third, ['kind' => 'outside', 'name' => 'কার্বুরেটর', 'price_paisa' => 250000], $this->by);
        $this->buy([['line_id' => (string) $line->getKey(), 'cost_paisa' => 200000]]);
        $this->no('outside', fn () => Jobs::cancel($third, 'ভুলে খোলা', $this->by));
    }

    public function test_lines_take_their_price_from_the_list_and_keep_what_is_typed(): void
    {
        $work = Works::save($this->garage, null, ['name' => 'ইঞ্জিন অয়েল বদল', 'price_paisa' => 15000, 'kinds' => ['motorcycle']]);
        $job = $this->job(['works' => [(string) $work->getKey()]]);
        $line = Lines::of($job)->first();
        $this->assertSame(['ইঞ্জিন অয়েল বদল', 15000, 'estimate', (string) $work->getKey()], [$line->name, $line->price_paisa, $line->stage, (string) $line->work_id]);
        $part = $this->part($job, '২');
        $this->assertSame([35000, 70000, '2.000'], [$part->price_paisa, $part->total(), $part->qty]);
        $this->assertSame(['ব্রেক শু' => 2000], collect(Lines::held($this->garage))->mapWithKeys(fn ($q) => ['ব্রেক শু' => $q])->all());
        $own = Lines::add($job, ['kind' => 'own', 'name' => 'চেইন', 'price_paisa' => 99900], $this->by);
        $this->assertSame([null, 0], [$own->price_paisa, $own->total()]);
        $open = Lines::add($job, ['kind' => 'labour', 'name' => 'বডির কাজ'], $this->by);
        $this->assertSame(['sum' => 85000, 'labour' => 15000, 'parts' => 70000, 'open' => 1], Lines::sums(Lines::of($job)));
        Lines::change($open, ['price_paisa' => 12345]);
        $this->assertSame([12345, 'বডির কাজ'], [$open->price_paisa, $open->refresh()->name]);
        $this->no('qty', fn () => Lines::change($part, ['qty' => '0']));
        $this->no('part', fn () => Lines::add($job, ['kind' => 'part', 'item_id' => (string) Str::uuid()], $this->by));
        $this->no('line_name', fn () => Lines::add($job, ['kind' => 'labour'], $this->by));
        $this->no('name_used', fn () => Works::save($this->garage, null, ['name' => ' ইঞ্জিন  অয়েল বদল ']));
        Lines::drop($part);
        $this->assertSame([], Lines::held($this->garage));
        $this->no('line_gone', fn () => Lines::change($part, ['qty' => '1']));
        $this->assertSame(3, Lines::of($job)->count());
        $this->assertSame(GarageJobLine::DROPPED, $part->refresh()->state);
    }

    public function test_words_about_people_go_with_the_account_and_sums_stay(): void
    {
        $job = $this->job(['inside' => 'হেলমেট', 'driver' => 'কামাল']);
        $this->labour($job, 300);
        Consents::give($job, ['how' => 'phone', 'said_by' => 'ভাই'], $this->by);
        Jobs::forget($this->by);
        $this->assertSame('হেলমেট', $job->refresh()->inside, 'an open garage keeps its words');
        DB::table('businesses')->where('id', $this->garage->getKey())->update(['status' => 'closed']);
        Jobs::forget($this->by);
        $this->assertSame([null, null, null, '-', null], [$job->refresh()->inside, $job->vehicle->refresh()->reg_no, $job->vehicle->driver, $job->problems()->first()->words, Consents::last($job)->said_by]);
        $this->assertSame([30000, 12000], [Consents::last($job)->agreed_paisa, $job->km]);
    }

    public function test_it_takes_few_locks_in_one_order(): void
    {
        $job = $this->job();
        $locks = [];
        DB::listen(function ($q) use (&$locks) {
            preg_match('/ for (no key )?update/', $q->sql) === 1 && preg_match('/from "(\w+)"/', $q->sql, $m) === 1 && $locks[] = $m[1];
        });
        $line = $this->labour($job, 10);
        Lines::done($line, true, $this->by);
        Consents::give($job, ['how' => 'here', 'start' => true], $this->by);
        $this->assertSame('garage_jobs', $locks[0]);
        $this->assertSame(['garage_jobs', 'garage_jobs', 'garage_job_lines', 'garage_jobs'], array_values(array_filter($locks, fn ($t) => str_starts_with($t, 'garage_'))));
    }
}
