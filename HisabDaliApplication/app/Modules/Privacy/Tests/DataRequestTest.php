<?php

namespace App\Modules\Privacy\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Privacy\Models\DataRequest;
use App\Modules\Privacy\Support\DataRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M26.04 Data requests: the person's form on "আমার সম্মতি" and the admin
 * queue /admin/data-requests. Written by hand (not run yet; the person's
 * form needs routes/site.php to load module route files). Status flow,
 * refuse reason 10–500, due dates and late marking, one open request per
 * kind, permissions (view: admin.user.view, decide: admin.user.update),
 * masked numbers, the read-only account deletion tab.
 */
class DataRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notice::$sent = [];
    }

    public function test_person_sends_a_request_once(): void
    {
        $rahim = User::factory()->create();
        $this->actingAs($rahim);

        $this->post(route('account.data_requests.store'), ['request_type' => 'export', 'note' => 'ব্যাংকের জন্য কপি চাই'])
            ->assertRedirect(route('account.consents.index'))->assertSessionHas('status');
        $this->post(route('account.data_requests.store'), ['request_type' => 'export']);

        $row = DataRequest::query()->sole();
        $this->assertSame('received', $row->status);
        $this->assertSame(now()->addDays(30)->toDateString(), $row->due_at->toDateString());
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.data_request.created')->exists());

        $this->post(route('account.data_requests.store'), ['request_type' => 'share'])->assertSessionHasErrors('request_type');
    }

    public function test_admin_flow_start_done(): void
    {
        $rahim = User::factory()->create(['mobile' => '+8801711000001']);
        $request = DataRequests::create($rahim, 'export', null);

        $this->signInAdmin(['operations']);
        $this->get(route('admin.data_requests.index'))->assertOk()->assertSee($rahim->name)->assertDontSee('01711000001');

        $this->patch(route('admin.data_requests.start', $request))->assertSessionHas('success');
        $this->assertSame('in_progress', $request->fresh()->status);

        $this->patch(route('admin.data_requests.start', $request))->assertSessionHas('error', __('data_requests.msg.invalid_transition'));

        $this->patch(route('admin.data_requests.done', $request), ['decision_note' => 'কপি পাঠানো হয়েছে'])->assertSessionHas('success');
        $request->refresh();
        $this->assertSame('done', $request->status);
        $this->assertNotNull($request->done_at);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.data_request.done')->exists());
        $this->assertNotEmpty(Notice::$sent);
    }

    public function test_refuse_needs_a_reason(): void
    {
        $request = DataRequests::create(User::factory()->create(), 'delete', 'আমার সব বিক্রির রেকর্ড মুছুন');
        $this->signInAdmin(['super']);

        $this->patch(route('admin.data_requests.refuse', $request), ['decision_note' => 'না'])->assertSessionHasErrors('decision_note');
        $this->patch(route('admin.data_requests.refuse', $request), ['decision_note' => 'আইন অনুযায়ী লেনদেনের রেকর্ড ৬ বছর রাখতে হয়'])->assertSessionHas('success');

        $this->assertSame('refused', $request->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'core.security.data_request.refused')->exists());
    }

    public function test_late_requests_are_marked(): void
    {
        $request = DataRequests::create(User::factory()->create(), 'export', null);
        $request->forceFill(['due_at' => now()->subDays(5)])->save();

        $this->assertTrue($request->fresh()->isOverdue());
        $this->assertSame(-5, DataRequests::daysLeft($request->fresh()));

        $this->signInAdmin(['support']);
        $this->get(route('admin.data_requests.index'))->assertOk()->assertSee(__('data_requests.overdue', ['n' => \App\Support\Display::number(5)]));
    }

    public function test_support_can_view_but_not_decide(): void
    {
        $request = DataRequests::create(User::factory()->create(), 'export', null);
        $this->signInAdmin(['support']);

        $this->get(route('admin.data_requests.show', $request))->assertOk()->assertDontSee(__('data_requests.start_button'));
        $this->patch(route('admin.data_requests.start', $request))->assertForbidden();
        $this->assertSame('received', $request->fresh()->status);
    }

    public function test_admin_cannot_decide_own_request(): void
    {
        $admin = $this->signInAdmin(['super']);
        $request = DataRequests::create($admin, 'export', null);

        $this->patch(route('admin.data_requests.start', $request))->assertSessionHas('error', __('data_requests.msg.own_request'));
        $this->assertSame('received', $request->fresh()->status);
    }

    public function test_account_deletions_tab_lists_open_deletions(): void
    {
        $leaving = User::factory()->create(['name' => 'জামাল হোসেন']);
        AccountDeletion::request($leaving, 'web', 'other_app');

        $this->signInAdmin(['super']);
        $this->get(route('admin.data_requests.index', ['show' => 'account_deletions']))
            ->assertOk()
            ->assertSee('জামাল হোসেন');
    }

    /** Batch 49: the answer reaches the person in the app, in their language; no SMS that HisabDali would pay. */
    public function test_the_answer_reaches_the_person_in_the_app_only(): void
    {
        $rahim = User::factory()->create(['locale' => 'bn']);
        $mary = User::factory()->create(['locale' => 'en']);
        [$one, $two] = [DataRequests::create($rahim, 'export', null), DataRequests::create($mary, 'delete', null)];
        $this->signInAdmin(['super']);
        $this->patch(route('admin.data_requests.done', $one), ['decision_note' => 'কপি আমার তথ্য পাতায় আছে'])->assertSessionHas('success');
        $this->patch(route('admin.data_requests.refuse', $two), ['decision_note' => 'The law asks us to keep it'])->assertSessionHas('success');
        $this->assertSame(['in_app', 'in_app'], array_column(Notice::$sent, 'channel'));
        $this->assertStringContainsString('কপি আমার তথ্য পাতায় আছে', Notice::$sent[0]['text']);
        $this->assertStringContainsString('could not be done. Reason: The law asks us to keep it', Notice::$sent[1]['text']);
        $this->assertSame([1, 1], [\Illuminate\Support\Facades\DB::table('notifications')->where('channel', 'in_app')->where('user_id', $rahim->id)->count(), \Illuminate\Support\Facades\DB::table('notifications')->where('channel', 'in_app')->where('user_id', $mary->id)->count()]);
        $this->assertSame(0, \App\Modules\AccountSecurity\Models\OtpRequest::query()->count());
    }

    public function test_support_sees_the_guardian_by_the_last_four_digits(): void
    {
        $tanvir = User::factory()->create(['mobile' => '+8801711000011']);
        \App\Modules\Privacy\Support\Consents::sayAge($tanvir, true);
        $request = DataRequests::create($tanvir, 'delete', null);
        $this->signInAdmin(['support']);
        $this->get(route('admin.data_requests.show', $request))->assertOk()->assertSee(__('data_requests.is_minor'))->assertSee(__('data_requests.guardian_none'));
        \App\Modules\Policies\Models\PolicyDocument::query()->forceCreate(['doc_type' => 'terms', 'version' => '1.0', 'title_bn' => 'শর্ত', 'title_en' => 'Terms', 'body_bn' => 'লেখা', 'body_en' => 'Text', 'status' => 'published', 'published_at' => now()]);
        \App\Modules\Privacy\Support\Consents::guardianAgrees($tanvir, ['name' => 'মোঃ হাসান আলী', 'mobile' => '+8801711000009', 'relation' => 'father'], 'web');
        $this->get(route('admin.data_requests.show', $request))->assertOk()->assertSee('মোঃ হাসান আলী')->assertSee('০০০৯')->assertDontSee('1711000009')->assertDontSee('১৭১১০০০০০৯');
        $this->withSession(['locale' => 'en'])->get(route('admin.data_requests.show', $request))->assertOk()->assertSee('number ending 0009')->assertDontSee('data_requests.');
    }
}
