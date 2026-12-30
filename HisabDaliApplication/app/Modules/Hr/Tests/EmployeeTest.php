<?php

namespace App\Modules\Hr\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Document;
use App\Models\Membership;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Hr\Database\Seeders\HrDemoSeeder;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrPost;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrException;
use App\Modules\Labour\Models\Attendance as LabourRow;
use App\Modules\Labour\Models\Worker;
use App\Modules\Parties\Models\Party;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M79.01 Employees: the party behind them, private details, posts, leaving, workers of the farm, rights, and another business. Added by hand (batch 18). */
class EmployeeTest extends TestCase
{
    use HrTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clockAt('2026-12-22 12:00');
    }

    public function test_an_employee_is_added_with_bangla_digits_and_a_worker_party(): void
    {
        [, $business] = $this->owner();
        $this->get(route('panel.employees.create'))->assertOk()->assertSee('কীভাবে টাকা পান')->assertSee('টাকার অঙ্ক এখন লাগবে না');

        $this->post(route('panel.employees.store'), $this->form(['mobile' => '০১৭১১']))->assertSessionHasErrors('mobile');
        $this->post(route('panel.employees.store'), $this->form(['nid' => '১২৩৪৫']))->assertSessionHasErrors('nid');
        $this->post(route('panel.employees.store'), $this->form(['joined_on' => '2026-12-23']))->assertSessionHasErrors('joined_on');
        $this->post(route('panel.employees.store'), $this->form(['pay_kind' => 'gold']))->assertSessionHasErrors('pay_kind');
        $this->post(route('panel.employees.store'), $this->form(['emergency_name' => 'রহিম']))->assertSessionHasErrors('emergency_mobile');
        $this->assertSame(0, Employee::query()->count());

        $this->post(route('panel.employees.store'), $this->form(['nid' => '১২৩৪ ৫৬৭-৮৯০', 'new_post' => 'ক্যাশিয়ার', 'new_section' => 'দোকান', 'emergency_name' => 'রহিম উদ্দিন', 'emergency_relation' => 'ভাই', 'emergency_mobile' => '০১৮১১২২৩৩৪৪', 'photo' => $this->picture()]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $employee = Employee::query()->with(['party', 'post', 'section'])->sole();
        $this->assertSame(['E-0001', 'করিম মিয়া', '+8801711223344', 'ক্যাশিয়ার', 'দোকান', '1234567890', '7890', '+8801811223344', 'working'], [
            $employee->number, $employee->displayName(), $employee->party->mobile, $employee->post->name, $employee->section->name, $employee->nid, $employee->nid_last4, $employee->emergency_mobile, $employee->state]);
        $this->assertSame(['worker'], $employee->party->roleKeys());

        // Nothing private in the table or the change log as it is.
        $raw = json_encode([DB::table('employees')->first(), AuditLog::query()->withoutGlobalScopes()->get()->toArray()], JSON_UNESCAPED_UNICODE);
        foreach (['1234567890', '1811223344'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        $this->assertStringNotContainsString('JFIF', (string) SellerStores::disk()->get($employee->photo_path));
        $this->get(route('panel.employees.photo', $employee))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('••••৭৮৯০')->assertDontSee('১২৩৪৫৬৭৮৯০')->assertDontSee('1234567890')->assertSee('রহিম উদ্দিন')->assertSee('০১৮১১২২৩৩৪৪');
        $this->get(route('panel.employees.index', ['q' => '৩৩৪৪']))->assertOk()->assertSee('করিম মিয়া')->assertSee('•••••••৩৩৪৪')->assertDontSee('০১৭১১২২৩৩৪৪');
        $this->get(route('panel.employees.index', ['q' => 'ই-৯৯']))->assertOk()->assertDontSee('করিম মিয়া');

        // The next one: the same post by name is the same post.
        $this->post(route('panel.employees.store'), $this->form(['name' => 'রিনা', 'mobile' => '', 'new_post' => 'ক্যাশিয়ার', 'nid' => '1234567890']))->assertSessionHasErrors('nid');
        $this->post(route('panel.employees.store'), $this->form(['name' => 'রিনা', 'mobile' => '', 'new_post' => 'ক্যাশিয়ার']))->assertSessionHasNoErrors();
        $this->assertSame([2, 2, 'E-0002'], [HrPost::query()->count(), Employee::query()->count(), Employee::query()->orderByDesc('number')->value('number')]);
        $this->assertSame((string) $business->id, (string) $employee->business_id);
    }

    public function test_the_same_mobile_is_the_same_party(): void
    {
        [, $business] = $this->owner();
        $party = new Party(['name' => 'Karim Store', 'mobile' => '+8801711223344']);
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        $this->from(route('panel.employees.create'))->post(route('panel.employees.store'), $this->form(['nid' => '1234567890']))->assertSessionHasErrors('same_person');
        $this->followingRedirects()->from(route('panel.employees.create'))->post(route('panel.employees.store'), $this->form(['nid' => '1234567890']))->assertOk()->assertSee('Karim Store')->assertSee('হ্যাঁ, একই মানুষ')->assertDontSee('1234567890');
        $this->followRedirects = false;
        $this->assertSame(0, Employee::query()->count());

        $this->post(route('panel.employees.store'), $this->form(['same_person' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([1, (string) $party->id, 'Karim Store'], [Party::query()->count(), (string) Employee::query()->sole()->party_id, $party->fresh()->name]);
        $this->assertEqualsCanonicalizing(['customer', 'worker'], $party->fresh()->roleKeys());

        // Twice is refused; the role stays while they are on the list.
        $this->post(route('panel.employees.store'), $this->form(['same_person' => '1']))->assertSessionHasErrors('mobile');
        $this->assertStringContainsString('কর্মচারী', (string) \App\Modules\Parties\Support\PartyRoles::closeRefusal($party->fresh(), 'worker')?->getMessage());

        // Another person cannot take that number.
        $other = $this->employee($business, 'রিনা');
        $this->put(route('panel.employees.update', $other), $this->form(['name' => 'রিনা']))->assertSessionHasErrors('mobile');
        $this->put(route('panel.employees.update', $other), $this->form(['name' => 'রিনা বেগম', 'mobile' => '01911223344']))->assertSessionHasNoErrors();
        $this->assertSame(['রিনা বেগম', '+8801911223344'], [$other->party->fresh()->name, $other->party->fresh()->mobile]);
    }

    public function test_the_worker_role_is_offered_only_with_hr_or_labour(): void
    {
        [, $business] = $this->owner();
        $this->assertContains('worker', Party::offeredRoles($business));
        $this->hrOn($business, false);
        $this->assertNotContains('worker', Party::offeredRoles($business));
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M07'], ['enabled' => true]);
        $this->assertContains('worker', Party::offeredRoles($business));
    }

    public function test_the_whole_nid_needs_its_own_right_and_is_written_down(): void
    {
        [$owner, $business] = $this->owner();
        $employee = $this->employee($business, 'করিম', ['nid' => '1234567890']);
        $this->post(route('panel.employees.nid', $employee), [])->assertSessionHasErrors('reason');
        $this->post(route('panel.employees.nid', $employee), ['reason' => 'ব্যাংকের ফরম'])->assertOk()->assertSee('১২৩৪৫৬৭৮৯০');
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.employee.nid_viewed')->sole();
        $this->assertSame([(string) $business->id, (string) $owner->id, 'ব্যাংকের ফরম'], [(string) $log->business_id, (string) $log->actor_user_id, $log->meta['reason']]);
        $this->get(route('panel.employees.show', $employee))->assertDontSee('১২৩৪৫৬৭৮৯০');

        // Left empty it stays, and it can be taken away.
        $this->put(route('panel.employees.update', $employee), $this->form(['name' => 'করিম', 'nid' => '']))->assertSessionHasNoErrors();
        $this->assertSame('1234567890', $employee->fresh()->nid);
        $this->put(route('panel.employees.update', $employee), $this->form(['name' => 'করিম', 'remove_nid' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([null, null, null], [$employee->fresh()->nid, $employee->fresh()->nid_last4, $employee->fresh()->nid_hash]);

        // A manager works with employees but does not see a whole NID; data entry and viewer see nobody.
        $this->put(route('panel.employees.update', $employee), $this->form(['name' => 'করিম', 'nid' => '9876543210']))->assertSessionHasNoErrors();
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('••••৩২১০')->assertDontSee('পুরো নম্বর দেখান');
        $this->post(route('panel.employees.nid', $employee), ['reason' => 'দেখি'])->assertForbidden();

        foreach (['data_entry', 'viewer'] as $role) {
            $this->signInStaff($business, $role);
            foreach (['panel.employees.index', 'panel.employees.create', 'panel.hr_attendance.index', 'panel.hr_attendance.month', 'panel.hr_attendance.csv', 'panel.hr_settings.edit', 'panel.hr_posts.index', 'panel.hr_shifts.index'] as $route) {
                $this->get(route($route))->assertForbidden();
            }
            $this->get(route('panel.employees.photo', $employee))->assertForbidden();
            $this->get(route('panel.my_attendance.index'))->assertNotFound();
        }
        $this->assertNotContains('hr.employee.nid', Permissions::templates()['manager']);
    }

    public function test_a_plan_can_leave_hr_out_but_never_hides_what_is_written(): void
    {
        [, $business] = $this->owner();
        $this->assertSame(['hr.employee', 'hr.attendance', 'hr.salary', 'hr.fund', 'hr.leaving', 'hr.leave'], array_keys(\App\Modules\Billing\Support\Entitlements::partOptions()['hr']));
        $plan = new \App\Modules\Billing\Models\BillingPlan;
        $plan->forceFill(['module_mode' => \App\Modules\Billing\Models\BillingPlan::LISTED_MODULES, 'module_keys' => ['commerce.pos'], 'blocked_parts' => []]);
        $this->assertFalse(\App\Modules\Billing\Support\Entitlements::opens($plan, 'hr', 'hr.employee'));
        $plan->forceFill(['module_keys' => ['hr'], 'blocked_parts' => ['hr.attendance']]);
        $this->assertSame([true, false], [\App\Modules\Billing\Support\Entitlements::opens($plan, 'hr', 'hr.employee'), \App\Modules\Billing\Support\Entitlements::opens($plan, 'hr', 'hr.attendance')]);
        // The fee system is off at the start: everything is open.
        $this->assertTrue(\App\Modules\Billing\Support\Entitlements::permits($business, 'hr.attendance.manage'));
    }

    public function test_leave_leaving_and_working_again(): void
    {
        [, $business] = $this->owner();
        $employee = $this->employee($business);
        $move = fn (array $data) => $this->post(route('panel.employees.move', $employee), $data + ['day' => '2026-12-20']);

        $move(['action' => 'back'])->assertSessionHasErrors('action');
        $move(['action' => 'leave', 'reason' => 'বাড়িতে'])->assertSessionHasNoErrors();
        $this->assertSame('on_leave', $employee->fresh()->state);
        $move(['action' => 'back'])->assertSessionHasNoErrors();
        $move(['action' => 'left'])->assertSessionHasErrors('reason');
        $move(['action' => 'left', 'day' => '2025-12-31', 'reason' => 'অন্য চাকরি'])->assertSessionHasErrors('day');
        $move(['action' => 'left', 'day' => '2026-12-10', 'reason' => 'অন্য চাকরি'])->assertSessionHasNoErrors();
        $employee->refresh();
        $this->assertSame(['left', '2026-12-10', 'অন্য চাকরি'], [$employee->state, $employee->left_on->toDateString(), $employee->left_reason]);
        $this->get(route('panel.home'));
        $this->get(route('panel.employees.index'))->assertOk()->assertDontSee('করিম মিয়া');
        $this->get(route('panel.employees.index', ['state' => 'left']))->assertOk()->assertSee('করিম মিয়া');

        $move(['action' => 'again', 'day' => '2026-12-10'])->assertSessionHasErrors('day');
        $move(['action' => 'again', 'day' => '2026-12-20'])->assertSessionHasNoErrors();
        $employee->refresh();
        $this->assertSame([true, false, false, true], [$employee->wasThereOn('2026-12-10'), $employee->wasThereOn('2026-12-11'), $employee->wasThereOn('2026-12-19'), $employee->wasThereOn('2026-12-20')]);
        $this->assertSame(['again', 'left', 'back', 'leave', 'joined'], $employee->steps()->get()->pluck('action')->all());
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('আবার কাজে এসেছেন');
    }

    public function test_a_farm_worker_is_taken_over_with_one_press(): void
    {
        [, $business] = $this->owner('farm');
        $party = new Party(['name' => 'জলিল মিয়া', 'mobile' => '+8801911000401']);
        $party->save();
        $party->roles()->create(['role_key' => 'worker']);
        $worker = new Worker(['skill' => 'general']);
        $worker->forceFill(['party_id' => $party->id])->save();
        $row = new LabourRow;
        $row->forceFill(['party_id' => $party->id, 'worked_on' => '2026-11-03', 'qty' => '1.000', 'day_portion' => 'full'])->save();

        $this->get(route('panel.workers.show', $worker))->assertOk()->assertSee('কর্মচারী করুন');
        $this->get(route('panel.employees.index'))->assertOk()->assertSee('জলিল মিয়া');
        $this->post(route('panel.employees.take_over', $worker))->assertRedirect()->assertSessionHas('success');
        $employee = Employee::query()->sole();
        $this->assertSame([(string) $party->id, '2026-11-03', 'daily', 1], [(string) $employee->party_id, $employee->joined_on->toDateString(), $employee->pay_kind, Party::query()->count()]);
        $this->post(route('panel.employees.take_over', $worker))->assertSessionHas('error');
        $this->get(route('panel.workers.show', $worker))->assertOk()->assertSee('কর্মচারীর পেজ')->assertDontSee('কর্মচারী করুন');
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('শ্রমিকের পেজ');

        // With HR off the farm's page is as it was.
        $this->hrOn($business, false);
        $this->get(route('panel.workers.show', $worker))->assertOk()->assertDontSee('কর্মচারীর পেজ');
        $this->get(route('panel.employees.index'))->assertRedirect(route('panel.home'));
    }

    public function test_a_login_belongs_to_one_employee_and_goes_with_the_account(): void
    {
        [$owner, $business] = $this->owner();
        [$salma, $user] = $this->employeeWithLogin($business);
        $this->asMember($owner, $business);
        $this->post(route('panel.employees.store'), $this->form(['membership_id' => $salma->membership_id]))->assertSessionHasErrors('membership_id');
        $this->put(route('panel.employees.update', $salma), $this->form(['name' => 'সালমা খাতুন', 'mobile' => '', 'membership_id' => $salma->membership_id]))->assertSessionHasNoErrors();
        try {
            $this->employee($business, 'রিনা', ['membership_id' => $salma->membership_id]);
            $this->fail('one login, two people');
        } catch (HrException $e) {
            $this->assertSame('login_used', $e->reason);
        }

        $personal = collect(ExportSets::personal($user))->keyBy('key');
        $this->assertSame([1, false], [$personal['employee']['query']->count(), in_array('nid_enc', $personal['employee']['columns'], true)]);
        $this->assertNotNull($personal['hr_attendances']);

        $request = AccountDeletion::request($user, 'web', null);
        AccountDeletion::complete((string) $request->id, now()->addDays(40));
        $this->assertSame([null, 'সালমা খাতুন', 'working'], [$salma->fresh()->membership_id, $salma->fresh()->displayName(), $salma->fresh()->state]);
        $this->assertNull(Employees::behind(Membership::query()->withoutGlobalScope('business')->where('user_id', $user->id)->first()));
    }

    public function test_another_business_sees_nothing(): void
    {
        [, $first] = $this->owner();
        $employee = $this->employee($first, 'করিম', ['nid' => '1234567890']);
        $post = HrPost::query()->create(['kind' => 'post', 'name' => 'ক্যাশিয়ার', 'active' => true]);
        $shift = $this->shift($first);
        [, $second] = $this->owner();
        $this->assertNotSame((string) $first->id, (string) $second->id);

        $this->get(route('panel.employees.index'))->assertOk()->assertDontSee('করিম');
        foreach ([['get', 'panel.employees.show'], ['get', 'panel.employees.edit'], ['get', 'panel.employees.photo'], ['get', 'panel.hr_attendance.person']] as [$method, $route]) {
            $this->{$method}(route($route, $employee))->assertNotFound();
        }
        $this->post(route('panel.employees.nid', $employee), ['reason' => 'দেখি'])->assertNotFound();
        $this->post(route('panel.employees.move', $employee), ['action' => 'leave', 'day' => '2026-12-22'])->assertNotFound();
        $this->put(route('panel.hr_attendance.day.save', [$employee, '2026-12-22']), ['mark' => 'present'])->assertNotFound();
        $this->post(route('panel.employees.store'), $this->form(['post_id' => $post->id]))->assertSessionHasErrors('post_id');
        $this->post(route('panel.employees.store'), $this->form(['shift_id' => $shift->id]))->assertSessionHasErrors('shift_id');
        // The same NID in another business is nobody else's concern.
        $this->post(route('panel.employees.store'), $this->form(['nid' => '1234567890']))->assertSessionHasNoErrors();
    }

    public function test_papers_of_an_employee_follow_the_employee_right(): void
    {
        [$owner, $business] = $this->owner();
        $this->partsOn($business, 'M34');
        $employee = $this->employee($business);
        $this->post(route('panel.documents.store'), ['owner' => 'employee:'.$employee->id, 'kind' => 'other', 'title' => 'চাকরির চুক্তি', 'files' => [$this->picture()]])->assertSessionHasNoErrors();
        $document = Document::query()->sole();
        $this->assertSame(['employee', (string) $employee->id], [$document->documentable_type, (string) $document->documentable_id]);
        $this->get(route('panel.employees.show', $employee))->assertOk()->assertSee('চাকরির চুক্তি');
        $this->get(route('panel.documents.index'))->assertOk()->assertSee('চাকরির চুক্তি');

        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.documents.index'))->assertOk()->assertDontSee('চাকরির চুক্তি');
        $this->get(route('panel.documents.file', $document))->assertNotFound();
        // Nor does the phone get it.
        $this->clockAt('2026-12-22 12:10');
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M34'], ['enabled' => true]);
        $pull = function () {
            \App\Modules\Sync\Support\SyncGate::flush();

            return (string) $this->getJson(route('panel.api_sync_pull', ['entities' => 'document']))->assertOk()->getContent();
        };
        $this->assertStringNotContainsString((string) $document->id, $pull());
        $this->asMember($owner, $business);
        $this->assertStringContainsString((string) $document->id, $pull());
        $this->get(route('panel.documents.file', $document))->assertOk();
    }

    public function test_every_page_is_there_in_english(): void
    {
        [, $business] = $this->owner();
        $this->shift($business);
        $this->withSession(['locale' => 'en']);
        $employee = $this->employee($business, 'Karim', ['nid' => '1234567890', 'emergency_name' => 'Rahim', 'emergency_mobile' => '+8801811223344']);
        \App\Modules\Hr\Support\AttendanceWriter::day($employee, '2026-12-21', ['mark' => 'auto', 'in' => '09:30', 'out' => '18:00', 'note' => 'x'], 'forgot', (string) $business->owner_id);

        foreach ([route('panel.employees.index'), route('panel.employees.create'), route('panel.employees.show', $employee), route('panel.employees.edit', $employee), route('panel.hr_attendance.index'), route('panel.hr_attendance.index', ['day' => '2026-12-21']),
            route('panel.hr_attendance.day', [$employee, '2026-12-21']), route('panel.hr_attendance.month'), route('panel.hr_attendance.month', ['print' => 1]), route('panel.hr_attendance.month', ['month' => '2026-11']), route('panel.hr_attendance.person', $employee),
            route('panel.hr_attendance.person', [$employee, 'print' => 1]), route('panel.hr_attendance.code'), route('panel.hr_settings.edit'), route('panel.hr_posts.index'), route('panel.hr_shifts.index'), route('panel.hr_holidays.index'), route('panel.modules.index')] as $url) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/>\s*(hr|hr_attendance|hr_shifts|hr_posts|hr_holidays|business_modules|ui)\.[a-z_.]+/', $page, $url);
            $this->assertDoesNotMatchRegularExpression('/(title|aria-label|placeholder)="(hr|hr_attendance|business_modules)\.[a-z_.]+/', $page, $url);
            $body = strip_tags(preg_replace('/<(script|style|header|aside)\b.*?<\/\1>/s', '', $page) ?? '');
            $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]{3,}/u', str_replace([$business->name, '09:00 17:00'], '', $this->mainOnly($page)), $url);
            $this->assertNotSame('', $body);
        }
    }

    public function test_the_sample_rows_and_the_copy_of_a_business(): void
    {
        [, $business] = $this->owner('farm');
        $employee = $this->employee($business);
        $sets = collect(ExportSets::business($business)['sets'])->keyBy('key');
        foreach (['employees', 'employee_steps', 'hr_posts', 'hr_shifts', 'hr_holidays', 'hr_attendances', 'hr_attendance_changes', 'hr_months'] as $key) {
            $this->assertTrue($sets->has($key), $key);
        }
        $clean = json_encode(ExportSets::clean($sets['employees'], (array) $sets['employees']['query']->first(), 'business'));
        $this->assertStringNotContainsString('nid_enc', $clean);
        $this->assertStringNotContainsString('photo_path', $clean);
        $this->hrOn($business, false);
        $this->assertContains('hr', ExportSets::business($business)['excluded']);

        // Without the demo farm the sample rows are left out, and nothing breaks.
        $this->seed(HrDemoSeeder::class);
        $this->assertSame([(string) $employee->id], Employee::query()->withoutGlobalScope('business')->pluck('id')->all());
        $this->assertInstanceOf(Business::class, $business);
    }

    /** The page without the shell: what is inside <main>. */
    private function mainOnly(string $page): string
    {
        preg_match('/<main\b.*?<\/main>/s', $page, $m);

        return strip_tags($m[0] ?? '');
    }
}
