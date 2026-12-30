<?php

namespace App\Modules\Breaches\Tests;

use App\Http\Middleware\AdminAccess;
use App\Models\AdminMfa;
use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentEvent;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Modules\Breaches\Support\BreachException;
use App\Modules\Breaches\Support\BreachMessenger;
use App\Modules\Breaches\Support\BreachNotices;
use App\Modules\Breaches\Support\Breaches;
use App\Modules\Breaches\Support\Severity;
use App\Modules\DataExports\Models\DataExport;
use App\Support\Auth\Totp;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * M26.08 Data breach response. Written by hand (not run yet). Covers the
 * reference numbers (BR-M26.08-03), NTF-34 by SMS to Super admins
 * (AC-M26.08-01), one incident per alert (§9), holds at triage
 * (AC-M26.08-03, stand-in columns), the Support admin's limited view
 * (AC-M26.08-08), notice approval without the lawyer review refused
 * (AC-M26.08-02), the notice to users, guardians, deleted users and party
 * owners (AC-M26.08-04, FR-M26.08-10), closing without the outcome
 * (AC-M26.08-06), the deadline reminders (AC-M26.08-07), "sign out listed
 * users" without revoking devices (FR-M26.08-06, AC-M26.08-05), expiring
 * export files, VERSION_CONFLICT, the append-only history and the CSV limit.
 */
class BreachTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notice::$sent = [];
        BreachMessenger::$push = [];
    }

    /** An admin with these roles and a confirmed authenticator; returns [user, secret]. */
    private function admin(array $roles): array
    {
        $user = User::factory()->create();
        $admin = new PlatformAdmin(['mobile' => $user->mobile, 'roles' => $roles, 'reason' => 'পরীক্ষার জন্য অ্যাডমিন']);
        $admin->forceFill(['user_id' => $user->getKey(), 'name' => $user->name, 'status' => PlatformAdmin::ACTIVE])->save();
        $secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $user->getKey(), 'secret' => $secret, 'confirmed_at' => now()]);

        return [$user->fresh(), $secret];
    }

    private function code(string $secret): string
    {
        return Totp::code($secret, Totp::step());
    }

    private function openOne(User $by, array $extra = []): BreachIncident
    {
        return Breaches::open($extra + [
            'summary' => 'ছবির লিংক লগইন ছাড়াই খুলছে বলে অভিযোগ',
            'detected_at' => now()->subHour()->toIso8601String(),
            'detection_source' => 'support',
        ], $by);
    }

    private function triage(BreachIncident $incident, User $by, array $fields = []): BreachIncident
    {
        return Breaches::update($incident->fresh(), $fields + [
            'severity' => 'high', 'exposure' => 'confirmed', 'data_categories' => ['personal', 'sensitive_personal'],
            'systems' => ['object_storage'], 'estimated_subjects' => 2, 'affected_scope' => 'দুটি ব্যবসার জমির দলিলের ছবি',
        ], 'মূল্যায়ন করা হলো, মাত্রা বেশি', $incident->fresh()->version, $by);
    }

    private function subject(BreachIncident $incident, string $type, string $id, ?string $businessId = null): void
    {
        BreachIncidentSubject::query()->create([
            'incident_id' => $incident->getKey(), 'subject_type' => $type, 'subject_id' => $id, 'business_id' => $businessId,
            'data_categories' => ['personal'], 'notice_status' => 'pending', 'source' => 'query',
        ]);
    }

    private function readyNotice(BreachIncident $incident, User $by, bool $lawyer = true): BreachIncident
    {
        if ($lawyer) {
            $incident = Breaches::decide($incident->fresh(), [
                'report_needed' => 'yes', 'notify_needed' => 'yes', 'decision_reason' => null,
                'lawyer_reviewed_at' => now()->subMinute()->toIso8601String(), 'lawyer_reference' => 'memo 13-01',
            ], $incident->fresh()->version, $by);
        }

        $vars = BreachNotices::draft($incident->fresh());
        $vars['what_happened_en'] = 'For some hours, 2 photos of your land deed could be opened without signing in.';
        $vars['what_we_did_bn'] = 'আমরা লিংক বন্ধ করেছি এবং চাবি বদলেছি।';
        $vars['what_we_did_en'] = 'We closed the links and changed the keys.';

        return BreachNotices::save($incident, $vars, ['in_app', 'push', 'sms'], $by);
    }

    public function test_opening_gives_the_yearly_reference_and_texts_super_admins(): void
    {
        Carbon::setTestNow('2027-01-12 04:05:00'); // 10:05 in Dhaka
        [$super] = $this->admin(['super']);
        [$ops] = $this->admin(['operations']);
        $this->actingAs($ops, 'admin')->withSession([
            AdminAccess::SIGNED_IN_AT => time(), AdminAccess::MFA_AT => time(), AdminAccess::LAST_SEEN => time(),
        ]);
        $this->freshAccess();

        $this->post(route('admin.breach_incidents.store'), [
            'summary' => 'ছবির লিংক লগইন ছাড়াই খুলছে বলে একজন ব্যবহারকারী জানিয়েছেন',
            'detected_at' => '2027-01-12 10:05',
            'detection_source' => 'support',
        ])->assertRedirect();

        $incident = BreachIncident::query()->sole();
        $this->assertSame('BR-27-0001', $incident->ref);
        $this->assertSame('open', $incident->status);
        $this->assertSame((string) $ops->getKey(), (string) $incident->opened_by);
        $this->assertTrue(AuditLog::query()->where('event', 'admin.breach.opened')->exists());
        $this->assertSame('opened', $incident->events()->first()->kind);

        $sms = array_values(array_filter(Notice::$sent, fn ($n) => $n['channel'] === 'sms'));
        $this->assertCount(1, $sms); // the one Super admin (no on-call admins set)
        $this->assertStringContainsString('BR-27-0001', $sms[0]['text']);

        $this->assertSame('BR-27-0002', $this->openOne($super)->ref);

        // A full mobile number in the summary is refused.
        $this->post(route('admin.breach_incidents.store'), ['summary' => 'অভিযোগকারী ০১৭১১০০০০০১ নম্বর থেকে ফোন করেছেন', 'detected_at' => '2027-01-12 10:05', 'detection_source' => 'support'])
            ->assertSessionHasErrors('summary');
    }

    public function test_one_incident_per_alert(): void
    {
        [$super] = $this->admin(['super']);
        $alertId = (string) Str::uuid();
        DB::table('system_alerts')->insert([
            'id' => $alertId, 'rule_key' => 'security.cross_business', 'scope_key' => 'platform', 'severity' => 'critical',
            'status' => 'firing', 'value' => 1, 'threshold' => 1, 'unit' => 'count', 'context' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $first = $this->openOne($super, ['system_alert_id' => $alertId]);
        $this->assertSame('alert', $first->detection_source);

        try {
            $this->openOne($super, ['system_alert_id' => $alertId]);
            $this->fail('a second incident was opened from the same alert');
        } catch (BreachException $e) {
            $this->assertSame(__('breaches.msg.alert_already_linked', ['ref' => $first->ref]), $e->getMessage());
        }
    }

    public function test_triage_places_the_log_hold_and_legal_holds(): void
    {
        Carbon::setTestNow('2027-01-12 04:20:00'); // 10:20 in Dhaka
        [$super] = $this->admin(['super']);
        $incident = $this->openOne($super, ['detected_at' => '2027-01-12T04:05:00Z', 'started_at' => '2027-01-11T21:40:00Z']);
        $owner = User::factory()->create();
        $this->subject($incident, 'user', (string) $owner->getKey());

        $this->assertSame('high', Severity::suggest(['personal', 'sensitive_personal'], 'confirmed', 2));
        $incident = $this->triage($incident, $super);

        // started 12/01 03:40 Dhaka − 24 hours = 11/01 03:40 Dhaka.
        $this->assertSame('2027-01-11 03:40', $incident->log_hold_from->timezone('Asia/Dhaka')->format('Y-m-d H:i'));
        $this->assertNull($incident->log_hold_until);
        $this->assertNotNull($incident->triaged_at);
        $this->assertTrue(Breaches::isLogHeld(Carbon::parse('2027-01-11T22:00:00Z')));
        $this->assertFalse(Breaches::isLogHeld(Carbon::parse('2027-01-10T00:00:00Z')));
        $this->assertSame([(string) $owner->getKey()], Breaches::heldSubjects('user'));
        $this->assertTrue($incident->events()->where('kind', 'hold_placed')->exists());

        // A rise to high sends MSG-M26.08-02 again.
        $this->assertCount(2, array_filter(Notice::$sent, fn ($n) => $n['channel'] === 'sms'));
    }

    public function test_support_admin_sees_only_the_status_of_their_own_incident(): void
    {
        [$super] = $this->admin(['super']);
        $other = $this->openOne($super);
        $this->signInAdmin(['support']);

        $this->post(route('admin.breach_incidents.store'), ['summary' => 'একজন কৃষক জানিয়েছেন অন্য দোকানের পক্ষ দেখা যাচ্ছে', 'detected_at' => now('Asia/Dhaka')->format('Y-m-d H:i'), 'detection_source' => 'support'])
            ->assertRedirect();
        $mine = BreachIncident::query()->whereKeyNot($other->getKey())->sole();

        $this->get(route('admin.breach_incidents.index'))->assertOk()->assertSee($mine->ref)->assertDontSee($other->ref);
        $this->get(route('admin.breach_incidents.show', $mine))->assertOk()->assertSee($mine->ref);
        $this->get(route('admin.breach_incidents.show', $other))->assertForbidden();
        $this->get(route('admin.breach_incidents.subjects', $mine))->assertForbidden();
        $this->patch(route('admin.breach_incidents.update', $mine), ['version' => 1, 'summary' => $mine->summary, 'note' => 'চেষ্টা করে দেখা হলো'])->assertForbidden();
    }

    public function test_notice_needs_the_lawyer_review(): void
    {
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);
        $user = User::factory()->create();
        $this->subject($incident, 'user', (string) $user->getKey());
        $incident = $this->readyNotice($incident, $super, lawyer: false);
        Notice::$sent = [];

        try {
            BreachNotices::approve($incident->fresh(), $this->code($secret), $super);
            $this->fail('the notice was approved without the lawyer review');
        } catch (BreachException $e) {
            $this->assertSame(__('breaches.msg.lawyer_review_required'), $e->getMessage());
        }

        $this->assertNull($incident->fresh()->notice_approved_at);
        $this->assertSame([], Notice::$sent);
        $this->assertSame('pending', BreachIncidentSubject::query()->sole()->notice_status);
    }

    public function test_approved_notice_reaches_users_guardians_and_party_owners(): void
    {
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);

        $farmer = User::factory()->create(['locale' => 'bn']);
        $gone = User::factory()->create();
        $gone->forceFill(['status' => 'deleted'])->save();
        $owner = User::factory()->create();
        $business = BusinessSetup::create($owner, ['name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $partyId = (string) Str::uuid();
        DB::table('parties')->insert(['id' => $partyId, 'business_id' => $business->getKey(), 'name' => 'করিম মিয়া', 'created_at' => now(), 'updated_at' => now()]);

        $this->subject($incident, 'user', (string) $farmer->getKey());
        $this->subject($incident, 'user', (string) $gone->getKey());
        $this->subject($incident, 'party', $partyId, (string) $business->getKey());
        $incident = $this->readyNotice($incident, $super);
        Notice::$sent = [];

        $this->assertSame(3, BreachNotices::approve($incident->fresh(), $this->code($secret), $super));

        $rows = BreachIncidentSubject::query()->get()->keyBy('subject_id');
        $this->assertSame('sent', $rows[$farmer->getKey()]->notice_status);
        $this->assertSame('sent', $rows[$farmer->getKey()]->sms_status);
        $this->assertSame('not_contactable', $rows[$gone->getKey()]->notice_status);
        $this->assertSame('not_required', $rows[$partyId]->notice_status);
        $this->assertNotNull($incident->fresh()->users_notified_at);

        $inApp = array_values(array_filter(Notice::$sent, fn ($n) => $n['channel'] === 'in_app' && $n['to'] === (string) $farmer->getKey()));
        $this->assertStringStartsWith(__('breaches.msg.notice_in_app_title', [], 'bn'), $inApp[0]['text']);
        $sms = array_values(array_filter(Notice::$sent, fn ($n) => $n['channel'] === 'sms'));
        $this->assertCount(1, $sms);
        $this->assertSame(BreachMessenger::smsText('bn'), $sms[0]['text']);
        $this->assertLessThanOrEqual(2, BreachMessenger::segments($sms[0]['text']));
        $this->assertCount(1, BreachMessenger::$push);
        $party = array_values(array_filter(Notice::$sent, fn ($n) => $n['to'] === (string) $owner->getKey()));
        $this->assertStringContainsString('করিম মিয়া', $party[0]['text']);
        $this->assertTrue(AuditLog::query()->where('event', 'admin.breach.notice_sent')->exists());
    }

    public function test_sms_over_the_day_cap_waits(): void
    {
        config(['hisabdali.breach.sms_daily_cap' => 1]);
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->subject($incident, 'user', (string) $a->getKey());
        $this->subject($incident, 'user', (string) $b->getKey());
        $incident = $this->readyNotice($incident, $super);

        BreachNotices::approve($incident->fresh(), $this->code($secret), $super);
        $this->assertSame(1, BreachIncidentSubject::query()->where('sms_status', 'waiting')->count());
        $this->assertSame(1, Breaches::pendingCount($incident));

        $this->travel(25)->hours(); // always a new day in Dhaka
        BreachNotices::runWaves();
        $this->assertSame(0, Breaches::pendingCount($incident));
    }

    public function test_close_needs_root_cause_actions_lessons_and_outcome(): void
    {
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);
        Breaches::action($incident->fresh(), 'manual', ['what' => 'rotate_keys'], 'সাইন করা লিংকের চাবি বদলানো হয়েছে', $this->code($secret), $super);
        $incident = Breaches::markContained($incident->fresh(), 'স্টোরেজ নীতি আগের অবস্থায় ফেরানো হয়েছে', $incident->fresh()->version, $super);
        $this->assertSame('contained', $incident->status);

        try {
            Breaches::close($incident, ['root_cause' => 'ডিপ্লয় স্ক্রিপ্ট বাকেট নীতি মুছে দিয়েছিল', 'actions_taken' => 'নীতি পরীক্ষা CI-তে যোগ করা হয়েছে', 'lessons' => 'নীতির পরিবর্তন নজরে রাখা হবে সবসময়'], $incident->version, $super);
            $this->fail('closed without an outcome');
        } catch (BreachException $e) {
            $this->assertSame(__('breaches.msg.close_incomplete'), $e->getMessage());
        }

        // no_report_needed also needs the lawyer review.
        try {
            Breaches::close($incident, ['root_cause' => 'ডিপ্লয় স্ক্রিপ্ট বাকেট নীতি মুছে দিয়েছিল', 'actions_taken' => 'নীতি পরীক্ষা CI-তে যোগ করা হয়েছে', 'lessons' => 'নীতির পরিবর্তন নজরে রাখা হবে সবসময়', 'outcome' => 'no_report_needed'], $incident->version, $super);
            $this->fail('closed without the lawyer review');
        } catch (BreachException $e) {
            $this->assertSame(__('breaches.msg.lawyer_review_required'), $e->getMessage());
        }

        $this->assertSame('contained', $incident->fresh()->status);
    }

    public function test_deadline_reminders_at_50_75_and_90_percent(): void
    {
        config(['hisabdali.breach.report_deadline_hours' => 72]);
        Carbon::setTestNow('2027-01-12 04:05:00'); // 10:05 in Dhaka
        [$super] = $this->admin(['super']);
        $incident = $this->openOne($super, ['detected_at' => now()->toIso8601String()]);
        $this->assertSame('2027-01-15 10:05', $incident->report_due_at->timezone('Asia/Dhaka')->format('Y-m-d H:i'));

        Carbon::setTestNow('2027-01-13 16:04:00'); // 22:04 Dhaka, one minute early
        $this->assertSame(0, Breaches::reminders());
        Carbon::setTestNow('2027-01-13 16:05:00'); // 13/01 22:05 Dhaka: 50 %
        $this->assertSame(1, Breaches::reminders());
        Carbon::setTestNow('2027-01-14 10:05:00'); // 14/01 16:05 Dhaka: 75 %
        $this->assertSame(1, Breaches::reminders());
        Carbon::setTestNow('2027-01-14 20:53:00'); // 15/01 02:53 Dhaka: 90 %
        $this->assertSame(1, Breaches::reminders());
        $this->assertSame(0, Breaches::reminders());
        $this->assertSame([50, 75, 90], $incident->fresh()->reminders_sent);
        $this->assertSame(3, $incident->events()->where('kind', 'reminder')->count());
    }

    public function test_sign_out_listed_users_expires_tokens_but_keeps_devices(): void
    {
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);
        $farmer = User::factory()->create(['remember_token' => 'old-token']);
        $device = UserDevice::query()->forceCreate([
            'user_id' => $farmer->getKey(), 'device_uuid' => (string) Str::uuid(), 'device_code' => 'A1B2',
            'platform' => 'android', 'signed_in_at' => now(),
        ]);
        $this->subject($incident, 'user', (string) $farmer->getKey());

        $this->assertSame(1, Breaches::action($incident->fresh(), 'sign_out_users', [], 'তালিকার ব্যবহারকারীদের সাইন আউট করা হলো', $this->code($secret), $super));

        $this->assertNull($device->fresh()->revoked_at);
        $this->assertNotSame('old-token', $farmer->fresh()->remember_token);
        $this->assertTrue(AuditLog::query()->where('event', 'core.account.token.expired_by_admin')->where('subject_id', $farmer->getKey())->exists());
        $this->assertTrue(AuditLog::query()->where('event', 'admin.breach.action_taken')->exists());
        $this->assertNotNull($incident->fresh()->containment_started_at);

        // A wrong code does nothing.
        $this->expectException(BreachException::class);
        Breaches::action($incident->fresh(), 'sign_out_all', [], 'সবাইকে সাইন আউট করার চেষ্টা', '000000', $super);
    }

    public function test_expire_exports_action(): void
    {
        [$super, $secret] = $this->admin(['super']);
        $incident = $this->openOne($super);
        $export = DataExport::query()->forceCreate([
            'user_id' => User::factory()->create()->getKey(), 'scope' => 'personal', 'format' => 'full', 'language' => 'bn',
            'status' => 'ready', 'requested_at' => now(), 'ready_at' => now(), 'expires_at' => now()->addDays(7), 'parts' => [],
        ]);

        $this->assertSame(1, Breaches::action($incident, 'expire_exports', ['scope' => 'all'], 'সতর্কতা হিসেবে সব ফাইল বন্ধ', $this->code($secret), $super));
        $this->assertSame('breach_response', $export->fresh()->expired_reason);
    }

    /** Batch 49: owners have the switch themselves now, so a stopped module stays shut until an admin opens the rollout. */
    public function test_a_module_stopped_after_a_breach_cannot_be_switched_on_by_an_owner(): void
    {
        $this->seed(\App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder::class);
        [$super, $secret] = $this->admin(['super']);
        ['business' => $shop] = $this->signInOwner('retail');
        $this->get('/panel/items')->assertOk();

        $this->assertSame(1, Breaches::action($this->openOne($super), 'module_off', ['module' => 'M14'], 'কাউন্টারের পাতা থামানো হলো', $this->code($secret), $super));

        $this->assertSame('off', \App\Modules\ModuleRegistry\Support\ModuleCatalog::rollout('M14'));
        $this->assertArrayNotHasKey('M14', \App\Modules\ModuleRegistry\Support\BusinessModules::offered($shop->fresh()));
        $this->put(route('panel.modules.update', 'M14'), ['on' => 1, 'confirm_dependencies' => 1])->assertNotFound();
        $this->assertFalse(in_array('M14', \App\Support\Fields\CustomFields::modulesOn($shop->fresh()), true));
    }

    public function test_version_conflict_and_append_only_history(): void
    {
        [$super] = $this->admin(['super']);
        $incident = $this->openOne($super);
        $this->triage($incident, $super);

        try {
            Breaches::update($incident, ['severity' => 'low'], 'পুরোনো পাতা থেকে রাখা হলো', 1, $super);
            $this->fail('a stale version was accepted');
        } catch (BreachException $e) {
            $this->assertSame('VERSION_CONFLICT', $e->errorCode);
        }

        $event = BreachIncidentEvent::query()->first();
        $this->expectException(LogicException::class);
        $event->update(['body' => 'বদলানোর চেষ্টা']);
    }

    public function test_csv_list_is_checked(): void
    {
        config(['hisabdali.breach.csv_max_rows' => 2]);
        [$super] = $this->admin(['super']);
        $incident = $this->triage($this->openOne($super), $super);
        $users = User::factory()->count(3)->create();

        $file = UploadedFile::fake()->createWithContent('list.csv', "subject_type,subject_id\n".$users->map(fn ($u) => 'user,'.$u->getKey())->implode("\n"));

        try {
            Breaches::importCsv($incident, $file->getRealPath(), [], $super);
            $this->fail('more rows than allowed were accepted');
        } catch (BreachException $e) {
            $this->assertSame(__('breaches.msg.csv_invalid', ['row' => 4, 'reason' => __('breaches.msg.csv_too_many', ['max' => 2])]), $e->getMessage());
        }

        $two = UploadedFile::fake()->createWithContent('two.csv', "subject_type,subject_id\nuser,".$users[0]->getKey()."\nuser,".$users[0]->getKey());
        $this->assertSame(1, Breaches::importCsv($incident, $two->getRealPath(), [], $super));
        $this->assertTrue(BreachIncidentSubject::query()->sole()->legal_hold);
    }
}
