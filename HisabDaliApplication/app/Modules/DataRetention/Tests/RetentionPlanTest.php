<?php

namespace App\Modules\DataRetention\Tests;

use App\Models\AdminMfa;
use App\Models\Business;
use App\Models\User;
use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\DataRetention\Models\DataClassChange;
use App\Modules\DataRetention\Models\RetentionHold;
use App\Modules\DataRetention\Models\RetentionRun;
use App\Modules\DataRetention\Support\RetentionJob;
use App\Modules\DataRetention\Support\RetentionMode;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Support\Auth\Totp;
use App\Support\Privacy\Retention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M26.06 (batch 49) The pages: the plan in both languages, "count now", the switch (a list that was looked at, a fresh code, a reason, the
 * super admin only), the CSV, a shorter period that says first what it means, and the holds.
 */
class RetentionPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(DataClassSeeder::class);
        DataClassChange::query()->update(['created_at' => now()->subYear()]);
        Retention::flush();
        $this->super = $this->signInAdmin();
        $this->secret = Totp::newSecret();
        AdminMfa::query()->updateOrCreate(['user_id' => $this->super->getKey()], ['secret' => $this->secret, 'confirmed_at' => now()]);
    }

    protected function tearDown(): void
    {
        Retention::flush();
        parent::tearDown();
    }

    private function sms(string $at): void
    {
        $owner = User::factory()->create();
        $business = Business::query()->create(['owner_id' => $owner->id, 'name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার', 'status' => 'active']);
        DB::table('sms_messages')->insert(['id' => (string) Str::uuid7(), 'business_id' => $business->id, 'mobile' => '+8801711000001', 'body' => 'বাকি আছে', 'segments' => 1, 'unicode' => true, 'purpose' => 'dues', 'status' => 'sent', 'charged' => 1, 'gateway' => 'log', 'created_at' => $at, 'updated_at' => $at]);
    }

    /** A code the real clock takes; a used one counts again, so that the test need not wait half a minute. */
    private function code(): string
    {
        AdminMfa::query()->whereKey($this->super->getKey())->update(['last_used_step' => null]);

        return Totp::code($this->secret, Totp::step());
    }

    private function mode(array $more = []): array
    {
        return $more + ['mode' => 'real', 'run' => (string) RetentionRun::last()?->id, 'seen' => '1', 'reason' => 'তালিকা দেখে নিশ্চিত হয়েছি', 'code' => $this->code()];
    }

    public function test_the_plan_opens_before_and_after_a_count_in_both_languages(): void
    {
        $page = route('admin.data_retention.plan');
        $this->get($page)->assertOk()->assertSee('এখনো একবারও গোনা হয়নি')->assertSee('এখন মহড়া চলছে');
        $this->sms('2020-02-01 00:00:00');
        $this->post(route('admin.data_retention.count'))->assertRedirect($page)->assertSessionHas('success');
        $this->assertSame(1, DB::table('sms_messages')->count());
        $this->get($page)->assertOk()->assertSee('sms_messages')->assertSee('০১-০২-২০২০')->assertSee('শুধু তালিকা')->assertDontSee('retention_plan.')->assertDontSee('01711000001');

        $this->withSession(['locale' => 'en'])->get($page)->assertOk()->assertSee('This nightly job')->assertSee('Rehearsal')->assertDontSee('retention_plan.')->assertDontSee('data_holds.')->assertDontSee('এখন');
        $this->assertDoesNotMatchRegularExpression('/[ঀ-৿]/u', strip_tags(preg_replace('/<(header|nav|aside|footer).*?<\/\1>/s', '', (string) str($this->withSession(['locale' => 'en'])->get($page)->getContent())->after('<h1')) ?? ''));
    }

    public function test_the_deleting_is_switched_on_only_with_a_fresh_list_a_code_and_a_reason(): void
    {
        $go = route('admin.data_retention.mode');
        $this->post($go, $this->mode(['run' => (string) Str::uuid7()]))->assertSessionHas('error');
        $this->assertFalse(RetentionMode::isReal());

        RetentionJob::count($this->super->id);
        $this->post($go, $this->mode(['code' => '000000']))->assertSessionHasErrors('code');
        $this->post($go, ['reason' => '', 'seen' => null] + $this->mode())->assertSessionHasErrors(['reason', 'seen']);
        $this->assertFalse(RetentionMode::isReal());

        // Sent with the box as "no" by hand.
        $this->post($go, $this->mode(['seen' => '0']))->assertSessionHasErrors('seen');
        // A period was changed after the count: what would go is not what was looked at.
        $change = DataClassChange::query()->first();
        DataClassChange::query()->whereKey($change->getKey())->update(['created_at' => now()->addSecond()]);
        $this->post($go, $this->mode())->assertSessionHas('error', __('retention_plan.errors.no_list'));
        $this->assertFalse(RetentionMode::isReal());
        DataClassChange::query()->whereKey($change->getKey())->update(['created_at' => now()->subYear()]);

        // Counted again since the page was opened.
        $old = $this->mode();
        $this->travel(1)->minutes();
        RetentionJob::count($this->super->id);
        $this->post($go, ['code' => $this->code()] + $old)->assertSessionHas('error');
        $this->assertFalse(RetentionMode::isReal());

        // A list of last week.
        $this->travel(5)->days();
        $this->post($go, $this->mode())->assertSessionHas('error');
        $this->assertFalse(RetentionMode::isReal());

        RetentionJob::count($this->super->id);
        $this->travel(1)->minutes();
        $bangla = strtr($this->code(), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $this->post($go, $this->mode(['code' => $bangla]))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertTrue(RetentionMode::isReal());
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.retention.mode']);
        $this->get(route('admin.data_retention.plan'))->assertOk()->assertSee('আবার মহড়ায় ফিরুন')->assertSee('তালিকা দেখে নিশ্চিত হয়েছি');

        $this->travel(1)->minutes();
        $this->post($go, ['mode' => 'rehearsal', 'reason' => 'উকিলের কথায় থামালাম', 'code' => $this->code()])->assertSessionHas('success');
        $this->assertFalse(RetentionMode::isReal());
    }

    public function test_only_the_super_admin_switches_counts_and_holds(): void
    {
        $this->signInAdmin(['operations']);
        $this->get(route('admin.data_retention.plan'))->assertOk()->assertDontSee('মোছা চালু করুন');
        $this->post(route('admin.data_retention.mode'), $this->mode())->assertForbidden();
        $this->post(route('admin.data_retention.count'))->assertForbidden();
        $this->get(route('admin.data_holds.index'))->assertForbidden();
        $this->post(route('admin.data_holds.store'), [])->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.data_retention.plan'))->assertForbidden();
    }

    public function test_a_run_as_csv(): void
    {
        $this->sms('2020-02-01 00:00:00');
        $run = RetentionJob::count($this->super->id);
        $csv = $this->get(route('admin.data_retention.run_csv', $run))->assertOk()->streamedContent();
        $this->assertStringContainsString('messages,sms_messages,night,', $csv);
        $this->assertStringContainsString(',1,0,2020-02-01,0,0,', $csv);
        $this->assertStringNotContainsString('01711', $csv);
    }

    public function test_a_shorter_period_first_says_how_many_more_rows_go(): void
    {
        $this->sms(now()->subMonths(5)->toDateTimeString());
        $class = DataClass::query()->where('key', 'messages')->sole();
        $form = ['name_bn' => $class->name_bn, 'name_en' => $class->name_en, 'sensitivity' => $class->sensitivity, 'tables' => $class->tables, 'hosting_location' => $class->hosting_location, 'retention_months' => '৩', 'end_action' => 'delete', 'legal_basis' => $class->legal_basis, 'partners' => $class->partners, 'sort' => $class->sort, 'reason' => 'কম রাখলেই চলে, তাই কমালাম'];
        $go = route('admin.data_retention.update', $class);

        $this->from(route('admin.data_retention.edit', $class))->followingRedirects()->put($go, $form)->assertOk()->assertSee('আরও ১টি সারির')->assertSee('name="fewer"', false);
        $this->assertSame(12, $class->refresh()->retention_months);
        $this->put($go, ['fewer' => '1'] + $form)->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $s) => str_contains($s, '১ দিন পরে'));
        $this->assertSame(3, $class->refresh()->retention_months);
        $this->get(route('admin.data_retention.plan'))->assertOk()->assertSee('একদিন অপেক্ষা করছে');
        $this->put($go, ['end_action' => 'anonymise'] + $form)->assertSessionHasErrors('end_action');
        // Not shorter than the jobs need; longer needs no word.
        $this->put($go, ['retention_months' => '1', 'fewer' => '1'] + $form)->assertSessionHasErrors('retention_months');
        $this->put($go, ['retention_months' => '24'] + $form)->assertSessionHasNoErrors();
        // No class may take the address of these pages.
        $this->post(route('admin.data_retention.store'), ['key' => 'plan'] + $form)->assertSessionHasErrors('key');
    }

    public function test_a_hold_is_placed_looked_at_again_and_let_go(): void
    {
        $this->sms('2020-02-01 00:00:00');
        $this->sms('2020-02-01 00:00:00');
        [$first, $second] = Business::query()->orderBy('id')->get()->all();
        $form = ['subject_type' => 'business', 'who' => 'রহিম', 'reason' => 'থানার চিঠি ১২/২০২৭ অনুযায়ী', 'from_on' => now('Asia/Dhaka')->toDateString(), 'until_on' => now('Asia/Dhaka')->addDays(60)->toDateString()];
        $store = route('admin.data_holds.store');

        $this->get(route('admin.data_holds.create'))->assertOk();
        $this->post($store, [])->assertSessionHasErrors(['subject_type', 'reason', 'from_on', 'until_on']);
        $this->post($store, ['who' => 'নেই এমন কেউ'] + $form)->assertSessionHasErrors('who');
        $this->post($store, ['until_on' => now()->addDays(120)->toDateString()] + $form)->assertSessionHasErrors('until_on');
        // Two shops with that name: the admin picks.
        $this->from(route('admin.data_holds.create'))->followingRedirects()->post($store, $form)->assertOk()->assertSee('একাধিক পাওয়া গেছে')->assertSee($second->id);
        $this->assertSame(0, RetentionHold::query()->count());
        $this->post($store, ['subject_id' => $second->id] + $form)->assertSessionHasNoErrors();
        $hold = RetentionHold::query()->sole();
        $this->assertSame([$second->id, $this->super->id], [$hold->subject_id, $hold->placed_by]);
        // Once is enough. The owner's mobile finds the other shop, in Bangla digits too.
        $this->post($store, ['subject_id' => $second->id] + $form)->assertSessionHas('error');
        $mobile = strtr(substr((string) $first->owner()->first()->mobile, 3), array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
        $this->post($store, ['who' => $mobile] + $form)->assertSessionHasNoErrors();
        $this->post($store, ['subject_type' => 'class', 'class_key' => 'otp', 'who' => null] + $form)->assertSessionHasNoErrors();
        $this->assertSame(3, RetentionHold::query()->count());

        $this->get(route('admin.data_holds.index'))->assertOk()->assertSee('রহিম স্টোর')->assertDontSee('data_holds.');
        $this->get(route('admin.data_holds.show', $hold))->assertOk()->assertSee('থানার চিঠি');
        $this->withSession(['locale' => 'en'])->get(route('admin.data_holds.index', ['q' => 'OTP']))->assertOk()->assertSee('OTP codes')->assertDontSee('data_holds.');
        $this->withSession(['locale' => 'bn'])->get(route('admin.data_holds.edit', $hold))->assertOk();
        $this->put(route('admin.data_holds.update', $hold), ['reason' => 'নতুন চিঠি এসেছে, আরও রাখতে হবে', 'until_on' => now('Asia/Dhaka')->addDays(80)->toDateString()] + $form)->assertSessionHasNoErrors();
        $this->post(route('admin.data_holds.release', $hold), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('admin.data_holds.release', $hold), ['reason' => 'মামলা শেষ হয়েছে'])->assertSessionHas('success');
        $this->assertFalse($hold->refresh()->isOpen());
        $this->post(route('admin.data_holds.release', $hold), ['reason' => 'মামলা শেষ হয়েছে'])->assertSessionHas('error');
        $this->get(route('admin.data_holds.index', ['show' => 'released']))->assertOk()->assertSee('নতুন চিঠি');
        $this->assertSame(['admin.retention.hold_placed', 'admin.retention.hold_released', 'admin.retention.hold_reviewed'], DB::table('audit_logs')->where('event', 'like', 'admin.retention.hold%')->distinct()->orderBy('event')->pluck('event')->all());
    }

    public function test_the_launch_review_asks_for_it(): void
    {
        $check = fn () => collect(LaunchChecks::all())->firstWhere('key', 'retention');
        $this->assertFalse($check()['ok']);
        $this->assertStringContainsString('/admin/data-retention/plan', LaunchChecks::words($check(), 'fix'));
        \App\Models\Setting::query()->updateOrCreate(['key' => RetentionMode::KEY], ['value' => ['mode' => 'real']]);
        $this->assertTrue($check()['ok']);
    }
}
