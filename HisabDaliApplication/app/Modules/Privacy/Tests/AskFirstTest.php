<?php

namespace App\Modules\Privacy\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Support\Asking;
use App\Modules\Privacy\Support\Consents;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M26.04 The page before the account and the panel: new texts, the age, the guardian, coming of age. Added by hand (batch 49). */
class AskFirstTest extends TestCase
{
    use PolicyVersions, RefreshDatabase;

    private const FATHER = ['guardian_name' => 'মোঃ হাসান আলী', 'guardian_mobile' => '০১৭১১০০০০০৯', 'guardian_relation' => 'father'];

    private const GUARDIAN = ['name' => 'মোঃ হাসান আলী', 'mobile' => '+8801711000009', 'relation' => 'father'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Otp::$sent = [];
        Http::preventStrayRequests();
        $this->publish('terms', '1.0');
        $this->publish('privacy', '1.0');
    }

    protected function tearDown(): void
    {
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    /** Somebody who agreed to what is live and said to be 18. */
    private function person(array $columns = []): User
    {
        $user = User::factory()->create($columns);
        Consents::recordRegistration($user, 'web', false, null);

        return $user;
    }

    private function visit(User $user): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->refresh(), 'web');
    }

    public function test_a_new_version_stands_before_the_panel_until_the_person_agrees(): void
    {
        $rahim = $this->person();
        BusinessSetup::create($rahim, ['name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->visit($rahim)->get(route('panel.home'))->assertOk();
        $this->get(route('account.home'))->assertOk();
        $this->publish('privacy', '1.1');

        $this->visit($rahim)->get(route('panel.home', ['tab' => 'x']))->assertRedirect(route('account.ask.show'));
        $this->get(route('account.ask.show'))->assertOk()->assertSee('নীতি privacy')->assertDontSee('নীতি terms')->assertSee('SMS সেবার নাম যোগ হলো')->assertSee(__('consents.accept_label'))
            ->assertDontSee(__('consents.age.question'))->assertDontSee(__('consents.ask.later'));
        $page = (string) $this->withSession(['locale' => 'en'])->get(route('account.ask.show'))->assertOk()->assertSee('The SMS service was added')->getContent();
        $this->assertStringNotContainsString('consents.', strip_tags($page));
        $this->withSession(['locale' => 'bn']);

        // Open all the same: the text, a copy, deletion, the consents page, logging out, the public pages.
        foreach ([route('site.privacy'), route('account.consents.index'), route('account.data_exports.index'), route('account.deletion.show'), route('account.devices.index'), route('home')] as $open) {
            $this->get($open)->assertOk();
        }

        // Pages of the account and those that need a sign-in are not.
        $this->get(route('account.home'))->assertRedirect(route('account.ask.show'));
        $this->get(route('register.setup'))->assertRedirect(route('account.ask.show'));
        $this->get(route('panel.home', ['tab' => 'x']))->assertRedirect(route('account.ask.show'));

        $this->post(route('account.ask.store'), ['seen' => 'terms:1.0,privacy:1.1'])->assertSessionHasErrors('accept');
        $this->post(route('account.ask.store'), ['accept' => '1', 'seen' => 'terms:1.0,privacy:1.0'])->assertSessionHasErrors(['accept' => __('consents.msg.version_changed')]);
        $this->assertSame(['privacy'], Consents::pendingRequired($rahim));
        $this->post(route('account.ask.store'), ['accept' => '1', 'seen' => 'terms:1.0,privacy:1.1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.home', ['tab' => 'x']));
        $this->get(route('panel.home', ['tab' => 'x']))->assertOk();
        $this->assertSame(1, Consent::query()->where('user_id', $rahim->id)->where('policy_version', '1.1')->count());
        // Twice: nothing more is written, and nobody is asked again.
        $this->post(route('account.ask.store'), ['accept' => '1'])->assertRedirect(route('account.home'));
        $this->assertSame(3, Consent::query()->where('user_id', $rahim->id)->count());
        $this->visit($rahim)->get(route('account.home'))->assertOk();
        $this->get(route('account.ask.show'))->assertRedirect(route('account.home'));
    }

    public function test_a_small_change_asks_nobody_and_a_later_big_one_does(): void
    {
        $rahim = $this->person();
        $this->publish('privacy', '1.1', ['requires_reconsent' => false]);
        $this->visit($rahim)->get(route('account.home'))->assertOk();
        $this->get(route('account.consents.index'))->assertOk()->assertSee(__('consents.newer_text', ['version' => '১.১']));
        $this->publish('privacy', '1.2');
        $this->publish('privacy', '1.3', ['requires_reconsent' => false]);
        // FR-M26.04-03: one version in between needed everybody.
        $this->assertSame(['privacy'], Consents::pendingRequired($rahim));
        config(['hisabdali.privacy.reconsent_on_new_version' => false]);
        $this->assertSame([], Consents::pendingRequired($rahim));
    }

    public function test_a_form_that_is_being_filled_in_is_never_interrupted(): void
    {
        $rahim = $this->person();
        $this->visit($rahim)->get(route('account.consents.index'));
        $this->publish('terms', '2.0');
        // Sent: it goes through. Refused: the page shows it again with what was typed.
        $this->from(route('register.setup'))->post(route('register.setup.store'), ['choice' => 'business', 'business_name' => 'রহিম খামার'])->assertRedirect(route('register.setup'))->assertSessionHasErrors();
        $this->get(route('register.setup'))->assertOk()->assertSee('রহিম খামার');
        // The next page that is opened is held back, a picture or a script's request is not.
        $this->get(route('account.home'), ['Accept' => 'image/avif,*/*'])->assertOk();
        $this->get(route('account.home'))->assertRedirect(route('account.ask.show'));
    }

    public function test_an_open_visit_meets_a_new_version_within_minutes(): void
    {
        $rahim = $this->person();
        $this->visit($rahim)->get(route('account.home'))->assertOk();
        $this->publish('terms', '1.1');
        $this->get(route('account.home'))->assertOk();
        $this->travel(11)->minutes();
        $this->get(route('account.home'))->assertRedirect(route('account.ask.show'));
    }

    public function test_the_pages_after_the_first_ask_the_database_nothing(): void
    {
        $rahim = $this->person();
        $this->visit($rahim)->get(route('account.home'))->assertOk();
        DB::enableQueryLog();
        $this->get(route('account.home'))->assertOk();
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_contains($q, 'from "consents"'))));
    }

    public function test_people_from_before_and_staff_are_asked_about_their_age_once(): void
    {
        $owner = $this->person();
        $business = BusinessSetup::create($owner, ['name' => 'রহিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        // As StaffInvites makes them: a temporary password, no terms, no age.
        $staff = User::factory()->ageNotAsked()->create(['mobile' => '+8801811000002']);
        $staff->forceFill(['must_change_password' => true])->save();
        $this->visit($staff)->get(route('account.home'))->assertRedirect(route('password.change'));
        $staff->forceFill(['must_change_password' => false])->save();
        $this->visit($staff)->get(route('account.home'))->assertRedirect(route('account.ask.show'));
        $this->get(route('account.ask.show'))->assertOk()->assertSee(__('consents.age.question'))->assertSee('নীতি terms')->assertDontSee('checked', false);
        $this->post(route('account.ask.store'), ['accept' => '1'])->assertSessionHasErrors('is_minor');
        $this->post(route('account.ask.store'), ['is_minor' => '0'])->assertSessionHasErrors('accept');
        $this->assertNull($staff->refresh()->age_asked_at);
        $this->post(route('account.ask.store'), ['is_minor' => '0', 'accept' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('account.home'));
        $this->assertNotNull($staff->refresh()->age_asked_at);
        $this->assertFalse((bool) $staff->is_minor);
        $this->visit($staff)->get(route('account.home'))->assertOk();
        // Said once: a hand-made second answer changes nothing.
        $this->post(route('account.ask.store'), ['is_minor' => '1']);
        $this->assertFalse((bool) $staff->refresh()->is_minor);
        $this->assertNotNull($business->getKey());
    }

    public function test_somebody_under_18_brings_the_guardians_code_and_may_wait_some_days(): void
    {
        $tanvir = $this->person(['mobile' => '+8801711000011']);
        $tanvir->forceFill(['age_asked_at' => null])->save();
        $this->visit($tanvir)->get(route('account.orders'))->assertRedirect(route('account.ask.show'));
        $this->post(route('account.ask.code'), self::FATHER)->assertForbidden();
        $this->post(route('account.ask.store'), ['is_minor' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('account.ask.show'));
        $this->assertTrue((bool) $tanvir->refresh()->is_minor);
        $this->assertSame(2, Consent::query()->count());
        $this->get(route('account.ask.show'))->assertOk()->assertSee(__('consents.minor_title'))->assertSee(__('consents.ask.later'))->assertSee('নীতি terms')->assertDontSee(__('consents.age.why'));

        // Not now: this visit goes on; the next one asks again.
        $this->post(route('account.ask.later'))->assertRedirect(route('account.orders'));
        $this->get(route('account.orders'))->assertOk();
        $this->visit($tanvir)->get(route('account.orders'))->assertRedirect(route('account.ask.show'));

        // After the days it has to be there, unless this server cannot send a code at all.
        $this->travel(15)->days();
        $this->get(route('account.ask.show'))->assertDontSee(__('consents.ask.later'));
        $this->post(route('account.ask.later'))->assertRedirect(route('account.ask.show'));
        $this->get(route('account.orders'))->assertRedirect(route('account.ask.show'));
        CodeSms::$fakeMode = 'off';
        $this->get(route('account.ask.show'))->assertSee(__('consents.ask.later'))->assertSee(__('consents.msg.guardian_no_sms'));
        CodeSms::$fakeMode = null;

        $this->post(route('account.ask.code'), ['guardian_mobile' => '01711000011'] + self::FATHER)->assertSessionHasErrors(['guardian_mobile' => __('consents.msg.guardian_same_number')]);
        $this->assertSame([], Otp::$sent);
        $this->post(route('account.ask.code'), self::FATHER)->assertSessionHasNoErrors()->assertSessionHasInput('guardian_name', 'মোঃ হাসান আলী');
        $code = (string) end(Otp::$sent)['code'];
        $all = self::FATHER + ['guardian_otp' => $code, 'accept' => '1'];
        $this->post(route('account.ask.store'), ['guardian_mobile' => '01711000008'] + $all)->assertSessionHasErrors('guardian_otp');
        $this->post(route('account.ask.store'), $all)->assertSessionHasNoErrors()->assertRedirect(route('account.orders'));
        $this->assertSame([true, true], Consent::query()->orderByDesc('seq')->limit(2)->pluck('by_guardian')->all());
        $this->assertSame('father', Consents::guardianOnRecord($tanvir)['relation']);
        $this->visit($tanvir)->get(route('account.orders'))->assertOk();

        // New terms later: the person agrees; the guardian stays on record.
        $this->publish('terms', '2.0');
        $this->visit($tanvir)->get(route('account.ask.show'))->assertOk()->assertDontSee(__('consents.guardian_send'));
        $this->post(route('account.ask.store'), ['accept' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('father', Consents::guardianOnRecord($tanvir)['relation']);
        $this->visit($tanvir)->get(route('account.home'))->assertOk();
    }

    public function test_a_late_code_of_the_guardian_is_refused(): void
    {
        $tanvir = $this->person(['mobile' => '+8801711000011']);
        Consents::sayAge($tanvir, true);
        $this->visit($tanvir)->post(route('account.ask.code'), self::FATHER);
        $this->travel(6)->minutes();
        $this->post(route('account.ask.store'), self::FATHER + ['guardian_otp' => (string) end(Otp::$sent)['code'], 'accept' => '1'])->assertSessionHasErrors(['guardian_otp' => __('account_otp.expired')]);
        $this->assertNull(Consents::guardianOnRecord($tanvir));
    }

    public function test_turning_18_ends_what_the_guardian_agreed_to(): void
    {
        $tanvir = User::factory()->create(['mobile' => '+8801711000011']);
        Consents::recordRegistration($tanvir, 'web', true, self::GUARDIAN);
        Consents::setOptional($tanvir, 'ai_processing', true, 'web', guardian: self::GUARDIAN);
        $this->assertTrue(Consents::allowsAi($tanvir));

        $page = $this->visit($tanvir)->get(route('account.consents.index'))->assertOk()->assertSee(__('consents.age.now_18'))->assertSee(__('consents.age.guardian_asks_title'))->assertSee(route('site.contact'), false);
        $this->assertStringNotContainsString('1711000009', (string) $page->getContent());
        $this->post(route('account.consents.came_of_age'), ['am_18' => '1'])->assertSessionHasErrors('accept_own');
        $this->post(route('account.consents.came_of_age'), ['accept_own' => '1'])->assertSessionHasErrors('am_18');
        $this->assertTrue((bool) $tanvir->refresh()->is_minor);

        $this->post(route('account.consents.came_of_age'), ['am_18' => '1', 'accept_own' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('account.consents.index'));
        $this->assertFalse((bool) $tanvir->refresh()->is_minor);
        $this->assertSame([false, false], Consents::latest($tanvir)->toBase()->only(['terms', 'privacy'])->pluck('by_guardian')->values()->all());
        $this->assertFalse(Consents::allowsAi($tanvir));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.security.user.came_of_age')->count());
        $rows = Consent::query()->count();

        // Pressed twice, and by somebody who never was a minor: nothing.
        $this->post(route('account.consents.came_of_age'), ['am_18' => '1', 'accept_own' => '1']);
        $this->assertSame($rows, Consent::query()->count());
        // On again, by themselves, without a guardian.
        $this->visit($tanvir)->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::allowsAi($tanvir));
        $this->withSession(['locale' => 'en'])->get(route('account.consents.index'))->assertOk()->assertSee(__('consents.age.is_grown', [], 'en'));
    }

    public function test_the_age_comes_before_ai_or_offers_are_switched_on(): void
    {
        $user = $this->person();
        $user->forceFill(['age_asked_at' => null])->save();
        $this->visit($user)->get(route('account.consents.index'))->assertOk()->assertSee(__('consents.age.not_asked'));
        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1'])->assertRedirect(route('account.ask.show'));
        $this->assertFalse(Consents::allowsAi($user));
        $this->post(route('account.ask.store'), ['is_minor' => '0'])->assertRedirect(route('account.consents.index'));
        $this->post(route('account.consents.optional'), ['type' => 'ai_processing', 'on' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Consents::allowsAi($user->refresh()));
    }

    public function test_the_page_leads_only_to_our_own_pages(): void
    {
        $user = $this->person();
        $user->forceFill(['age_asked_at' => null])->save();
        $this->visit($user)->withSession([Asking::NEXT => 'https://evil.example/x'])->post(route('account.ask.store'), ['is_minor' => '0'])->assertRedirect(route('account.home'));
        auth('web')->logout();
        $this->flushSession();
        $this->get(route('account.ask.show'))->assertRedirect(route('login'));
    }
}
