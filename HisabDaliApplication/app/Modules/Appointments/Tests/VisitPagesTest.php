<?php

namespace App\Modules\Appointments\Tests;

use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\DayBoard;
use App\Modules\Appointments\Support\VisitNews;
use App\Modules\Appointments\Support\VisitReport;
use App\Modules\Appointments\Support\Visits;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\SalonServices\Database\Seeders\SalonDemoSeeder;
use App\Modules\SalonServices\Support\Staff;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** M42.02 The pages of appointments as people use them, and the line in the morning. Added by hand (batch 26). */
class VisitPagesTest extends TestCase
{
    use RefreshDatabase, VisitTestSetup;

    public function test_a_booking_from_the_free_times_with_bangla_digits(): void
    {
        $this->book('15:00');
        $query = ['day' => '2026-12-22', 'lines' => [$this->line($this->haircut, $this->shirin)]];
        $this->get(route('panel.appointments.create'))->assertOk()->assertSee(__('appointments.form.pick_first'))->assertDontSee('name="mobile"', false);
        $page = $this->get(route('panel.appointments.create', $query))->assertOk()->assertSee('value="14:30"', false)->assertDontSee('value="15:00"', false)->assertDontSee('value="14:45"', false)->assertSee('১৪:৩০');
        $this->assertStringNotContainsString('value="11:45"', (string) $page->getContent());

        $form = $query + ['time' => '14:30', 'name' => 'রিনা', 'mobile' => '০১৯১১-০০০০০১', 'note' => 'লম্বা রাখবেন', 'weeks' => '৪', 'times' => '২', 'key' => (string) Str::uuid()];
        $this->post(route('panel.appointments.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.appointments.store'), $form)->assertSessionHasNoErrors()->assertSessionHas('success', __('appointments.done.before'));
        $visit = Appointment::query()->where('mobile', '+8801911000001')->orderBy('day')->first();
        $this->assertSame(['2026-12-22', '2027-01-19'], Appointment::query()->where('repeat_id', $visit->repeat_id)->orderBy('day')->get()->map(fn ($v) => $v->dayText())->all());
        $this->get(route('panel.appointments.show', $visit))->assertOk()->assertSee('রিনা')->assertSee('লম্বা রাখবেন')->assertSee('৳২০০')->assertSee(__('appointments.show.more'));

        // A typed time goes before the one that is picked; what is not free comes back with words, and the form keeps what was written.
        $again = ['other_time' => '৯:৩০', 'mobile' => '01911000002', 'name' => 'বীণা', 'weeks' => '', 'times' => '', 'key' => (string) Str::uuid()] + $form;
        $back = $this->post(route('panel.appointments.store'), $again)->assertSessionHasErrors('time');
        $this->assertStringContainsString(route('panel.appointments.create'), $back->headers->get('Location'));
        $this->get($back->headers->get('Location'))->assertOk()->assertSee('value="বীণা"', false)->assertSee('value="৯:৩০"', false);
        $this->post(route('panel.appointments.store'), ['day' => '2026-12-23', 'outside' => '1'] + $again)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-23 03:30:00', Appointment::query()->where('mobile', '+8801911000002')->sole()->starts_at->format('Y-m-d H:i:s'));
        $this->post(route('panel.appointments.store'), ['mobile' => '12', 'time' => '25:00', 'other_time' => '', 'lines' => [['service_id' => '']]] + $form)->assertSessionHasErrors(['mobile', 'time', 'lines']);
    }

    public function test_the_queue_and_the_steps_by_pressing(): void
    {
        $this->get(route('panel.appointments.index'))->assertOk()->assertSee(__('appointments.walk_in.title'))->assertSee(__('appointments.day.empty'));
        $form = ['lines' => [['service_id' => (string) $this->haircut->id, 'staff_id' => ''], ['service_id' => '', 'staff_id' => '']], 'key' => (string) Str::uuid()];
        $this->post(route('panel.appointments.walk_in'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.appointments.walk_in'), $form)->assertSessionHasNoErrors();
        $visit = Appointment::query()->sole();
        $this->get(route('panel.appointments.index'))->assertOk()->assertSee('সিরিয়াল ১')->assertSee(__('appointments.wait.soon'));

        $press = fn (string $step, array $more = []) => $this->post(route('panel.appointments.step', [$visit, $step]), $more);
        $press('start')->assertSessionHasNoErrors()->assertRedirect(route('panel.appointments.index').'#v-'.$visit->id);
        // Somebody else is put with the same person: said, not refused.
        $second = $this->walkIn($visit->lines()->first()->staff);
        $this->post(route('panel.appointments.step', [$second, 'start']), ['to' => 'show'])->assertSessionHasNoErrors()->assertSessionHas('error')->assertRedirect(route('panel.appointments.show', $second));
        $press('done')->assertSessionHasNoErrors();
        $this->get(route('panel.appointments.index'))->assertOk()->assertSee(__('appointments.unbilled.title'));
        $press('no_bill', ['why' => 'উপহার'])->assertSessionHasNoErrors();
        $this->get(route('panel.appointments.index'))->assertOk()->assertDontSee(__('appointments.unbilled.title'));
        $press('cancel')->assertSessionHasErrors('by');
        $press('cancel', ['by' => 'customer'])->assertSessionHasErrors('visit');
        $press('sleep')->assertNotFound();
        $this->post(route('panel.appointments.walk_in'), ['key' => (string) Str::uuid()])->assertSessionHasErrors('lines');
    }

    public function test_a_change_of_the_time_and_of_somebody_who_waits(): void
    {
        $visit = $this->book('15:00');
        $lines = ['lines' => [$this->line($this->haircut, $this->shirin)]];
        $this->get(route('panel.appointments.edit', $visit))->assertOk()->assertSee('value="15:00" class="mr-1" checked', false);
        $this->put(route('panel.appointments.update', $visit), $lines + ['day' => '2026-12-23', 'time' => '১১:১৫', 'mobile' => '01711223344', 'name' => 'সালমা আক্তার'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-23', '2026-12-23 05:15:00'], [$visit->fresh()->dayText(), $visit->fresh()->starts_at->format('Y-m-d H:i:s')]);
        $this->put(route('panel.appointments.update', $visit), $lines + ['day' => '2026-12-23', 'mobile' => '01711223344'])->assertSessionHasErrors('time');

        $here = $this->walkIn(null, ['name' => 'করিম']);
        $this->get(route('panel.appointments.edit', $here))->assertOk()->assertDontSee('name="time"', false);
        $this->put(route('panel.appointments.update', $here), ['lines' => [$this->line($this->facial, $this->mitu)], 'name' => 'করিম মিয়া', 'note' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['করিম মিয়া', (string) $this->facial->id, 'waiting'], [$here->fresh()->customer_name, (string) $here->lines()->sole()->service_id, $this->stateOf($here)]);
        Visits::cancel($here->fresh(), 'mistake');
        // A day off with a booking stands on the day page until it is moved.
        Staff::dayOff($this->shirin, '2026-12-23', '2026-12-23', (string) $this->salonOwner->getKey());
        DayBoard::forgetClashes((string) $this->salon->getKey());
        $this->get(route('panel.appointments.index'))->assertOk()->assertSee(__('appointments.clashes.look'));
        $this->put(route('panel.appointments.update', $visit), $lines + ['day' => '2026-12-24', 'time' => '11:15', 'mobile' => '01711223344'])->assertSessionHasNoErrors();
        $this->get(route('panel.appointments.index'))->assertOk()->assertDontSee(__('appointments.clashes.look'));
        $this->get(route('panel.appointments.edit', $here))->assertRedirect(route('panel.appointments.show', $here));
    }

    public function test_the_screen_shows_numbers_and_names_only_on_wish(): void
    {
        $one = $this->walkIn(null, ['name' => 'মোঃ করিম মিয়া', 'mobile' => '+8801911000003']);
        $this->walkIn($this->shirin, ['name' => 'রিনা আক্তার']);
        Visits::start($one);
        $page = $this->get(route('panel.appointments.screen'))->assertOk()->assertSee('http-equiv="refresh"', false)->assertSee('১')->assertDontSee('করিম')->assertDontSee('রিনা')->assertDontSee('চুল কাটা');
        $this->get(route('panel.appointments.screen', ['names' => 1]))->assertOk()->assertSee('মোঃ করিম')->assertDontSee('মিয়া')->assertSee('রিনা')->assertDontSee('রিনা আক্তার');
        $this->assertStringNotContainsString('1911000003', (string) $page->getContent());
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->salon->forceFill(['name' => 'Glow Salon'])->save();
        DB::table('parties')->whereIn('id', [$this->shirin->party_id, $this->mitu->party_id])->update(['name' => 'Shirin']);
        DB::table('parties')->where('id', $this->salma->id)->update(['name' => 'Salma']);
        $this->asSalonOwner();
        [$late, $soon] = [$this->book('12:15', ['weeks' => 1, 'times' => 2]), $this->book('16:00', ['note' => 'call first'])];
        [$here, $sits, $done, $none] = [$this->walkIn(), $this->walkIn(), $this->walkIn(), $this->book('17:00')];
        Visits::start($sits);
        Visits::done($done);
        Visits::cancel($none, 'salon');
        $this->clockAt('2026-12-22 12:45');
        $form = ['day' => '2026-12-23', 'lines' => [$this->line($this->haircut)]];
        $pages = [route('panel.appointments.index'), route('panel.appointments.index', ['day' => '2026-12-29']), route('panel.appointments.create'), route('panel.appointments.create', $form), route('panel.appointments.create', ['party' => $this->salma->id] + $form), route('panel.appointments.create', ['again' => $late->id]),
            route('panel.appointments.screen', ['names' => 1]), route('panel.appointments.print'), route('panel.appointments.print', ['mobiles' => 1, 'staff' => $this->shirin->id]), route('panel.appointments.clashes'), route('panel.appointments.edit', $soon), route('panel.appointments.edit', $here)];

        foreach ([$late, $soon, $here, $sits, $done, $none] as $visit) {
            $pages[] = route('panel.appointments.show', $visit);
        }

        foreach (['hour', 'weekday', 'staff', 'service'] as $by) {
            $pages[] = route('panel.appointments.report', ['by' => $by]);
        }

        Staff::dayOff($this->shirin, '2026-12-29', '2026-12-29', (string) $this->salonOwner->getKey());

        foreach (['bn', 'en'] as $locale) {
            $this->salonOwner->forceFill(['locale' => $locale])->save();
            $this->actingAs($this->salonOwner->fresh())->withSession(['locale' => $locale, CurrentBusiness::SESSION_KEY => $this->salon->getKey()]);

            foreach ($pages as $url) {
                $html = (string) $this->get($url)->assertOk()->getContent();
                $body = preg_replace('/<(script|style)\b.*?<\/\1>/s', '', substr($html, (int) strpos($html, '<body')));
                $this->assertDoesNotMatchRegularExpression('/\b(appointments|salon_services|reports)\.[a-z_]+/', strip_tags((string) $body), $url);

                if ($locale === 'en') {
                    // The main part of the page: what was typed in Bangla is not there, so no Bangla letter may be.
                    $main = preg_match('/<main\b.*<\/main>/s', (string) $body, $m) === 1 ? $m[0] : (string) $body;
                    $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]/u', strip_tags($main), $url);
                }
            }
        }
    }

    public function test_who_may_see_and_who_may_write(): void
    {
        $visit = $this->book('15:00');
        $this->asSalonStaff('viewer');
        $this->get(route('panel.appointments.index'))->assertOk()->assertDontSee(__('appointments.walk_in.button'));
        $this->get(route('panel.appointments.show', $visit))->assertOk()->assertDontSee(__('appointments.steps.came'));
        $this->get(route('panel.appointments.create'))->assertForbidden();
        $this->post(route('panel.appointments.step', [$visit, 'came']))->assertForbidden();
        $this->put(route('panel.appointments.update', $visit), [])->assertForbidden();

        $this->asSalonStaff('data_entry');
        $this->post(route('panel.appointments.step', [$visit, 'came']))->assertSessionHasNoErrors();
        $this->assertSame('waiting', $this->stateOf($visit));

        // Another salon sees nothing of it.
        ['business' => $other] = $this->signInOwner('salon');
        $this->get(route('panel.appointments.show', $visit))->assertNotFound();
        $this->post(route('panel.appointments.step', [$visit, 'done']))->assertNotFound();
        $this->get(route('panel.appointments.index'))->assertOk()->assertDontSee('সালমা')->assertSee(__('appointments.setup.services'));
        $this->get(route('panel.appointments.create', ['again' => $visit->id, 'party' => $this->salma->id]))->assertOk()->assertDontSee('সালমা');

        // Without the module there is no page.
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M42'], ['enabled' => false]);
        $this->freshAccess();
        $this->assertContains($this->get(route('panel.appointments.index'))->getStatusCode(), [302, 403, 404]);
    }

    public function test_the_counts_by_hour_and_who_did_not_come(): void
    {
        [$one, $two] = [$this->book('12:15'), $this->book('12:40')];
        $this->walkIn($this->mitu);
        Visits::cancel($this->book('16:00'), 'mistake');
        Visits::cancel($this->book('16:00'), 'customer');
        Visits::done($one);
        $this->clockAt('2026-12-22 13:30');
        Visits::noShow($two);

        $this->assertSame([], array_values(array_filter(ReportRegistry::errors(), fn ($e) => str_contains($e, 'service.salon.visits'))));
        $query = ['by' => 'hour', 'period' => 'today'];
        $page = $this->get(route('panel.appointments.report', $query))->assertOk()->assertSee('১২:০০ – ১২:৫৯')->assertSee('৫০%');
        $this->assertStringContainsString('১৬:০০', (string) $page->getContent());
        $report = VisitReport::report($this->salon, ReportPeriod::fromRequest(Request::create('/', 'GET', $query)), 'hour');
        $this->assertSame([[3, 2, 1, 1, 1, 50, 0], [1, 1, 0, 0, 0, null, 1]], array_map(fn (array $r) => array_values(array_diff_key($r, ['key' => 0, 'name' => 0])), $report['rows']));
        $this->assertSame([4, 3, 1, 1, 1, 50, 1], array_values($report['sums']));
        $csv = $this->get(route('panel.appointments.report', ['by' => 'staff', 'period' => 'today', 'export' => 'csv']))->assertOk();
        $this->assertStringContainsString('মিতু রানী', (string) ($csv->baseResponse instanceof StreamedResponse ? $csv->streamedContent() : $csv->getContent()));
    }

    public function test_one_line_in_the_morning(): void
    {
        $this->book('15:00');
        $this->book('16:00');
        $this->book('15:00', ['lines' => [$this->line($this->haircut, $this->mitu)]], '2026-12-23');
        $user = $this->asSalonStaff('data_entry');
        DB::table('salon_staff')->where('id', $this->shirin->id)->update(['membership_id' => Membership::query()->withoutGlobalScope('business')->where('user_id', $user->id)->value('id')]);
        $all = fn () => Notification::query()->where('type', 'salon.day')->where('channel', Notification::IN_APP)->get();

        $this->clockAt('2026-12-22 07:30');
        $this->assertSame(0, VisitNews::run());
        $this->clockAt('2026-12-22 08:05');
        $this->assertSame(1, VisitNews::run());
        VisitNews::run();
        $this->assertCount(2, $all());
        $this->assertSame(__('appointments.news.own', ['count' => '২', 'time' => '১৫:০০'], 'bn'), $all()->firstWhere('user_id', $user->id)->body);
        $this->assertSame(__('appointments.news.all', ['count' => '২', 'time' => '১৫:০০'], 'bn'), $all()->firstWhere('user_id', $this->salonOwner->id)->body);
        $this->assertStringNotContainsString('সালমা', $all()->pluck('body')->implode(' '));

        // The next day she has nobody: no word to her.
        $this->clockAt('2026-12-23 09:00');
        VisitNews::run();
        $this->assertCount(3, $all());
    }

    public function test_the_tables_go_with_the_export_and_away_with_the_migration(): void
    {
        $this->book('15:00');
        $sets = collect(ExportSets::business($this->salon->fresh())['sets'])->keyBy('key');
        $this->assertArrayHasKey('appointments', $sets->all());
        $this->assertArrayHasKey('appointment_lines', $sets->all());

        $file = glob(app_path('Modules/Appointments/Database/Migrations/*.php'))[0];
        Schema::disableForeignKeyConstraints();
        DB::statement('DROP TABLE IF EXISTS salon_reminders CASCADE');
        (require $file)->down();
        $this->assertFalse(Schema::hasTable('appointments') || Schema::hasTable('appointment_lines'));
    }

    public function test_the_demo_is_made_once(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(SalonDemoSeeder::class);
        $this->seed(SalonDemoSeeder::class);
        $demo = SalonDemoSeeder::business();
        $states = Appointment::query()->withoutGlobalScope('business')->where('business_id', $demo->getKey())->pluck('state')->countBy()->sortKeys()->all();
        $this->assertSame(['active' => 1, 'planned' => 3, 'waiting' => 2], $states);
    }
}
