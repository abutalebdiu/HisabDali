<?php

namespace App\Modules\GarageJobs\Tests;

use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Models\GarageWork;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\Ledger\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M84.02 The pages of the job cards: the form with Bangla digits, the page of the mechanic, papers, rights, every page in both languages. Added by hand (batch 47). */
class JobPagesTest extends TestCase
{
    use BillSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_from_a_new_vehicle_to_ready_by_the_forms(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'reg_no' => 'ঢাকা মেট্রো-ল ১২-৩৪৫৬', 'kind' => 'motorcycle', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '০১৭১১৫৫৬৬০১', 'km' => '১২,৫০০', 'problems' => ['ব্রেক ধরে না', '', ''], 'note' => 'সন্ধ্যায় আসবেন'];
        $this->post(route('panel.garage_jobs.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.garage_jobs.store'), $form)->assertSessionHasNoErrors();
        $job = GarageJob::query()->sole();
        $this->assertSame([12500, 'সন্ধ্যায় আসবেন', null], [$job->km, $job->note, $job->vehicle->note]);

        $this->post(route('panel.garage_jobs.line', $job), ['kind' => 'labour', 'name' => 'ব্রেক ঠিক করা', 'price' => '৩০০'])->assertSessionHasNoErrors();
        $this->post(route('panel.garage_jobs.line', $job), ['kind' => 'part', 'item_id' => (string) $this->shoe->getKey(), 'qty' => '২'])->assertSessionHasNoErrors();
        $this->post(route('panel.garage_jobs.line', $job), ['kind' => 'labour', 'price' => '10'])->assertSessionHasErrors('name');
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee('৳১,০০০')->assertSee(__('garage_jobs.yes.waits'));
        $this->post(route('panel.garage_jobs.yes', $job), ['how' => 'phone', 'agreed' => '১,০০০', 'start' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('working', $job->refresh()->step);
        $line = Lines::of($job)->first();
        $this->put(route('panel.garage_jobs.line.update', $line), ['name' => 'ব্রেক ঠিক করা', 'qty' => '১', 'price' => '৩৫০'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee(__('garage_jobs.yes.more', ['agreed' => Money::show(100000), 'sum' => Money::show(105000)]));
        $this->post(route('panel.garage_work.step', $job), ['step' => 'working'])->assertSessionHasNoErrors();
        $this->post(route('panel.garage_work.step', $job), ['step' => 'working'])->assertSessionHasErrors('form');
        $this->assertSame('ready', $job->refresh()->step);
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee(route('panel.garage_bills.create', $job), false)->assertDontSee(__('garage_jobs.give.save'));
        $this->clean($this->get(route('panel.garage_jobs.index', ['q' => '৩৪৫৬'])))->assertSee('ঢাকা মেট্রো-ল ১২-৩৪৫৬');
        $this->clean($this->get(route('panel.garage_jobs.index', ['q' => 'কেউ না'])))->assertDontSee('ঢাকা মেট্রো-ল ১২-৩৪৫৬');

        // An empty form comes back with words, never with a fault.
        $this->from(route('panel.garage_jobs.create'))->followingRedirects()->post(route('panel.garage_jobs.store'), ['form_key' => (string) Str::uuid(), 'kind' => 'car', 'reg_no' => ['x'], 'problems' => 'x'])->assertOk();
        $this->assertSame(1, GarageJob::query()->count());
        // The number is there already: the way to the vehicle.
        $this->from(route('panel.garage_jobs.create'))->followingRedirects()->post(route('panel.garage_jobs.store'), ['form_key' => (string) Str::uuid()] + $form)->assertOk()->assertSee(route('panel.garage_vehicles.show', $job->vehicle_id), false);
    }

    public function test_the_mechanic_sees_work_and_no_price_and_no_customer(): void
    {
        $mine = $this->job(['owner_name' => 'গোপন গ্রাহক', 'mobile' => '+8801911223344', 'problems' => ['ক্লাচ ছাড়ে না']]);
        $a = $this->labour($mine, 7777, 'ক্লাচ বদল');
        $this->part($mine);
        Consents::give($mine, ['how' => 'here', 'start' => true], $this->by);
        $other = $this->job(['promised_on' => '2026-12-26', 'problems' => ['হর্ন বাজে না']]);
        $user = $this->only(['service.garage.work.record']);
        $id = (string) Str::uuid();
        DB::table('garage_mechanics')->insert(['id' => $id, 'business_id' => $this->garage->getKey(), 'name' => 'মেকানিক কামাল', 'kind' => 'staff', 'user_id' => $user->getKey(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('garage_line_mechanics')->insert(['id' => (string) Str::uuid(), 'business_id' => $this->garage->getKey(), 'job_id' => $mine->getKey(), 'job_line_id' => $a->getKey(), 'mechanic_id' => $id, 'share' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->clean($this->get(route('panel.garage_work.index')))->assertSeeInOrder([__('garage_jobs.work.mine'), 'ক্লাচ বদল', __('garage_jobs.work.others'), 'হর্ন বাজে না']);
        $page->assertDontSee('৭,৭৭৭')->assertDontSee('৳')->assertDontSee('গোপন গ্রাহক')->assertDontSee('1911223344');
        $this->clean($this->get(route('panel.garage_work.show', $mine)))->assertDontSee('৳')->assertDontSee('গোপন গ্রাহক')->assertDontSee('1911223344');

        $this->post(route('panel.garage_work.line', $a), ['on' => 1])->assertSessionHasNoErrors();
        $this->assertNotNull($a->refresh()->done_at);
        $this->post(route('panel.garage_work.problem', $mine->problems()->first()), ['found' => 'প্লেট ক্ষয়'])->assertSessionHasNoErrors();
        $this->post(route('panel.garage_work.wait', $mine), ['wait_words' => ''])->assertSessionHasErrors('wait_words');
        $this->post(route('panel.garage_work.wait', $mine), ['wait_words' => 'ক্লাচ প্লেট'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.garage_work.show', $mine)))->assertSee('ক্লাচ প্লেট')->assertSee('প্লেট ক্ষয়');
        $this->post(route('panel.garage_work.back', $mine))->assertSessionHasNoErrors();
        $this->assertSame('working', $mine->refresh()->step);

        // Everything else is closed.
        foreach (['panel.garage_jobs.index', 'panel.garage_jobs.create', 'panel.garage_vehicles.index', 'panel.garage_works.index', 'panel.garage_jobs.settings'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $this->get(route('panel.garage_jobs.show', $other))->assertForbidden();
        $this->get(route('panel.garage_jobs.slip', $other))->assertForbidden();
        $this->post(route('panel.garage_jobs.line', $other), ['kind' => 'labour', 'name' => 'x', 'price' => 1])->assertForbidden();
        $this->post(route('panel.garage_jobs.cancel', $other), ['reason' => 'ভুলে'])->assertForbidden();
        $this->post(route('panel.garage_jobs.deliver', $other))->assertForbidden();
    }

    public function test_who_only_looks_changes_nothing_and_sees_no_bill(): void
    {
        $job = $this->readyJob();
        $this->bill($job);
        $this->only(['service.garage.job.view', 'service.garage.vehicle.view']);
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertDontSee(route('panel.garage_jobs.cancel', $job), false)->assertDontSee('tel:', false);
        $this->clean($this->get(route('panel.garage_vehicles.show', $job->vehicle_id)))->assertDontSee('৳');
        $this->post(route('panel.garage_work.step', $job), ['step' => 'ready'])->assertForbidden();
        $this->put(route('panel.garage_jobs.update', $job), [])->assertForbidden();

        // Another garage does not have it at all.
        $line = Lines::of($job)->first();
        $this->signInOwner('garage');
        $this->get(route('panel.garage_jobs.show', $job))->assertNotFound();
        $this->post(route('panel.garage_jobs.line.drop', $line))->assertNotFound();
        $this->post(route('panel.garage_work.line', $line), ['on' => 0])->assertNotFound();
        $this->assertSame(GarageJobLine::STANDS, $line->refresh()->state);
    }

    public function test_the_papers(): void
    {
        Settings::save($this->garage, ['slip_words' => 'সাত দিনের মধ্যে গাড়ি নিন']);
        $job = $this->job(['inside' => 'হেলমেট ও চাবির রিং', 'marks' => 'ট্যাংকে দাগ', 'promised_on' => '2026-12-28']);

        foreach (['a5', 'thermal80', 'thermal58'] as $paper) {
            $this->clean($this->get(route('panel.garage_jobs.slip', ['garageJob' => $job, 'paper' => $paper])))->assertSee('হেলমেট ও চাবির রিং')->assertSee('২৮-১২-২০২৬')->assertSee('সাত দিনের মধ্যে গাড়ি নিন')->assertDontSee('17115566')->assertDontSee(__('garage_jobs.slip.estimate'));
        }

        $this->labour($job, 300);
        Lines::add($job, ['kind' => 'labour', 'name' => 'বডির কাজ'], $this->by);
        Lines::add($job, ['kind' => 'own', 'name' => 'গ্রাহকের চেইন'], $this->by);
        $this->clean($this->get(route('panel.garage_jobs.slip', $job)))->assertSee(__('garage_jobs.slip.estimate'))->assertSee(__('garage_jobs.slip.estimate_open'));
        $this->clean($this->get(route('panel.garage_jobs.estimate', $job)))->assertSee('বডির কাজ')->assertSee(__('garage_jobs.estimate.later'))->assertSee('গ্রাহকের চেইন')->assertSee(__('garage_jobs.estimate.help'));
        $this->clean($this->get(route('panel.garage_jobs.show', $job)))->assertSee(__('garage_jobs.text.ask'));
    }

    public function test_the_rules_and_the_usual_work(): void
    {
        $this->put(route('panel.garage_jobs.settings.save'), ['ask_yes' => 1, 'more_kind' => 'percent', 'more_value' => '১০১'])->assertSessionHasErrors('more_value');
        $this->put(route('panel.garage_jobs.settings.save'), ['ask_yes' => 1, 'more_kind' => 'taka', 'more_value' => ''])->assertSessionHasErrors('more_value');
        $this->put(route('panel.garage_jobs.settings.save'), ['ask_yes' => 1, 'more_kind' => 'percent', 'more_value' => '১২.৫', 'look_words' => 'দেখার চার্জ'])->assertSessionHasNoErrors();
        $this->assertSame(['percent', '12.5', 'দেখার চার্জ', 1], array_values(array_intersect_key(Settings::of($this->garage->refresh()), array_flip(['more_kind', 'more_value', 'look_words']))) + [3 => Settings::of($this->garage)['ask_yes']]);

        $name = __('garage_jobs.usual')[0];
        $this->clean($this->get(route('panel.garage_works.index')))->assertSee($name);
        $this->post(route('panel.garage_works.usual'), ['name' => $name])->assertSessionHasNoErrors();
        $this->assertSame([$name, null, []], [GarageWork::query()->sole()->name, GarageWork::query()->sole()->price_paisa, GarageWork::query()->sole()->kinds]);
        $this->post(route('panel.garage_works.usual'), ['name' => 'অন্য কিছু'])->assertNotFound();
        $this->post(route('panel.garage_works.store'), ['name' => 'ট্রাকের গ্রিজ', 'price' => '২৫০.৫০', 'kinds' => ['truck', 'bus']])->assertSessionHasNoErrors();
        $grease = GarageWork::query()->where('name', 'ট্রাকের গ্রিজ')->sole();
        $this->assertSame([25050, ['truck', 'bus']], [$grease->price_paisa, array_values(array_intersect(GarageVehicle::KINDS, $grease->kinds))]);
        $this->put(route('panel.garage_works.update', $grease), ['name' => $name])->assertSessionHasErrors('name');
        $job = $this->job();
        $this->get(route('panel.garage_jobs.create', ['vehicle' => $job->vehicle_id]))->assertOk()->assertSee($name)->assertDontSee('ট্রাকের গ্রিজ');
        $this->post(route('panel.garage_works.turn', $grease), ['on' => 0])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.garage_works.index', ['show' => 'off'])))->assertSee('ট্রাকের গ্রিজ');
    }

    public function test_every_page_in_both_languages_with_buttons_that_work(): void
    {
        $this->bill($this->readyJob(['promised_on' => '2026-12-27']), ['deliver' => true]);
        $wait = $this->readyJob();
        Steps::back($wait);
        Steps::waitForParts($wait, 'রিলে', $this->by);
        $this->readyJob();
        $this->labour($this->job(), 100);
        $gone = $this->job();
        Steps::refuse($gone, null, null, $this->by);
        $own = '#/panel/garage_(jobs|work|works|vehicles)(/|$)#';
        $starts = [route('panel.garage_jobs.index'), route('panel.garage_work.index'), route('panel.garage_vehicles.index'), ...GarageJob::query()->get()->map(fn ($j) => route('panel.garage_jobs.show', $j))->all()];
        $names = ['রহিম উদ্দিন', 'ব্রেক শু', 'ব্রেক ঠিক করা', 'ব্রেক ধরে না', 'ঢাকা মেট্রো-ল', 'নমুনা ১২৫', 'নমুনা', 'রিলে', ...DB::table('users')->pluck('name'), ...DB::table('memberships')->pluck('name'), (string) $this->garage->name];

        foreach (['bn', 'en'] as $locale) {
            [$todo, $seen, $faults] = [$starts, [], []];

            // Only the pages of these two modules: the menu is walked elsewhere.
            while (($url = array_shift($todo)) !== null) {
                $shape = preg_replace('/=\d{4}-\d\d-\d\d|page=\d+/', '=N', strtok($url, '#'));

                if (isset($seen[$shape]) || preg_match($own, (string) parse_url($url, PHP_URL_PATH)) !== 1 || str_contains($url, 'xlsx')) {
                    continue;
                }

                $seen[$shape] = true;
                $page = $this->withSession(['locale' => $locale])->get($url);
                $this->assertContains($page->status(), [200, 302], $url);

                if ($page->status() === 200) {
                    // Papers speak the language of the garage's own layout.
                    $paper = preg_match('#/(slip|estimate|history)$#', (string) parse_url($url, PHP_URL_PATH)) === 1;
                    [$links, $said] = $this->lookAt((string) $page->getContent(), $locale, $names);
                    $said = $paper && $locale === 'en' ? array_filter($said, fn (string $f) => ! str_starts_with($f, 'Bangla on')) : $said;
                    array_push($todo, ...$links);
                    array_push($faults, ...array_map(fn (string $f) => preg_replace('/[0-9a-f-]{36}/', 'ID', parse_url($url, PHP_URL_PATH)).': '.$f, $said));
                }
            }

            $this->assertSame([], array_values(array_unique($faults)));
            $this->assertGreaterThan(30, count($seen));
        }
    }

    public function test_odd_values_never_end_in_a_fault(): void
    {
        $job = $this->job();
        $this->part($job);
        $ready = $this->readyJob();
        $this->assertSame([], $this->sendOddForms([route('panel.garage_jobs.create'), route('panel.garage_jobs.edit', $job), route('panel.garage_jobs.settings'), route('panel.garage_jobs.show', $job), route('panel.garage_work.show', $ready), route('panel.garage_vehicles.show', $job->vehicle_id), route('panel.garage_works.create')]));
    }

    public function test_the_lists_ask_a_fixed_number_of_questions(): void
    {
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $pages = [route('panel.garage_jobs.index'), route('panel.garage_work.index'), route('panel.garage_vehicles.index')];
        $this->part($this->job());
        array_map($count, $pages);
        $before = array_map($count, $pages);

        for ($i = 0; $i < 3; $i++) {
            $this->part($this->job());
        }

        $this->assertSame($before, array_map($count, $pages));
    }
}
