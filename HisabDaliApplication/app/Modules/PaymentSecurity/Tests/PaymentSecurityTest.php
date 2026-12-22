<?php

namespace App\Modules\PaymentSecurity\Tests;

use App\Models\AdminMfa;
use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\OnlinePayments\Models\PaymentGateway;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\OnlinePayments\Support\Refunds;
use App\Modules\PaymentSecurity\Models\PaymentSecurityRun;
use App\Modules\PaymentSecurity\Models\PaymentSecuritySign;
use App\Modules\PaymentSecurity\Support\Checks;
use App\Modules\PaymentSecurity\Support\PaymentSecurity;
use App\Modules\PaymentSecurity\Support\Report;
use App\Modules\PaymentSecurity\Support\SecuritySettings;
use App\Modules\SystemHealth\Models\BackupRun;
use App\Modules\SystemHealth\Support\Heartbeat;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M26.09 The security test before real money: every check red and green, signing with a code, what ends a passed test, the command, the pages. Added by hand (batch 16). */
class PaymentSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $secret;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->file = storage_path('framework/testing/scan-'.getmypid().'.log');
        @mkdir(dirname($this->file), 0777, true);
        file_put_contents($this->file, "[2027-01-10] production.INFO: nothing here\n");
        config(['hisabdali.payment_security.scan' => [$this->file]]);
        $this->admin = $this->signInAdmin();
        $this->secret = $this->lock($this->admin);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        $this->app['env'] = 'testing';
        parent::tearDown();
    }

    private function lock(User $user): string
    {
        $secret = Totp::newSecret();
        (new AdminMfa)->forceFill(['user_id' => $user->getKey(), 'secret' => $secret, 'confirmed_at' => now(), 'recovery_codes' => []])->save();

        return $secret;
    }

    private function code(): string
    {
        // A code counts once; the authenticator goes by the real clock, so forget the last one instead of waiting half a minute.
        AdminMfa::query()->whereKey($this->admin->id)->update(['last_used_step' => null]);

        return Totp::code($this->secret, Totp::step());
    }

    /** @param array<string, mixed> $over */
    private function company(string $key = 'bkash', array $over = []): PaymentGateway
    {
        $row = PaymentGateway::query()->where('key', $key)->first() ?? new PaymentGateway;
        $row->forceFill($over + ['key' => $key, 'enabled' => false, 'sandbox' => false, 'credentials' => ['app_key' => 'live-app-key-0001', 'app_secret' => 'live-app-secret-0001', 'username' => 'hisabdali-live', 'password' => 'live-password-77'],
            'agreement_no' => 'HD/BK/1', 'agreement_on' => '2026-12-01', 'holds_money' => true])->save();

        return $row;
    }

    /** A server on which everything is right. */
    private function real(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://hisabdali.com', 'session.secure' => true, 'hisabdali.online_payments.test_gateway' => false, 'app.key' => 'base64:'.base64_encode(hash('sha256', 'x', true))]);
        $this->company();
        $this->beats();
        $second = $this->signInAdmin(['finance']);
        $this->lock($second);
        $this->actingAs($this->admin, 'admin');
        $this->freshAccess();
        $this->signAll();
    }

    /** The jobs and the backup are as fresh as they should be. */
    private function beats(): void
    {
        Heartbeat::beat('scheduler');
        (new BackupRun)->forceFill(['kind' => 'base', 'status' => 'ok', 'backup_label' => 'b-'.uniqid(), 'source' => 'hosting', 'started_at' => now()->subHour(), 'finished_at' => now()->subHour()])->save();
    }

    private function signAll(string $gateway = 'bkash'): void
    {
        foreach (PaymentSecurity::POINTS as $point => $about) {
            PaymentSecurity::putSign($point, $about['each'] ? $gateway : null, now('Asia/Dhaka')->toDateString(), 'দেখা হয়েছে, ফাইলে আছে', (string) $this->admin->id);
        }
    }

    /** @return array<string, array<string, mixed>> those not right, "key" or "key:gateway" => finding */
    private function red(PaymentSecurityRun $run): array
    {
        return collect($run->findings)->where('ok', false)->keyBy(fn ($f) => $f['key'].($f['gateway'] ? ':'.$f['gateway'] : ''))->all();
    }

    public function test_only_a_passed_test_lets_real_money_in(): void
    {
        $this->real();
        $this->assertFalse(PaymentSecurity::liveAllowed('bkash'));
        $this->assertSame(['security'], Gateways::missing(Gateways::row('bkash')));

        $run = PaymentSecurity::run('admin', (string) $this->admin->id);
        $this->assertSame(['restore'], array_values(array_diff(array_keys($this->red($run)), ['log_level'])));
        $this->assertTrue($run->passed);
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
        $this->assertFalse(PaymentSecurity::liveAllowed('nagad'));
        $this->assertSame([], Gateways::missing(Gateways::row('bkash')));
        $this->assertStringNotContainsString('live-app', $run->refresh()->toJson());

        // Too old after 180 days.
        $this->travel(181)->days();
        $this->assertSame([false, 'old'], [PaymentSecurity::stateOf('bkash')['allowed'], PaymentSecurity::stateOf('bkash')['why']]);
    }

    public function test_another_key_mode_or_address_needs_a_new_test(): void
    {
        $this->real();
        PaymentSecurity::run('command', null);
        $this->company('bkash', ['enabled' => true, 'min_paisa' => 5000]);
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));

        $this->company('bkash', ['credentials' => ['app_key' => 'live-app-key-0002', 'app_secret' => 'live-app-secret-0001', 'username' => 'hisabdali-live', 'password' => 'live-password-77']]);
        $this->assertSame('changed', PaymentSecurity::stateOf('bkash')['why']);
        $this->company();
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
        $this->company('bkash', ['settle_mode' => 'platform']);
        $this->assertFalse(PaymentSecurity::liveAllowed('bkash'));
        $this->company('bkash', ['settle_mode' => 'provider']);
        config(['hisabdali.online_payments.urls.bkash.live' => 'https://somewhere.else']);
        $this->assertFalse(PaymentSecurity::liveAllowed('bkash'));
    }

    public function test_every_check_can_be_red(): void
    {
        $this->travel(1)->minutes();
        // Nothing set up yet, on a computer at home.
        config(['app.url' => 'http://localhost', 'app.debug' => true, 'app.key' => 'short', 'session.secure' => null, 'hisabdali.online_payments.test_gateway' => true]);
        $red = $this->red(PaymentSecurity::run('admin', (string) $this->admin->id));
        foreach (['env', 'debug', 'address', 'cookies', 'app_key', 'set_up', 'test_gateway', 'admins', 'scheduler', 'backup', 'restore', 'sign_legal', 'sign_pentest', 'sign_key_plan'] as $key) {
            $this->assertArrayHasKey($key, $red);
        }
        $this->assertSame(['SESSION_SECURE_COOKIE=true'], $red['cookies']['values']['list']);
        $this->assertSame(1, $red['admins']['values']['count']);
    }

    public function test_what_is_wrong_with_one_company_does_not_stop_another(): void
    {
        $this->real();
        $this->company('nagad', ['sandbox' => true, 'credentials' => ['merchant_id' => 'M1', 'merchant_number' => '01800000000', 'public_key' => str_repeat('Ab', 40), 'private_key' => str_repeat('Cd', 40)]]);
        $run = PaymentSecurity::run('admin', (string) $this->admin->id);
        $this->assertFalse($run->passed);
        $this->assertEqualsCanonicalizing(['sandbox_off:nagad', 'sign_agreement:nagad', 'sign_contact:nagad', 'sign_tried:nagad'], array_values(array_diff(array_keys($this->red($run)), ['log_level', 'restore', 'sign_small_real:nagad'])));
        $this->assertSame([true, false], [PaymentSecurity::liveAllowed('bkash'), PaymentSecurity::liveAllowed('nagad')]);
    }

    public function test_a_key_lying_in_a_log_or_open_in_the_table(): void
    {
        $this->real();
        PaymentSecurity::run('admin', (string) $this->admin->id);
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
        file_put_contents($this->file, "ERROR sent {\"app_secret\":\"live-app-secret-0001\"}\n", FILE_APPEND);
        $run = PaymentSecurity::run('admin', (string) $this->admin->id);
        $found = $this->red($run)['keys_elsewhere']['values']['list'];
        $this->assertSame(['bkash app_secret ('.basename($this->file).')'], $found);
        $this->assertStringNotContainsString('live-app-secret-0001', $run->toJson());
        // Grave: the permission is gone at once and the super admin is told.
        $this->assertSame([false, 'grave'], [PaymentSecurity::liveAllowed('bkash'), PaymentSecurity::stateOf('bkash')['why']]);
        $this->assertSame(1, Notification::query()->where('user_id', $this->admin->id)->where('type', 'payment.for_finance')->where('channel', 'in_app')->count());

        DB::table('payment_gateways')->where('key', 'bkash')->update(['credentials' => json_encode(['app_key' => 'live-app-key-0001'])]);
        $this->assertArrayHasKey('keys_encrypted', $this->red(PaymentSecurity::run('admin', (string) $this->admin->id)));
        $this->assertFalse(PaymentSecurity::liveAllowed('bkash'));
    }

    public function test_a_late_job_is_red_but_does_not_stop_what_runs(): void
    {
        $this->real();
        PaymentSecurity::run('admin', (string) $this->admin->id);
        $this->travel(10)->minutes();
        $run = PaymentSecurity::run('command', null);
        $this->assertArrayHasKey('scheduler', $this->red($run));
        $this->assertSame([false, true], [$run->passed, PaymentSecurity::liveAllowed('bkash')]);
    }

    public function test_an_admin_without_a_second_lock(): void
    {
        $this->real();
        $bare = $this->signInAdmin(['finance']);
        $this->signInAdmin(['content']);
        $red = $this->red(PaymentSecurity::run('command', null));
        $this->assertSame([[$bare->name], 2], [$red['admins']['values']['list'], $red['admins']['values']['count']]);
    }

    public function test_a_missing_lock_in_the_database(): void
    {
        $this->real();
        Schema::table('online_payments', fn ($t) => $t->dropUnique(['gateway', 'txn_id']));
        DB::statement('ALTER TABLE payment_refunds DROP CONSTRAINT payment_refunds_check');
        $red = $this->red(PaymentSecurity::run('command', null));
        $this->assertSame(['online_payments_gateway_txn_id_unique', 'payment_refunds_check'], $red['constraints']['values']['list']);
    }

    public function test_the_four_tries_are_seen_on_this_server_or_signed(): void
    {
        $this->company();
        $this->assertSame(['paid', 'failed', 'cancelled', 'refund'], Checks::missingTries('bkash'));
        $red = $this->red(PaymentSecurity::run('command', null));
        $this->assertSame(['paid', 'failed', 'cancelled', 'refund'], $red['sign_tried:bkash']['values']['list']);
        $this->assertStringContainsString('টাকা ফেরত', Report::words($red['sign_tried:bkash'], 'bad'));
        $order = (string) Str::uuid7();

        foreach (['paid', 'failed', 'cancelled'] as $i => $state) {
            $p = new OnlinePayment;
            $p->forceFill(['number' => 'HP-270110-000'.$i, 'purpose' => 'sms', 'about_id' => $order, 'gateway' => 'bkash', 'sandbox' => true, 'state' => $state, 'amount_paisa' => 100, 'received_paisa' => 100, 'parts' => [], 'txn_id' => 'S'.$i, 'paid_at' => now()])->save();
        }
        $this->assertSame(['refund'], Checks::missingTries('bkash'));
        $refund = Refunds::owe(OnlinePayment::query()->where('state', 'paid')->sole(), null, 100, 'late');
        Refunds::done($refund, 'R1', now()->toDateString(), null);
        $this->assertArrayNotHasKey('sign_tried:bkash', $this->red(PaymentSecurity::run('command', null)));
    }

    public function test_stuck_payments_and_sums_that_do_not_agree(): void
    {
        $about = (string) Str::uuid7();
        $row = fn (string $n, array $over) => tap(new OnlinePayment)->forceFill($over + ['number' => $n, 'purpose' => 'invoice', 'about_id' => $about, 'gateway' => 'card', 'amount_paisa' => 500, 'parts' => []])->save();
        $row('HP-270110-0001', ['state' => 'review', 'received_paisa' => 1]);
        $row('HP-270110-0002', ['state' => 'waiting']);
        // Paid, and nobody knows what for.
        $row('HP-270110-0003', ['state' => 'paid', 'received_paisa' => 500, 'txn_id' => 'X1', 'paid_at' => now()]);
        $red = $this->red(PaymentSecurity::run('command', null));
        $this->assertArrayNotHasKey('stuck', $red);
        $this->assertSame([['HP-270110-0003'], 1], [$red['sums']['values']['list'], $red['sums']['values']['count']]);
        $this->travel(27)->hours();
        $red = $this->red(PaymentSecurity::run('command', null));
        $this->assertSame(['HP-270110-0001', 'HP-270110-0002'], $red['stuck']['values']['list']);
    }

    public function test_signing_needs_a_code_and_can_be_taken_back(): void
    {
        $this->real();
        // The forms' own token is not asked for in tests, only in production.
        $this->app['env'] = 'testing';
        PaymentSecuritySign::query()->delete();
        $to = route('admin.payment_security.sign');
        $form = ['what' => 'agreement:bkash', 'done_on' => now('Asia/Dhaka')->toDateString(), 'note' => 'চুক্তির কাগজ অফিসের ফাইলে আছে', 'code' => '000000'];
        $this->post($to, $form)->assertSessionHasErrors('code');
        $this->post($to, ['note' => 'ছোট'] + $form)->assertSessionHasErrors('note');
        $this->post($to, ['done_on' => now('Asia/Dhaka')->addDays(2)->toDateString()] + $form)->assertSessionHasErrors('done_on');
        $this->post($to, ['what' => 'agreement:nagad'] + $form)->assertSessionHasErrors('gateway');
        $this->post($to, ['what' => 'nothing'] + $form)->assertSessionHasErrors('point');
        $this->post($to, ['what' => 'agreement', 'code' => $this->code()] + $form)->assertSessionHasErrors('point');
        $this->assertSame(0, PaymentSecuritySign::query()->count());
        // Bangla digits in the code.
        $this->post($to, ['code' => strtr($this->code(), array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))] + $form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $sign = PaymentSecuritySign::query()->sole();
        $this->assertSame(['agreement', 'bkash', $this->admin->id], [$sign->point, $sign->gateway, $sign->signed_by]);

        $this->signAll();
        $this->beats();
        $this->app['env'] = 'production';
        $this->assertTrue(PaymentSecurity::run('admin', (string) $this->admin->id)->passed);
        $this->app['env'] = 'testing';
        // Taking back one that was replaced changes nothing; the one that counts ends the test.
        $this->post(route('admin.payment_security.withdraw', $sign->id), ['withdraw_note' => 'পুরনো'])->assertSessionHasNoErrors();
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
        $this->post(route('admin.payment_security.withdraw', $sign->id), ['withdraw_note' => 'আবার'])->assertSessionHasErrors('point');
        $small = PaymentSecurity::sign('small_real', 'bkash');
        $this->post(route('admin.payment_security.withdraw', $small->id), ['withdraw_note' => 'হয়নি'])->assertSessionHasNoErrors();
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
        $this->post(route('admin.payment_security.withdraw', PaymentSecurity::sign('legal', null)->id), ['withdraw_note' => 'মত বদলেছে'])->assertSessionHas('success');
        $this->assertSame('unsigned', PaymentSecurity::stateOf('bkash')['why']);
        $this->assertSame(3, AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.payment_security.withdrawn')->count());

        // A signature counts for so many days from the day it was done.
        $old = PaymentSecurity::putSign('legal', null, now('Asia/Dhaka')->subDays(400)->toDateString(), 'গত বছরের মত', (string) $this->admin->id);
        $this->assertFalse(PaymentSecurity::isFresh($old));
        $this->assertArrayHasKey('sign_legal', $this->red(PaymentSecurity::run('command', null)));
    }

    public function test_the_days_are_the_admins(): void
    {
        $to = route('admin.payment_security.settings');
        $this->put($to, ['valid_days' => '৯০', 'sign_days' => '২০০', 'change_reason' => 'বছরে চারবার', 'code' => '1'])->assertSessionHasErrors('code');
        $this->put($to, ['valid_days' => '5', 'sign_days' => '200', 'change_reason' => 'কম', 'code' => '1'])->assertSessionHasErrors('valid_days');
        $this->put($to, ['valid_days' => '৯০', 'sign_days' => '২০০', 'change_reason' => 'বছরে চারবার', 'code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertSame(['valid_days' => 90, 'sign_days' => 200], SecuritySettings::all());
    }

    public function test_the_command(): void
    {
        $this->artisan('hisab:payment-check --lang=en')->expectsOutputToContain('[MUST] The real server')->assertExitCode(1);
        $this->assertSame(['command', null], [PaymentSecurityRun::query()->sole()->source, PaymentSecurityRun::query()->sole()->run_by]);
        $this->real();
        $this->travel(1)->minutes();
        $this->beats();
        $this->artisan('hisab:payment-check --lang=bn')->expectsOutputToContain('পাস')->assertExitCode(0);
        $this->assertTrue(PaymentSecurity::liveAllowed('bkash'));
    }

    public function test_the_super_admins_hear_before_it_ends(): void
    {
        $this->real();
        $this->company('bkash', ['enabled' => true]);
        PaymentSecurity::run('admin', (string) $this->admin->id);
        $this->assertSame(0, PaymentSecurity::remind());
        $this->travel(177)->days();
        $this->assertSame([1, 1], [PaymentSecurity::remind(), PaymentSecurity::remind()]);
        $this->assertSame(1, Notification::query()->where('user_id', $this->admin->id)->where('type', 'payment.for_finance')->where('channel', 'in_app')->count());
    }

    public function test_the_pages_in_both_languages_and_who_may_open_them(): void
    {
        $this->company();
        $this->signAll();
        $this->post(route('admin.payment_security.run'))->assertRedirect(route('admin.payment_security.index'))->assertSessionHas('error');
        $run = PaymentSecurityRun::query()->sole();

        foreach (['bn', 'en'] as $locale) {
            foreach ([route('admin.payment_security.index'), route('admin.payment_security.show', $run->id)] as $url) {
                $html = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();
                $main = strip_tags((string) preg_replace('/^.*<main[^>]*>|<\/main>.*$|<script.*?<\/script>/s', '', $html));
                $this->assertDoesNotMatchRegularExpression('/payment_security\.[a-z_]+\.|system_health\.[a-z]+\.|:(list|count|need|hours|time|all|days)\b/', $main);
                $this->assertStringContainsString($locale === 'bn' ? 'ঠিক করতেই হবে' : 'Must be put right', $main);
            }
        }
        // Every text is there in both languages.
        $this->assertSame(array_keys(Arr::dot(__('payment_security', [], 'bn'))), array_keys(Arr::dot(__('payment_security', [], 'en'))));

        $this->signInAdmin(['finance']);
        $this->get(route('admin.payment_security.index'))->assertOk()->assertDontSee(route('admin.payment_security.run'), false);
        $this->post(route('admin.payment_security.run'))->assertForbidden();
        $this->post(route('admin.payment_security.sign'), [])->assertForbidden();
        $this->put(route('admin.payment_security.settings'), [])->assertForbidden();
        $this->signInAdmin(['support']);
        $this->get(route('admin.payment_security.index'))->assertForbidden();
    }
}
