<?php

namespace App\Modules\AccountSecurity\Tests;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Modules\AccountSecurity\Models\OtpRequest;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\CodeSettings;
use App\Modules\AccountSecurity\Support\CodeSms;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\NumberChange\Support\MobileChange;
use App\Modules\Sms\Support\BulkSmsBdGateway;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\SystemHealth\Models\SystemAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M01.01, M01.02 Codes by SMS: sign-up, forgotten password, proving a number; a server without SMS; the limits. Added by hand (batch 19). */
class CodesBySmsTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['mobile' => '০১৭১১০০০০০১', 'name' => 'রহিম উদ্দিন', 'district' => 'dhaka', 'upazila' => 'সাভার', 'password' => 'dhan2026bd', 'password_confirmation' => 'dhan2026bd', 'consent' => '1', 'is_minor' => '0'];

    /** @var list<array{0: string, 1: string}> */
    public array $gone = [];

    public bool $refuses = false;

    protected function setUp(): void
    {
        parent::setUp();
        Otp::$sent = [];
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CodeSms::$fakeMode = null;
        parent::tearDown();
    }

    private function gateway(): void
    {
        $this->app->instance(SmsGateway::class, new class($this) implements SmsGateway
        {
            public function __construct(private CodesBySmsTest $test) {}

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                $this->test->gone[] = [$mobile, $body];

                return $this->test->refuses ? ['ok' => false, 'error' => 'gateway_failed'] : ['ok' => true, 'provider_ref' => 'x'];
            }
        });
    }

    private function code(): string
    {
        return (string) end(Otp::$sent)['code'];
    }

    /** 84 names of the list are kept with "য়" and "ড়" as one letter; cleaning the text split them, and the form refused its own list (batch 22). */
    public function test_people_of_every_upazila_of_the_list_can_sign_up(): void
    {
        $rule = fn (string $district, string $upazila) => $this->post(route('register.store'), ['district' => $district, 'upazila' => $upazila] + self::FORM + ['otp' => '000000']);
        $odd = 0;

        foreach (\App\Support\Site\Upazilas::all() as $district => $list) {
            foreach (\App\Support\Site\Upazilas::names($district) as $upazila) {
                if (\App\Support\BanglaInput::text($upazila) !== $upazila && $odd++ % 12 === 0) {
                    $rule($district, $upazila)->assertSessionDoesntHaveErrors(['district', 'upazila']);
                }
            }
        }

        $this->assertGreaterThan(50, $odd);
        $rule('kushtia', 'নেই এমন')->assertSessionHasErrors('upazila');
    }

    public function test_an_account_opens_only_with_the_code_that_went_to_the_number(): void
    {
        $this->gateway();
        // Nobody asked for a code: any six digits do not pass any more.
        $this->post(route('register.store'), self::FORM + ['otp' => '123456'])->assertSessionHasErrors('otp');
        $this->assertSame(0, User::query()->count());

        $this->from(route('register'))->post(route('register.code'), ['name' => 'রহিম উদ্দিন', 'password' => 'dhan2026bd'] + self::FORM)
            ->assertRedirect(route('register'))->assertSessionHas('status')->assertSessionHasInput('name', 'রহিম উদ্দিন')->assertSessionMissing('_old_input.password');
        $this->assertSame('+8801711000001', $this->gone[0][0]);
        $this->assertStringContainsString($this->code(), $this->gone[0][1]);
        // The page and the row never hold the code.
        $this->get(route('register'))->assertOk()->assertDontSee($this->code());
        $row = OtpRequest::query()->sole();
        $this->assertStringNotContainsString($this->code(), $row->toJson());
        $this->assertStringNotContainsString('01711000001', $row->toJson());
        $this->assertSame(['sent', 'sign_up', '0001'], [$row->state, $row->purpose, $row->mobile_last4]);

        $wrong = $this->code() === '111111' ? '222222' : '111111';
        $this->post(route('register.store'), self::FORM + ['otp' => $wrong])->assertSessionHasErrors('otp');
        // The code of one number opens no account for another.
        $this->post(route('register.store'), ['mobile' => '01711000002'] + self::FORM + ['otp' => $this->code()])->assertSessionHasErrors('otp');
        $this->assertGuest();
        // Another mistake does not use the code up.
        $this->post(route('register.store'), ['name' => ''] + self::FORM + ['otp' => $this->code()])->assertSessionHasErrors('name');

        $typed = strtr($this->code(), array_combine(str_split('0123456789'), mb_str_split('০১২৩৪৫৬৭৮৯')));
        $this->post(route('register.store'), self::FORM + ['otp' => $typed])->assertSessionHasNoErrors()->assertRedirect(route('register.setup'));
        $user = User::query()->sole();
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertAuthenticatedAs($user);
        Auth::logout();

        // Used once.
        $this->post(route('register.store'), self::FORM + ['otp' => $this->code()])->assertSessionHasErrors('otp');
    }

    public function test_only_the_owner_of_a_number_hears_that_it_has_an_account(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->post(route('register.store'), self::FORM + ['otp' => '123456'])->assertSessionHasErrors('otp')->assertSessionDoesntHaveErrors('mobile');
        $this->post(route('register.code'), self::FORM)->assertSessionHas('status', __('account_otp.sent', ['mobile' => \App\Modules\AccountSecurity\Support\Mobile::masked('+8801711000001')]));
        $this->post(route('register.store'), self::FORM + ['otp' => $this->code()])->assertSessionHasErrors(['mobile' => __('account.errors.mobile_taken')]);
        $this->assertSame(1, User::query()->count());
    }

    public function test_a_weak_password_is_refused(): void
    {
        foreach (['01711000001', '০১৭১১০০০০০১', '+8801711000001', 'aaaaaaaa', 'Password123', '12345678'] as $weak) {
            $this->post(route('register.store'), ['password' => $weak, 'password_confirmation' => $weak] + self::FORM + ['otp' => '123456'])->assertSessionHasErrors('password');
        }
    }

    public function test_a_forgotten_password_is_set_again_and_everybody_is_signed_out(): void
    {
        $this->gateway();
        $user = User::factory()->create(['mobile' => '+8801711000001', 'password' => 'old-pass-77', 'last_login_at' => now(), 'mobile_verified_at' => null]);
        $device = (new UserDevice(['platform' => 'web', 'model' => 'x']))->forceFill(['user_id' => $user->id, 'device_uuid' => (string) \Illuminate\Support\Str::uuid(), 'device_code' => UserDevice::newCode(), 'signed_in_at' => now(), 'last_seen_at' => now()]);
        $device->save();
        $form = ['mobile' => '০১৭১১০০০০০১', 'password' => 'new-pass-88', 'password_confirmation' => 'new-pass-88'];
        $this->get(route('password.request'))->assertOk()->assertSee('OTP পাঠান');

        // A code for signing up does not set a password.
        $this->post(route('register.code'), ['mobile' => '01711000001'])->assertSessionHasNoErrors();
        $this->post(route('password.store'), $form + ['otp' => $this->code()])->assertSessionHasErrors('otp');
        $this->assertTrue(Hash::check('old-pass-77', $user->fresh()->password));

        $this->post(route('password.code'), ['mobile' => '01711000001'])->assertSessionHasNoErrors()->assertRedirect(route('password.request'));
        $this->post(route('password.store'), $form + ['otp' => $this->code()])->assertSessionHasNoErrors()->assertRedirect(route('login'))->assertSessionHas('status', __('account_otp.reset_done'));
        $user->refresh();
        $this->assertTrue(Hash::check('new-pass-88', $user->password));
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertSame('password_reset', $device->fresh()->revoke_reason);
        $this->assertGuest();
        // The number is told, and that SMS is no code.
        $this->assertSame(__('account_otp.reset_sms', [], 'bn'), end($this->gone)[1]);
        $this->assertSame(['notice', 'sent'], [OtpRequest::query()->where('purpose', 'password_reset')->where('kind', 'notice')->sole()->kind, 'sent']);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'core.account.password.reset')->count());
        $this->post(route('login.store'), ['mobile' => '01711000001', 'password' => 'new-pass-88'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_who_cannot_set_a_password_by_sms(): void
    {
        $try = function (string $mobile) {
            Cache::flush();
            $this->post(route('password.code'), ['mobile' => $mobile])->assertSessionHasNoErrors()->assertSessionHas('status');

            return $this->post(route('password.store'), ['mobile' => $mobile, 'otp' => $this->code(), 'password' => 'new-pass-88', 'password_confirmation' => 'new-pass-88'])->assertRedirect(route('password.request'));
        };
        $try('01711000009')->assertSessionHasErrors(['mobile' => __('account_otp.no_account')]);
        $long = User::factory()->create(['mobile' => '+8801711000001', 'last_login_at' => now()->subDays(MobileChange::dormantDays() + 1), 'password' => 'old-pass-77']);
        $try('01711000001')->assertSessionHasErrors(['mobile' => __('account_otp.dormant')]);
        $closed = User::factory()->create(['mobile' => '+8801711000002', 'status' => 'locked', 'last_login_at' => now(), 'password' => 'old-pass-77']);
        $try('01711000002')->assertSessionHasErrors(['mobile' => __('account_otp.closed')]);
        $admin = User::factory()->create(['mobile' => '+8801711000003', 'last_login_at' => now(), 'password' => 'old-pass-77']);
        (new PlatformAdmin)->forceFill(['user_id' => $admin->id, 'name' => 'সুমি', 'mobile' => $admin->mobile, 'roles' => ['super'], 'status' => 'active', 'reason' => 'পরীক্ষার জন্য'])->save();
        $try('01711000003')->assertSessionHasErrors(['mobile' => __('account_otp.admin')]);

        foreach ([$long, $closed, $admin] as $user) {
            $this->assertTrue(Hash::check('old-pass-77', $user->fresh()->password));
        }
    }

    public function test_a_server_without_sms_makes_no_code_and_lets_nobody_in(): void
    {
        CodeSms::$fakeMode = 'off';
        $user = User::factory()->create(['mobile' => '+8801711000005', 'mobile_verified_at' => null]);
        $this->get(route('register'))->assertOk()->assertSee(__('account_otp.not_ready'));
        $this->get(route('password.request'))->assertOk()->assertSee(__('account_otp.not_ready'));
        $this->post(route('register.code'), self::FORM)->assertSessionHasErrors(['mobile' => __('account_otp.not_ready')]);
        $this->post(route('register.store'), self::FORM + ['otp' => '123456'])->assertSessionHasErrors('otp');
        $this->assertSame([[], 0, 1], [Otp::$sent, OtpRequest::query()->count(), User::query()->count()]);
        $this->assertFalse(collect(LaunchChecks::all())->firstWhere('key', 'stand_ins')['ok']);
        $this->actingAs($user)->post(route('mobile.prove.code'))->assertSessionHas('error', __('account_otp.not_ready'));

        CodeSms::$fakeMode = 'sms';
        $this->assertTrue(collect(LaunchChecks::all())->firstWhere('key', 'stand_ins')['ok']);
    }

    public function test_which_servers_can_send(): void
    {
        $this->assertSame('test', CodeSms::mode());
        $this->app->instance(SmsGateway::class, new BulkSmsBdGateway);
        config(['hisabdali.sms_business.bulksmsbd.api_key' => null]);
        $this->assertSame('off', CodeSms::mode());
        config(['hisabdali.sms_business.bulksmsbd.api_key' => 'k']);
        $this->assertSame('sms', CodeSms::mode());
    }

    public function test_an_sms_that_did_not_go_leaves_no_code_and_costs_no_try(): void
    {
        $this->gateway();
        $this->refuses = true;

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('register.code'), self::FORM)->assertSessionHasErrors(['mobile' => __('account_otp.not_sent')]);
        }

        $this->assertFalse(Otp::waiting('sign_up', '+8801711000001'));
        $this->post(route('register.store'), self::FORM + ['otp' => $this->code()])->assertSessionHasErrors('otp');
        $this->refuses = false;
        $this->post(route('register.code'), self::FORM)->assertSessionHasNoErrors();
        $this->assertSame([4, 1], [OtpRequest::query()->where('state', 'failed')->count(), CodeSms::today()]);
    }

    public function test_the_day_has_a_limit_the_admin_sets(): void
    {
        $this->gateway();
        config(['hisabdali.account_security.otp.daily_cap' => 10]);

        for ($i = 0; $i < 10; $i++) {
            $this->assertNull(Otp::send('sign_up', '+88017110001'.sprintf('%02d', $i)));
        }

        $this->assertSame(__('account_otp.daily_cap'), Otp::send('sign_up', '+8801711000199'));
        $this->assertSame('critical', SystemAlert::query()->where('rule_key', 'sms.code_cap')->sole()->severity);
        CodeSettings::save(['daily_cap' => 20], 'বাড়াতে হলো');
        $this->assertNull(Otp::send('sign_up', '+8801711000199'));
        $this->travel(1)->days();
        $this->assertSame(0, CodeSms::today());
        // An alert closes when it has been quiet for a while, not at the first look.
        CodeSms::tidy();
        $this->travel(2)->hours();
        CodeSms::tidy();
        $this->assertSame('resolved', SystemAlert::query()->where('rule_key', 'sms.code_cap')->sole()->status);
        $this->travel(40)->days();
        CodeSms::tidy();
        $this->assertSame(0, OtpRequest::query()->count());
    }

    public function test_a_person_proves_the_number_of_an_older_account(): void
    {
        $user = User::factory()->create(['mobile' => '+8801711000001', 'mobile_verified_at' => null]);
        \Illuminate\Support\Facades\Route::middleware(['web', 'auth', 'mobile.proved'])->get('/x-proved', fn () => 'ভেতরে');
        $this->get(route('mobile.prove'))->assertRedirect(route('login'));
        $this->actingAs($user)->get('/x-proved')->assertRedirect(route('mobile.prove'));
        $this->get(route('mobile.prove'))->assertOk()->assertDontSee('01711000001');
        $this->post(route('mobile.prove.store'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->post(route('mobile.prove.code'))->assertSessionHas('status');
        $this->get(route('mobile.prove'))->assertOk()->assertDontSee($this->code());
        $this->post(route('mobile.prove.store'), ['code' => $this->code()])->assertSessionHasNoErrors()->assertRedirect(url('/x-proved'));
        $this->assertNotNull($user->fresh()->mobile_verified_at);
        $this->get('/x-proved')->assertOk();
        $this->get(route('mobile.prove'))->assertRedirect();
    }

    public function test_the_admin_page_shows_what_went_and_never_a_code(): void
    {
        $this->assertNull(Otp::send('sign_up', '+8801711000001'));
        $this->signInAdmin(['super']);

        foreach (['bn' => 'নতুন অ্যাকাউন্ট', 'en' => 'New account'] as $locale => $word) {
            $this->withSession(['locale' => $locale])->get(route('admin.code_sms.index'))->assertOk()->assertSee($word)->assertDontSee($this->code())->assertDontSee('01711000001')->assertDontSee('code_sms.');
        }

        $values = ['daily_cap' => '২,০০০', 'per_number_hour' => '4', 'per_number_day' => '6', 'per_ip_hour' => '৫০', 'change_reason' => 'মেলা চলছে'];
        $this->put(route('admin.code_sms.update'), ['daily_cap' => '1'] + $values)->assertSessionHasErrors('daily_cap');
        $this->put(route('admin.code_sms.update'), $values)->assertSessionHasNoErrors();
        $this->assertSame(['daily_cap' => 2000, 'per_number_hour' => 4, 'per_number_day' => 6, 'per_ip_hour' => 50], CodeSettings::all());
        $this->signInAdmin(['finance']);
        $this->get(route('admin.code_sms.index'))->assertOk();
        $this->put(route('admin.code_sms.update'), $values)->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.code_sms.index'))->assertForbidden();
    }
}
