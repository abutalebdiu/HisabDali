<?php

namespace App\Modules\Breaches\Tests;

use App\Models\AdminMfa;
use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Models\OtpRequest;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Notice;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Modules\Breaches\Support\BreachException;
use App\Modules\Breaches\Support\BreachMessenger;
use App\Modules\Breaches\Support\BreachNotices;
use App\Modules\Breaches\Support\Breaches;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Tests\FakeSmsGateway;
use App\Support\Auth\Totp;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M26.08 The notice of a breach really goes: in the app (pinned), by SMS with the gateway's answer, to guardians and owners; day limit, tries, two rounds, a stop, a server without SMS. Added by hand (batch 49). */
class BreachNoticeSendTest extends TestCase
{
    use RefreshDatabase;

    private FakeSmsGateway $gateway;

    private User $super;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Notice::$sent = [];
        BreachMessenger::$push = [];
        Carbon::setTestNow('2027-01-13 10:00:00'); // 16:00 in Dhaka
        $this->gateway = new FakeSmsGateway;
        $this->app->instance(SmsGateway::class, $this->gateway);
        $this->super = $this->signInAdmin(['super']);
        $this->secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $this->super->getKey(), 'secret' => $this->secret, 'confirmed_at' => now()]);
    }

    protected function tearDown(): void
    {
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    private function minor(array $as = []): User
    {
        foreach (['terms', 'privacy'] as $type) {
            (new PolicyDocument(['doc_type' => $type, 'version' => '1.0', 'title_bn' => 'নীতি', 'title_en' => 'Policy', 'body_bn' => 'লেখা', 'body_en' => 'Text']))->forceFill(['status' => PolicyDocument::PUBLISHED, 'published_at' => now()])->save();
        }

        return tap($this->person($as + ['is_minor' => true]), fn (User $u) => Consents::recordRegistration($u, 'app', true, ['name' => 'মোঃ হাসান আলী', 'mobile' => '+8801711000009', 'relation' => 'father']));
    }

    private function code(): string
    {
        return Totp::code($this->secret, Totp::step());
    }

    private function person(array $as = []): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->forceFill($as)->save());
    }

    /** @param list<array{0: string, 1: string, 2?: string}> $subjects */
    private function incident(array $subjects, array $channels = ['in_app', 'push', 'sms'], bool $lawyer = true): BreachIncident
    {
        $incident = Breaches::open(['summary' => 'ছবির লিংক লগইন ছাড়াই খুলছে বলে অভিযোগ', 'detected_at' => now()->subHour()->toIso8601String(), 'detection_source' => 'support'], $this->super);
        $incident = Breaches::update($incident->fresh(), ['severity' => 'medium', 'exposure' => 'confirmed', 'data_categories' => ['personal'], 'systems' => ['object_storage'], 'estimated_subjects' => 2,
            'affected_scope' => 'দুটি ব্যবসার জমির দলিলের ছবি'], 'মূল্যায়ন করা হলো', $incident->fresh()->version, $this->super);

        foreach ($subjects as $s) {
            BreachIncidentSubject::query()->create(['incident_id' => $incident->getKey(), 'subject_type' => $s[0], 'subject_id' => $s[1], 'business_id' => $s[2] ?? null, 'data_categories' => ['personal'], 'source' => 'query']);
        }
        if ($lawyer) {
            Breaches::decide($incident->fresh(), ['report_needed' => 'yes', 'notify_needed' => 'yes', 'decision_reason' => null, 'lawyer_reviewed_at' => now()->subMinute()->toIso8601String(), 'lawyer_reference' => 'memo 13-01'],
                $incident->fresh()->version, $this->super);
        }

        BreachNotices::save($incident->fresh(), ['what_happened_en' => 'For some hours 2 photos could be opened without signing in.', 'what_we_did_bn' => 'আমরা লিংক বন্ধ করেছি এবং চাবি বদলেছি।',
            'what_we_did_en' => 'We closed the links and changed the keys.'] + BreachNotices::draft($incident->fresh()), $channels, $this->super);
        // The news of the opening to the admins is not what these tests look at.
        $this->gateway->sent = [];

        return $incident->fresh();
    }

    private function approve(BreachIncident $incident): BreachIncident
    {
        BreachNotices::approve($incident->fresh(), $this->code(), $this->super);

        return $incident->fresh();
    }

    private function row(User|string $subject): BreachIncidentSubject
    {
        return BreachIncidentSubject::query()->where('subject_id', $subject instanceof User ? $subject->getKey() : $subject)->sole();
    }

    private function shop(User $owner): Business
    {
        return BusinessSetup::create($owner, ['name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
    }

    public function test_the_news_of_an_incident_goes_to_admins_in_the_app_and_by_sms(): void
    {
        $ops = $this->person();
        $admin = new PlatformAdmin(['mobile' => $ops->mobile, 'roles' => ['operations'], 'reason' => 'পরীক্ষার জন্য']);
        $admin->forceFill(['user_id' => $ops->getKey(), 'name' => 'ওপস', 'status' => PlatformAdmin::ACTIVE])->save();
        $incident = Breaches::open(['summary' => 'ছবির লিংক লগইন ছাড়াই খুলছে', 'detected_at' => now()->toIso8601String(), 'detection_source' => 'support'], $this->super);

        // By SMS to the super admin only, paid by HisabDali and written down.
        $this->assertCount(1, $this->gateway->sent);
        $this->assertStringContainsString($incident->ref, $this->gateway->sent[0]['body']);
        $this->assertSame(['notice', 'breach_admin', 'sent'], array_values(OtpRequest::query()->sole()->only(['kind', 'purpose', 'state'])));
        $rows = Notification::query()->where('type', 'security.breach_admin')->where('channel', 'in_app')->get();
        $this->assertEqualsCanonicalizing([(string) $ops->getKey(), (string) $this->super->getKey()], $rows->pluck('user_id')->map(strval(...))->all());
        $this->assertSame('/admin/breaches/'.$incident->getKey(), $rows[0]->safeUrl());
        // The SMS of admins are not taken off the day limit of notices to people.
        $this->assertSame(5000, BreachNotices::smsLeftToday());
    }

    public function test_people_get_the_notice_in_their_language_pinned_and_without_a_link(): void
    {
        [$bn, $en] = [$this->person(['locale' => 'bn']), $this->person(['locale' => 'en'])];
        $this->approve($this->incident([['user', (string) $bn->getKey()], ['user', (string) $en->getKey()]]));

        foreach ([[$bn, 'আপনার তথ্য নিয়ে জরুরি নিরাপত্তা নোটিশ', 'আমরা লিংক বন্ধ করেছি'], [$en, 'Urgent security notice about your data', 'We closed the links']] as [$user, $title, $body]) {
            $row = Notification::query()->where('user_id', $user->getKey())->where('channel', 'in_app')->sole();
            $this->assertSame(['security.breach_notice', 'security', true, null, $title], [$row->type, $row->group_key, $row->pinned, $row->url, $row->title]);
            $this->assertStringContainsString($body, $row->body);
            $this->assertStringNotContainsString('http', $row->body);
            $this->assertSame(['sent', 'sent', (string) $user->getKey()], [$this->row($user)->notice_status, $this->row($user)->sms_status, (string) $this->row($user)->told_user_id]);
            $this->assertStringNotContainsString($title, (string) Notification::query()->where('user_id', $user->getKey())->where('channel', 'push')->value('body'));
        }

        $this->assertSame([BreachMessenger::smsText('bn'), BreachMessenger::smsText('en')], array_column($this->gateway->sent, 'body'));
        $this->assertStringNotContainsString('http', implode(array_column($this->gateway->sent, 'body')));

        // On top and as a banner until it is opened itself: "all read" leaves it.
        $this->actingAs($bn);
        $this->freshAccess();
        $this->travel(5)->minutes();
        Notice::inApp($bn, 'পরের খবর');
        $this->get(route('account.home'))->assertOk()->assertSee('আপনার তথ্য নিয়ে জরুরি নিরাপত্তা নোটিশ')->assertDontSee('আমরা লিংক বন্ধ করেছি');
        $this->get(route('account.notices'))->assertOk()->assertSeeInOrder(['আমরা লিংক বন্ধ করেছি', 'পরের খবর']);
        $this->post(route('account.notices.read_all'))->assertRedirect();
        $this->assertSame(0, Notify::markAllRead($bn));
        $this->assertCount(1, Notify::pinned($bn));
        $this->get(route('account.notices.open', Notify::pinned($bn)[0]->id))->assertRedirect(route('account.notices'));
        $this->assertCount(0, Notify::pinned($bn));
        $this->get(route('account.home'))->assertOk()->assertDontSee('আপনার তথ্য নিয়ে জরুরি নিরাপত্তা নোটিশ');
    }

    public function test_the_guardian_of_a_minor_hears_of_it_and_the_sms_names_nobody(): void
    {
        $young = $this->minor(['name' => 'তানভীর আলম']);
        $incident = $this->incident([['user', (string) $young->getKey()]]);
        $this->assertSame(['people' => 1, 'owners' => 0, 'guardians' => 1, 'sms' => 2], array_slice(BreachNotices::plan($incident), 0, 4));
        $this->approve($incident);

        $this->assertSame([(string) $young->mobile, '+8801711000009'], array_column($this->gateway->sent, 'to'));
        $this->assertSame(BreachMessenger::guardianText(), $this->gateway->sent[1]['body']);
        $this->assertStringNotContainsString('তানভীর', $this->gateway->sent[1]['body']);
        $this->assertSame(['sent', 'sent'], [$this->row($young)->sms_status, $this->row($young)->guardian_sms]);
        // Both count for the day.
        $this->assertSame(4998, BreachNotices::smsLeftToday());

        foreach ([null, '01911000000'] as $phone) {
            config(['hisabdali.help.support.phone' => $phone]);
            foreach (['bn', 'en'] as $l) {
                $this->assertLessThanOrEqual(2, BreachMessenger::segments(BreachMessenger::guardianText($l)), $l.$phone);
                $this->assertLessThanOrEqual(2, BreachMessenger::segments(BreachMessenger::smsText($l)), $l.$phone);
                $this->assertSame($phone !== null, str_contains(BreachMessenger::smsText($l), '01911000000'));
            }
        }
    }

    public function test_a_failed_sms_is_tried_again_and_then_named_failed(): void
    {
        $a = $this->person();
        $b = $this->person();
        $this->gateway->refuse = [substr((string) $a->mobile, -4)];
        $incident = $this->approve($this->incident([['user', (string) $a->getKey()], ['user', (string) $b->getKey()]]));

        $this->assertSame(['sent', 'waiting', 1], [$this->row($a)->notice_status, $this->row($a)->sms_status, $this->row($a)->sms_attempts]);
        $this->assertSame('sent', $this->row($b)->sms_status);
        $this->assertNull($incident->users_notified_at);
        $this->assertSame(1, OtpRequest::query()->where('purpose', 'breach')->where('state', 'failed')->where('reason', 'gateway_failed')->count());

        BreachNotices::runWaves(); // too early
        $this->assertSame(1, $this->row($a)->sms_attempts);
        $this->travel(6)->minutes();
        BreachNotices::runWaves();
        $this->assertSame(['waiting', 2], [$this->row($a)->sms_status, $this->row($a)->sms_attempts]);
        $this->travel(31)->minutes();
        BreachNotices::runWaves();
        $this->assertSame(['failed', 3], [$this->row($a)->sms_status, $this->row($a)->sms_attempts]);
        $this->assertSame(['sent' => 1, 'failed' => 1], collect(BreachNotices::smsCounts($incident))->sortKeysDesc()->all());
        $this->assertNotNull($incident->fresh()->users_notified_at);

        // b was not told twice, and nothing goes on after the end.
        $events = $incident->events()->count();
        $this->travel(1)->days();
        BreachNotices::runWaves();
        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame($events, $incident->events()->count());
    }

    public function test_the_day_limit_holds_the_rest_for_the_next_day_and_admins_hear_once(): void
    {
        config(['hisabdali.breach.sms_daily_cap' => 1]);
        $people = [$this->person(), $this->person()];
        $incident = $this->approve($this->incident(array_map(fn ($u) => ['user', (string) $u->getKey()], $people)));

        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(['sent', 'waiting'], [$this->row($people[0])->sms_status, $this->row($people[1])->sms_status]);
        // In the app both have it at once.
        $this->assertSame(2, Notification::query()->where('type', 'security.breach_notice')->where('channel', 'in_app')->count());
        $news = fn () => Notification::query()->where('type', 'security.breach_admin')->where('body', 'like', '%SMS সীমায়%')->count();
        $this->assertSame(1, $news());
        $this->travel(1)->minutes();
        BreachNotices::runWaves();
        $this->assertSame([1, 1], [$news(), $incident->events()->where('kind', 'notice_wave')->count()]);

        $this->travel(9)->hours();
        BreachNotices::runWaves();
        $this->assertCount(2, $this->gateway->sent);
        $this->assertSame(0, Breaches::pendingCount($incident));
    }

    public function test_a_server_without_sms_keeps_them_waiting(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]]);

        foreach (['off', 'log'] as $mode) {
            CodeSms::$fakeMode = $mode;
            $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->assertSee(__('breaches.plan.sms_off'))->assertSee(__('breaches.plan.push_off'));
        }

        $incident = $this->approve($incident);
        $this->travel(2)->days();
        BreachNotices::runWaves();
        $this->assertSame([[], 'sent', 'waiting', 0], [$this->gateway->sent, $this->row($user)->notice_status, $this->row($user)->sms_status, $this->row($user)->sms_attempts]);
        $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->assertSee(__('breaches.plan.sms_off'));

        CodeSms::$fakeMode = null; // the key is there
        BreachNotices::runWaves();
        $this->assertSame([1, 'sent'], [count($this->gateway->sent), $this->row($user)->sms_status]);
    }

    public function test_a_stop_holds_in_the_middle_of_a_round(): void
    {
        $people = [$this->person(), $this->person(), $this->person()];
        $incident = $this->incident(array_map(fn ($u) => ['user', (string) $u->getKey()], $people));
        $this->gateway->before = function () use ($incident) {
            $this->gateway->before = null;
            BreachNotices::pause($incident->fresh(), $this->super);
        };
        $this->approve($incident);
        $this->assertCount(1, $this->gateway->sent);
        $this->travel(1)->minutes();
        $this->assertSame(0, BreachNotices::runWaves());
        $this->assertSame(['sent' => 1, 'waiting' => 2], collect(BreachNotices::smsCounts($incident))->sortKeys()->all());

        BreachNotices::resume($incident->fresh(), $this->super);
        $this->assertCount(3, $this->gateway->sent);
        $this->assertCount(3, array_unique(array_column($this->gateway->sent, 'to')));
    }

    public function test_two_rounds_at_once_and_a_person_listed_twice_get_one_of_each(): void
    {
        $user = $this->person();
        $shop = $this->shop($user);
        $incident = $this->incident([['user', (string) $user->getKey()], ['business', (string) $shop->getKey()]]);
        $this->assertSame(1, BreachNotices::plan($incident)['people']);
        // While the first round sends its SMS another one runs.
        $this->gateway->before = function () use ($incident) {
            $this->gateway->before = null;
            BreachNotices::wave($incident->fresh());
        };
        $this->approve($incident);

        $this->assertCount(1, $this->gateway->sent);
        $this->assertSame(1, Notification::query()->where('type', 'security.breach_notice')->where('channel', 'in_app')->count());
        $this->assertEqualsCanonicalizing(['sent', 'same'], [$this->row($user)->sms_status, $this->row((string) $shop->getKey())->sms_status]);
        $this->assertSame(0, Breaches::pendingCount($incident));

        // Another round holds the lock: SMS wait, nothing is lost.
        $late = $this->person();
        BreachIncidentSubject::query()->create(['incident_id' => $incident->getKey(), 'subject_type' => 'user', 'subject_id' => $late->getKey(), 'data_categories' => ['personal'], 'source' => 'query']);
        $lock = Cache::lock('breach-notice-sms', 60);
        $lock->get();
        BreachNotices::runWaves();
        $this->assertSame(['sent', 'waiting'], [$this->row($late)->notice_status, $this->row($late)->sms_status]);
        $lock->release();
        BreachNotices::runWaves();
        $this->assertSame('sent', $this->row($late)->sms_status);
    }

    public function test_deleted_and_locked_people_and_owners_of_parties(): void
    {
        [$gone, $locked, $later, $owner] = [$this->person(['status' => 'deleted']), $this->person(['status' => 'locked']), $this->person(), $this->person()];
        $shop = $this->shop($owner);
        $parties = [];
        foreach (['করিম মিয়া', 'জামাল'] as $name) {
            DB::table('parties')->insert(['id' => $parties[] = (string) Str::uuid(), 'business_id' => $shop->getKey(), 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        config(['hisabdali.breach.sms_at_press' => 0, 'hisabdali.breach.notice_batch_per_minute' => 4]);
        $this->approve($this->incident([['user', (string) $gone->getKey()], ['user', (string) $locked->getKey()], ['user', (string) $later->getKey()], ['party', $parties[0], (string) $shop->getKey()], ['party', $parties[1], (string) $shop->getKey()]]));

        $this->assertSame('not_contactable', $this->row($gone)->notice_status);
        // A locked account cannot read the app: the SMS alone.
        $this->assertSame([0, 'waiting'], [Notification::query()->where('user_id', $locked->getKey())->count(), $this->row($locked)->sms_status]);
        // Both parties in one notice though the batch held one of them; no SMS to the owner about them.
        $row = Notification::query()->where('user_id', $owner->getKey())->where('channel', 'in_app')->sole();
        $this->assertSame(['security.breach_owner_parties', true, null], [$row->type, $row->pinned, $row->url]);
        $this->assertStringContainsString('করিম মিয়া', $row->body);
        $this->assertStringContainsString('২ জন', $row->body);
        $this->assertSame(['not_required', 'not_required', null], [$this->row($parties[0])->notice_status, $this->row($parties[1])->notice_status, $this->row($parties[1])->sms_status]);

        // Gone between the notice and the SMS.
        $later->forceFill(['status' => 'deleted'])->save();
        BreachNotices::runWaves();
        $this->assertSame(['failed', 'no_recipient'], [$this->row($later)->sms_status, $this->row($later)->notice_error]);
        $this->assertSame([(string) $locked->mobile], array_column($this->gateway->sent, 'to'));
    }

    public function test_without_sms_among_the_ways_none_goes(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]], ['in_app']);
        $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->assertSee(__('breaches.plan.sms_none'));
        $this->approve($incident);
        $this->assertSame([[], null, 0], [$this->gateway->sent, $this->row($user)->sms_status, Notification::query()->where('user_id', $user->getKey())->where('channel', 'push')->count()]);
    }

    public function test_the_page_says_what_a_press_does_and_the_admin_tries_it_alone_first(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]], lawyer: false);
        $plan = BreachNotices::plan($incident);
        $this->assertSame([1, 0, 0, 1, 2, 70], array_values($plan)); // 2 parts at ৳0.35

        $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->assertSee('১ জন অ্যাপে নোটিশ পাবেন')->assertSee('হিসাবডালির নিজের')->assertSee('৳০.৭০')
            ->assertDontSee((string) $user->mobile)->assertSee(__('breaches.plan.no_phone'));

        // To oneself without the lawyer and without a code; nobody else gets anything.
        $this->post(route('admin.breach_incidents.notice.test', $incident))->assertRedirect()->assertSessionHas('success', __('breaches.msg.tested', ['sms' => 'গেছে']));
        $row = Notification::query()->where('type', 'security.breach_notice')->where('channel', 'in_app')->sole();
        $this->assertSame([(string) $this->super->getKey(), true], [(string) $row->user_id, str_starts_with($row->title, '[পরীক্ষা] ')]);
        $this->assertSame([(string) $this->super->mobile], array_column($this->gateway->sent, 'to'));
        $this->assertSame([5000, 'pending'], [BreachNotices::smsLeftToday(), $this->row($user)->notice_status]);

        // The approval still needs the lawyer.
        $this->post(route('admin.breach_incidents.notice.approve', $incident), ['step_up_code' => $this->code()])->assertSessionHas('error', __('breaches.msg.lawyer_review_required'));
        $this->assertSame('pending', $this->row($user)->notice_status);

        // Not for an admin who may not approve.
        $this->signInAdmin(['operations']);
        $this->post(route('admin.breach_incidents.notice.test', $incident))->assertForbidden();
    }

    public function test_pages_in_english(): void
    {
        $young = $this->minor();
        $incident = $this->incident([['user', (string) $young->getKey()], ['party', (string) Str::uuid(), (string) $this->shop($this->person())->getKey()]]);
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $look = function () use ($incident) {
            foreach (['admin.breach_incidents.show', 'admin.breach_incidents.subjects'] as $route) {
                $html = $this->get(route($route, $incident))->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\bbreaches\.[a-z_]+/', strip_tags($html));
                $this->assertStringNotContainsString('01711000009', $html);
            }

            return $html;
        };
        $look();
        $this->approve($incident);
        $this->assertStringContainsString('SMS to the guardian sent', $look());
    }

    public function test_approving_needs_the_code_and_the_right(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]]);

        try {
            BreachNotices::approve($incident, '000000', $this->super);
            $this->fail('approved with a wrong code');
        } catch (BreachException $e) {
            $this->assertSame('step_up_code', $e->field);
        }

        $this->assertSame(0, BreachNotices::wave($incident->fresh()));
        $this->assertSame([[], 'pending'], [$this->gateway->sent, $this->row($user)->notice_status]);
    }

    private function refused(callable $do): ?string
    {
        try {
            $do();
        } catch (BreachException $e) {
            return $e->errorCode ?? $e->getMessage();
        }

        return null;
    }

    public function test_what_changed_after_the_page_was_opened_is_not_approved_unseen(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]]);
        $html = $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="seen" value="([0-9a-f]+)"/', $html, $m));

        // Another admin adds somebody to the list.
        BreachIncidentSubject::query()->create(['incident_id' => $incident->getKey(), 'subject_type' => 'user', 'subject_id' => $this->person()->getKey(), 'data_categories' => ['personal'], 'source' => 'query']);
        $this->post(route('admin.breach_incidents.notice.approve', $incident), ['step_up_code' => $this->code(), 'seen' => $m[1]])->assertSessionHas('error', __('breaches.msg.version_conflict'));
        $this->assertNull($incident->fresh()->notice_approved_at);
        $this->assertSame([], $this->gateway->sent);

        // The code was not used up by it.
        preg_match('/name="seen" value="([0-9a-f]+)"/', $this->get(route('admin.breach_incidents.show', $incident))->getContent(), $m);
        $this->post(route('admin.breach_incidents.notice.approve', $incident), ['step_up_code' => $this->code(), 'seen' => $m[1]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertCount(2, $this->gateway->sent);
    }

    public function test_two_admins_who_approve_at_once_and_a_changed_decision(): void
    {
        $user = $this->person();
        $incident = $this->incident([['user', (string) $user->getKey()]]);
        [$first, $second] = [$incident->fresh(), $incident->fresh()];
        BreachNotices::approve($first, $this->code(), $this->super);
        $by = $incident->fresh()->notice_approved_by;
        $this->travel(1)->minutes();
        $this->assertNotNull($this->refused(fn () => BreachNotices::approve($second, $this->code(), $this->super)));
        $this->assertSame([1, $by], [$incident->events()->where('kind', 'notice_approved')->count(), $incident->fresh()->notice_approved_by]);
        $this->assertCount(1, $this->gateway->sent);
    }

    public function test_people_added_after_the_approval_wait_for_the_super_admin(): void
    {
        $user = $this->person();
        $incident = $this->approve($this->incident([['user', (string) $user->getKey()]]));
        $late = $this->person();
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('late.csv', "subject_type,subject_id\nuser,{$late->getKey()}\n");
        $this->assertSame(1, Breaches::importCsv($incident, $file->getRealPath(), [], $this->super));

        $this->travel(5)->minutes();
        BreachNotices::runWaves();
        $this->assertSame(['pending', 1], [$this->row($late)->notice_status, count($this->gateway->sent)]);
        $this->get(route('admin.breach_incidents.show', $incident))->assertOk()->assertSee(__('breaches.notice_held'))->assertSee('১ জন অ্যাপে নোটিশ পাবেন')->assertDontSee(__('breaches.test_button'));

        // Whoever may only write the list cannot go on with it.
        $this->signInAdmin(['operations']);
        $this->patch(route('admin.breach_incidents.notice.resume', $incident))->assertForbidden();
        BreachNotices::resume($incident->fresh(), $this->super);
        $this->assertSame(['sent', 2], [$this->row($late)->notice_status, count($this->gateway->sent)]);

        // "Nobody needs to know" and back again is no new approval either.
        $again = $this->person();
        $decide = fn (string $yes) => Breaches::decide($incident->fresh(), ['report_needed' => 'yes', 'notify_needed' => $yes, 'decision_reason' => 'আইনজীবীর সাথে কথা বলে ঠিক করা হলো'], $incident->fresh()->version, $this->super);
        BreachIncidentSubject::query()->create(['incident_id' => $incident->getKey(), 'subject_type' => 'user', 'subject_id' => $again->getKey(), 'data_categories' => ['personal'], 'source' => 'query']);
        $decide('no');
        $decide('yes');
        BreachNotices::runWaves();
        $this->assertSame(['pending', 2], [$this->row($again)->notice_status, count($this->gateway->sent)]);
    }

    public function test_a_round_that_dies_or_a_row_that_cannot_be_written_sends_no_sms_every_minute(): void
    {
        $people = [$this->person(), $this->person()];
        $incident = $this->incident(array_map(fn ($u) => ['user', (string) $u->getKey()], $people));
        config(['hisabdali.breach.sms_at_press' => 0]);
        $incident = $this->approve($incident);

        // Our own list of what was sent cannot be written: gone is gone.
        OtpRequest::creating(function () {
            throw new \RuntimeException('database away');
        });
        foreach (range(1, 3) as $i) {
            $this->travel(1)->minutes();
            BreachNotices::runWaves();
        }
        $this->assertCount(2, $this->gateway->sent);
        $this->assertSame(['sent', 'sent'], [$this->row($people[0])->sms_status, $this->row($people[1])->sms_status]);
        OtpRequest::flushEventListeners();

        // The process ends in the middle: the subject was taken before, so the next minute leaves it alone.
        $third = $this->person();
        BreachIncidentSubject::query()->create(['incident_id' => $incident->getKey(), 'subject_type' => 'user', 'subject_id' => $third->getKey(), 'data_categories' => ['personal'], 'source' => 'query']);
        $seen = null;
        $this->gateway->before = function () use ($third, &$seen) {
            $this->gateway->before = null;
            $seen = [$this->row($third)->sms_attempts, $this->row($third)->sms_try_after?->isFuture()];
        };
        BreachNotices::runWaves();
        $this->assertSame([1, true], $seen);
        $this->assertSame(['sent', 0, null], [$this->row($third)->sms_status, $this->row($third)->sms_attempts, $this->row($third)->sms_try_after]);
    }

    public function test_a_guardians_number_that_cannot_be_opened_does_not_hold_up_the_others(): void
    {
        config(['hisabdali.breach.sms_at_press' => 0]);
        $young = $this->minor();
        $other = $this->person();
        $incident = $this->approve($this->incident([['user', (string) $young->getKey()], ['user', (string) $other->getKey()]]));
        // Consents are never changed; here the lock of the number no longer fits.
        DB::statement('ALTER TABLE consents DISABLE TRIGGER USER');
        DB::table('consents')->where('user_id', $young->getKey())->update(['guardian_mobile_enc' => 'k:gone:xxxx']);
        DB::statement('ALTER TABLE consents ENABLE TRIGGER USER');

        foreach ([1, 6, 31, 121] as $minutes) {
            $this->travel($minutes)->minutes();
            BreachNotices::runWaves();
        }
        $this->assertSame([(string) $young->mobile, (string) $other->mobile], array_column($this->gateway->sent, 'to'));
        $this->assertSame(['sent', 'failed'], [$this->row($young)->sms_status, $this->row($young)->guardian_sms]);
        $this->assertSame(0, Breaches::pendingCount($incident));
    }
}
