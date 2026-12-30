<?php

namespace App\Modules\Privacy\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Models\Consent;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Sms\Support\SmsGateway;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M26.04, M01.01 The age and the guardian on sign-up. Added by hand (batch 49). */
class SignUpAgeTest extends TestCase
{
    use PolicyVersions, RefreshDatabase;

    private const FORM = ['mobile' => '০১৭১১০০০০১১', 'name' => 'তানভীর হাসান', 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd', 'password_confirmation' => 'dhan2026bd', 'consent' => '1'];

    private const FATHER = ['is_minor' => '1', 'guardian_name' => 'মোঃ হাসান আলী', 'guardian_mobile' => '০১৭১১০০০০০৯', 'guardian_relation' => 'father'];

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

    /** @var list<array{0: string, 1: string}> */
    public array $gone = [];

    private function gateway(): void
    {
        $this->app->instance(SmsGateway::class, new class($this) implements SmsGateway
        {
            public function __construct(private SignUpAgeTest $test) {}

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                $this->test->gone[] = [$mobile, $body];

                return ['ok' => true, 'provider_ref' => 'x'];
            }
        });
    }

    private function code(string $purpose): string
    {
        return (string) collect(Otp::$sent)->where('purpose', $purpose)->last()['code'];
    }

    public function test_the_page_asks_about_the_age_and_ticks_nothing(): void
    {
        foreach (['bn', 'en'] as $locale) {
            $page = (string) $this->withSession(['locale' => $locale])->get(route('register'))->assertOk()->assertSee(__('consents.age.question', [], $locale))->assertSee(__('consents.fields.guardian_relation', [], $locale))->getContent();
            $this->assertStringNotContainsString('consents.', strip_tags($page));
            $this->assertDoesNotMatchRegularExpression('/name="is_minor"[^>]*checked/', $page);
            $this->assertDoesNotMatchRegularExpression('/type="date"/', $page);
        }
    }

    public function test_a_hand_made_form_without_the_age_opens_no_account(): void
    {
        $this->post(route('register.code'), self::FORM)->assertSessionHasNoErrors();

        foreach ([[], ['is_minor' => ''], ['is_minor' => 'maybe'], ['is_minor' => '২']] as $age) {
            $this->post(route('register.store'), $age + self::FORM + ['otp' => $this->code('sign_up')])->assertSessionHasErrors(['is_minor' => __('consents.msg.age_needed')]);
        }

        // Under 18 without a guardian, and with one but without the code.
        $this->post(route('register.store'), ['is_minor' => '1'] + self::FORM + ['otp' => $this->code('sign_up')])->assertSessionHasErrors(['guardian_name', 'guardian_mobile', 'guardian_relation', 'guardian_otp']);
        $this->post(route('register.store'), self::FATHER + self::FORM + ['otp' => $this->code('sign_up')])->assertSessionHasErrors('guardian_otp');
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Consent::query()->count());

        // The own code was not used up by all that. Nothing about a guardian is kept for a grown-up, whatever the form sends.
        $this->post(route('register.store'), ['is_minor' => '0'] + self::FATHER + self::FORM + ['otp' => $this->code('sign_up'), 'seen' => 'terms:1.0,privacy:1.0'])->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));
        $user = User::query()->sole();
        $this->assertFalse((bool) $user->is_minor);
        $this->assertNotNull($user->age_asked_at);
        $this->assertSame([false, false], Consent::query()->pluck('by_guardian')->all());
        // Everything is answered: no page stands before the account.
        $this->get(route('register.setup'))->assertOk();
        $this->get(route('account.home'))->assertOk();
    }

    public function test_a_hand_made_form_with_lists_is_refused_and_does_not_break(): void
    {
        foreach ([['is_minor' => ['1']], ['is_minor' => '1', 'mobile' => ['01711000011']], ['is_minor' => '1', 'guardian_mobile' => ['x']], ['seen' => ['x'], 'is_minor' => '0']] as $odd) {
            $this->from(route('register'))->post(route('register.store'), $odd + self::FATHER + self::FORM + ['otp' => '123456', 'guardian_otp' => '123456'])->assertRedirect(route('register'))->assertSessionHasErrors();
            $this->from(route('register'))->post(route('register.guardian_code'), $odd + self::FATHER + self::FORM)->assertRedirect(route('register'));
            $this->get(route('register'))->assertOk();
        }

        // "1.0" and true are the second answer too: the guardian is asked for.
        foreach (['1.0', true] as $yes) {
            $this->postJson(route('register.store'), ['is_minor' => $yes, 'guardian_name' => null] + self::FORM + ['otp' => '123456'])->assertJsonValidationErrors(['guardian_name', 'guardian_otp']);
        }

        $this->assertSame(0, User::query()->count());

        // The same on the page before the account.
        $this->actingAs(User::factory()->ageNotAsked()->create(), 'web');
        $this->from(route('account.ask.show'))->post(route('account.ask.store'), ['is_minor' => ['1'], 'accept' => ['1']])->assertRedirect(route('account.ask.show'))->assertSessionHasErrors('is_minor');
        $this->get(route('account.ask.show'))->assertOk();
    }

    public function test_somebody_under_18_signs_up_with_the_fathers_code(): void
    {
        $this->gateway();

        // The guardian's code first; the own number may still be missing. What was typed stays, but no password.
        $typed = ['name' => 'তানভীর হাসান', 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd'] + self::FATHER;
        $this->post(route('register.guardian_code'), $typed)->assertRedirect(route('register'))->assertSessionHas('status')
            ->assertSessionHasInput('guardian_name', 'মোঃ হাসান আলী')->assertSessionHasInput('is_minor', '1')->assertSessionHasInput('upazila', 'সাভার')->assertSessionMissing('_old_input.password');
        $this->assertSame(['guardian_consent', '+8801711000009'], [Otp::$sent[0]['purpose'], Otp::$sent[0]['mobile']]);
        // The father reads who asks (BR-M26.04-02), not "tell nobody".
        $this->assertStringContainsString('তানভীর হাসান', $this->gone[0][1]);
        $this->assertStringContainsString($this->code('guardian_consent'), $this->gone[0][1]);
        $this->assertStringNotContainsString('কাউকে বলবেন না', $this->gone[0][1]);

        $this->get(route('register'))->assertOk()->assertSee('মোঃ হাসান আলী')->assertSee('id="is_minor_1" checked', false);
        $this->post(route('register.code'), self::FATHER + self::FORM)->assertSessionHasNoErrors()->assertSessionHasInput('guardian_mobile');

        $father = Display::digits($this->code('guardian_consent'));
        $all = self::FATHER + self::FORM + ['otp' => $this->code('sign_up'), 'guardian_otp' => $father];
        $wrong = $this->code('guardian_consent') === '111111' ? '222222' : '111111';
        $this->post(route('register.store'), ['guardian_otp' => $wrong] + $all)->assertSessionHasErrors('guardian_otp')->assertSessionDoesntHaveErrors('otp');
        // The code went to one number and is worth nothing for another.
        $this->post(route('register.store'), ['guardian_mobile' => '01711000008'] + $all)->assertSessionHasErrors('guardian_otp');
        $this->assertSame(0, User::query()->count());

        $this->post(route('register.store'), $all)->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));
        $user = User::query()->sole();
        $this->assertTrue((bool) $user->is_minor);
        $rows = Consent::query()->get();
        $this->assertCount(2, $rows);

        foreach ($rows as $row) {
            $this->assertSame([true, 'father', '0009', 'মোঃ হাসান আলী', '1.0', 'web'], [$row->by_guardian, $row->guardian_relation, $row->guardian_mobile_last4, $row->guardian_name, $row->policy_version, $row->channel]);
            $this->assertNotNull($row->guardian_verified_at);
        }

        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.security.guardian.verified')->count());
        $this->assertStringNotContainsString('1711000009', (string) DB::table('audit_logs')->get()->toJson());
        $this->get(route('account.home'))->assertOk();

        // The same code a second time, for a brother.
        auth()->logout();
        $this->travel(2)->minutes();
        $this->post(route('register.code'), ['mobile' => '01711000012'] + self::FORM)->assertSessionHasNoErrors();
        $this->post(route('register.store'), ['mobile' => '01711000012', 'otp' => $this->code('sign_up')] + $all)->assertSessionHasErrors(['guardian_otp' => __('account_otp.expired')]);
        $this->assertSame(1, User::query()->count());
    }

    public function test_a_code_that_is_too_old_and_the_own_number_as_the_guardians(): void
    {
        $this->post(route('register.guardian_code'), self::FATHER);
        $father = $this->code('guardian_consent');
        $this->travel(6)->minutes();
        $this->post(route('register.code'), self::FORM);
        $this->post(route('register.store'), self::FATHER + self::FORM + ['otp' => $this->code('sign_up'), 'guardian_otp' => $father])->assertSessionHasErrors(['guardian_otp' => __('account_otp.expired')]);

        Otp::$sent = [];
        $own = ['guardian_mobile' => '01711-000011'] + self::FATHER;
        $this->post(route('register.guardian_code'), $own + self::FORM)->assertSessionHasErrors(['guardian_mobile' => __('consents.msg.guardian_same_number')]);
        $this->assertSame([], Otp::$sent);
        $this->post(route('register.store'), $own + self::FORM + ['otp' => '123456', 'guardian_otp' => '123456'])->assertSessionHasErrors('guardian_mobile');
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_name_in_the_sms_carries_no_link_and_no_number(): void
    {
        $this->gateway();
        $this->post(route('register.guardian_code'), ['name' => 'www.evil-site.com ঠকবাজ'.str_repeat('ক', 60)] + self::FATHER)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('evil-site.com', $this->gone[0][1]);
        $this->assertStringNotContainsString(str_repeat('ক', 20), $this->gone[0][1]);
    }

    public function test_without_sms_nobody_under_18_can_sign_up_and_the_page_says_so(): void
    {
        CodeSms::$fakeMode = 'off';
        $this->get(route('register'))->assertOk()->assertSee(__('consents.msg.no_sms_minor'));
        $this->post(route('register.guardian_code'), self::FATHER)->assertSessionHasErrors(['guardian_mobile' => __('account_otp.not_ready')]);
        $this->post(route('register.store'), self::FATHER + self::FORM + ['otp' => '123456', 'guardian_otp' => '123456'])->assertSessionHasErrors('otp');
        $this->assertSame(0, User::query()->count());
    }

    public function test_without_published_texts_only_a_minor_is_held_back(): void
    {
        PolicyDocument::query()->where('doc_type', 'privacy')->delete();
        $this->post(route('register.code'), self::FORM);
        $this->post(route('register.guardian_code'), self::FATHER);
        $codes = ['otp' => $this->code('sign_up'), 'guardian_otp' => $this->code('guardian_consent')];
        $this->post(route('register.store'), self::FATHER + self::FORM + $codes)->assertSessionHasErrors(['is_minor' => __('consents.msg.no_policy_minor')]);
        $this->post(route('register.store'), ['is_minor' => '0'] + self::FORM + $codes)->assertSessionHasNoErrors();
        $this->assertSame(['terms'], Consent::query()->pluck('consent_type')->all());
    }

    public function test_nobody_agrees_to_a_text_that_was_not_on_the_page(): void
    {
        $this->post(route('register.code'), self::FORM);
        $this->get(route('register'))->assertSee('value="terms:1.0,privacy:1.0"', false);
        $this->publish('privacy', '1.1');
        $form = ['is_minor' => '0'] + self::FORM + ['otp' => $this->code('sign_up')];
        $this->post(route('register.store'), $form + ['seen' => 'terms:1.0,privacy:1.0'])->assertSessionHasErrors(['consent' => __('consents.msg.version_changed')]);
        $this->post(route('register.store'), $form + ['seen' => 'terms:1.0,privacy:1.1'])->assertSessionHasNoErrors();
        $this->assertSame([], Consents::pendingRequired(User::query()->sole()));
    }

    public function test_the_mark_of_the_owner_goes_when_the_person_signs_up_on_an_account_of_a_shop(): void
    {
        $made = User::factory()->ageNotAsked()->unverified()->create(['mobile' => '+8801711000011']);
        $made->forceFill(['added_by' => User::factory()->create()->getKey(), 'must_change_password' => true])->save();
        $this->post(route('register.code'), self::FORM);
        $this->post(route('register.store'), ['is_minor' => '0'] + self::FORM + ['otp' => $this->code('sign_up')])->assertSessionHasNoErrors();
        $this->assertNotNull($made->refresh()->age_asked_at);
        $this->assertSame(2, Consent::query()->where('user_id', $made->getKey())->count());
    }
}
