<?php

namespace App\Modules\Sms\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Models\SmsWalletEntry;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\LogSmsGateway;
use App\Modules\Sms\Support\SmsException;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsText;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * M22.06 / M22.07 The batch-5 SMS contract: segments, the wallet, sending
 * with the charge, refunds and the low-balance alerts (SRS R1 Part 7 §7.7,
 * §7.8; BR-M22.06-01, -02; BR-M22.07-01 to -03; AC-M10.05-01, -02).
 * Written by hand in batch 5; not run yet (no vendor/ in the build box).
 */
class SmsServiceTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        ['business' => $this->business, 'user' => $user] = $this->signInOwner('retail');
        $this->userId = (string) $user->getKey();
        LogSmsGateway::$sent = [];
    }

    private function failingGateway(bool $throw = false): void
    {
        $this->app->instance(SmsGateway::class, new class($throw) implements SmsGateway
        {
            public function __construct(private bool $throw) {}

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                if ($this->throw) {
                    throw new \RuntimeException('timeout');
                }

                return ['ok' => false, 'provider_ref' => null, 'error' => 'rejected'];
            }
        });
    }

    private function entries(): \Illuminate\Support\Collection
    {
        return SmsWalletEntry::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->orderBy('created_at')->get();
    }

    public function test_segments_follow_gsm_and_unicode_limits(): void
    {
        $this->assertSame(0, SmsText::segments(''));
        $this->assertSame(1, SmsText::segments(str_repeat('a', 160)));
        $this->assertSame(2, SmsText::segments(str_repeat('a', 161)));
        $this->assertSame(2, SmsText::segments(str_repeat('a', 306)));
        $this->assertSame(3, SmsText::segments(str_repeat('a', 307)));
        $this->assertSame(1, SmsText::segments(str_repeat('ক', 70)));
        $this->assertSame(2, SmsText::segments(str_repeat('ক', 71)));
        $this->assertSame(2, SmsText::segments(str_repeat('ক', 134)));
        $this->assertSame(3, SmsText::segments(str_repeat('ক', 135)));
        // One Bangla letter makes the whole text Unicode.
        $this->assertTrue(SmsText::isUnicode('Due ৳2,500'));
        $this->assertFalse(SmsText::isUnicode('Due Tk 2,500'));
        $this->assertSame(1, SmsText::segments('আপনার বাকি ৳২,৫০০.০০'));
    }

    public function test_credit_adds_segments_with_an_entry_and_an_audit_event(): void
    {
        $this->assertSame(0, SmsWallet::balance($this->business));

        $this->assertSame(500, SmsWallet::credit($this->business, 500, 'purchase', null, $this->userId, 'প্যাক'));
        $this->assertSame(600, SmsWallet::credit($this->business, 100, 'grant'));

        $this->assertSame(600, SmsWallet::balance($this->business));
        $this->assertSame([[500, 'purchase', 500], [100, 'grant', 600]], $this->entries()->map(fn ($e) => [$e->change, $e->reason, $e->balance_after])->all());
        $this->assertSame(2, AuditLog::withoutGlobalScopes()->where('event', 'core.notification.sms.credited')->count());
    }

    public function test_credit_refuses_a_wrong_reason_or_count(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SmsWallet::credit($this->business, 10, 'send');
    }

    public function test_credit_refuses_zero_segments(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SmsWallet::credit($this->business, 0, 'grant');
    }

    /** AC-M10.05-01: balance 100, one Bangla segment sent, balance 99. */
    public function test_send_takes_the_segments_first_and_logs_the_message(): void
    {
        SmsWallet::credit($this->business, 100, 'grant');

        $sms = BusinessSms::send($this->business, '০১৭১২৩৪৫৬৭৮', 'রহিম ট্রেডার্স: আপনার বাকি ৳২,৫০০.০০', 'statement', null, null, $this->userId);

        $this->assertSame(SmsMessage::SENT, $sms->status);
        $this->assertSame('+8801712345678', $sms->mobile);
        $this->assertSame(1, $sms->segments);
        $this->assertTrue($sms->unicode);
        $this->assertTrue($sms->charged);
        $this->assertSame('log', $sms->gateway);
        $this->assertNotNull($sms->sent_at);
        $this->assertSame(99, SmsWallet::balance($this->business));
        $this->assertSame([-1, 'send', 99], [$this->entries()->last()->change, $this->entries()->last()->reason, $this->entries()->last()->balance_after]);
        $this->assertSame($sms->getMorphClass(), $this->entries()->last()->ref_type);
        $this->assertCount(1, LogSmsGateway::$sent);
    }

    /** AC-M10.05-02 / BR-M22.07-02: no balance, nothing sent, nothing taken. */
    public function test_send_without_balance_is_logged_as_no_balance_and_takes_nothing(): void
    {
        $sms = BusinessSms::send($this->business, '01712345678', 'আপনার বাকি ৳২,৫০০.০০', 'dues_reminder');

        $this->assertSame(SmsMessage::NO_BALANCE, $sms->status);
        $this->assertFalse($sms->charged);
        $this->assertSame(0, SmsWallet::balance($this->business));
        $this->assertCount(0, $this->entries());
        $this->assertCount(0, LogSmsGateway::$sent);
    }

    public function test_a_message_needing_more_than_the_balance_is_not_sent(): void
    {
        SmsWallet::credit($this->business, 1, 'grant');

        $sms = BusinessSms::send($this->business, '01712345678', str_repeat('ক', 100), 'manual');

        $this->assertSame(2, $sms->segments);
        $this->assertSame(SmsMessage::NO_BALANCE, $sms->status);
        $this->assertSame(1, SmsWallet::balance($this->business));
    }

    /** BR-M22.06-02: a failed send gives the segments back at once. */
    public function test_a_gateway_failure_refunds_the_segments(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $this->failingGateway();

        $sms = BusinessSms::send($this->business, '01712345678', str_repeat('a', 200), 'statement');

        $this->assertSame(SmsMessage::FAILED, $sms->status);
        $this->assertSame('rejected', $sms->error);
        $this->assertNotNull($sms->refunded_at);
        $this->assertSame(10, SmsWallet::balance($this->business));
        $this->assertSame(['grant', 'send', 'refund'], $this->entries()->pluck('reason')->all());
    }

    public function test_a_gateway_exception_counts_as_a_failure(): void
    {
        SmsWallet::credit($this->business, 5, 'grant');
        $this->failingGateway(throw: true);

        $sms = BusinessSms::send($this->business, '01712345678', 'hello', 'statement');

        $this->assertSame(SmsMessage::FAILED, $sms->status);
        $this->assertSame('gateway_error', $sms->error);
        $this->assertSame(5, SmsWallet::balance($this->business));
    }

    public function test_a_wrong_number_a_long_text_and_an_opted_out_party_are_logged_but_not_charged(): void
    {
        SmsWallet::credit($this->business, 100, 'grant');

        $this->assertSame('invalid_mobile', BusinessSms::send($this->business, '0171', 'hello', 'manual')->error);
        $this->assertSame('body_length', BusinessSms::send($this->business, '01712345678', '   ', 'manual')->error);
        // 600 emoji are 1,200 UTF-16 units: 18 Unicode segments, over the 15 allowed.
        $this->assertSame('too_long', BusinessSms::send($this->business, '01712345678', str_repeat('😀', 600), 'manual')->error);

        $this->assertSame(100, SmsWallet::balance($this->business));
        $this->assertSame(3, SmsMessage::withoutGlobalScope('business')->where('status', SmsMessage::FAILED)->where('charged', false)->count());
    }

    public function test_a_bad_purpose_is_a_programming_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BusinessSms::send($this->business, '01712345678', 'hello', 'Dues Reminder!');
    }

    public function test_preview_counts_people_and_segments_against_the_balance(): void
    {
        SmsWallet::credit($this->business, 3, 'grant');

        $preview = BusinessSms::preview($this->business, [
            ['01712345678', 'আপনার বাকি ৳২,৫০০.০০'],
            ['mobile' => '01812345678', 'body' => str_repeat('ক', 71)],
        ]);

        $this->assertSame(['count' => 2, 'segments' => 3, 'balance' => 3, 'enough' => true], $preview);
        // 67 Bangla letters a part: 202 letters are 4 parts, one more than the balance.
        $this->assertFalse(BusinessSms::preview($this->business, [['01712345678', str_repeat('ক', 202)]])['enough']);
    }

    /** BR-M22.07-03: one alert when crossing the limit, one at 0, none again until a purchase lifts it. Since batch 49 a notice in the app, never an SMS. */
    public function test_low_and_empty_alerts_go_once_each(): void
    {
        $told = fn () => \App\Modules\Notifications\Models\Notification::query()->where('channel', 'in_app')->where('type', 'like', 'sms.balance_%')->orderBy('id')->get();
        $this->business->forceFill(['settings' => ['sms' => ['low_balance_alert' => 2]]])->save();
        SmsWallet::credit($this->business, 4, 'grant');

        BusinessSms::send($this->business, '01712345678', 'one', 'manual');   // 3, above the limit
        $this->assertCount(0, $told());

        BusinessSms::send($this->business, '01712345678', 'two', 'manual');   // 2: low
        BusinessSms::send($this->business, '01712345678', 'three', 'manual'); // 1: no new alert
        $this->assertCount(1, $told());
        $this->assertStringContainsString('SMS balance কমে ২টি হয়েছে', $told()[0]->body);
        $this->assertSame([(string) $this->business->owner_id, '/panel/sms_purchases', (string) $this->business->getKey()], [(string) $told()[0]->user_id, $told()[0]->safeUrl(), (string) $told()[0]->business_id]);

        BusinessSms::send($this->business, '01712345678', 'four', 'manual');  // 0: empty
        $this->assertCount(2, $told());
        $this->assertStringContainsString('SMS balance শেষ', $told()[1]->body);
        $this->assertTrue(SmsWallet::isLow($this->business));

        $this->withoutVite();
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.sms.balance'))->assertSee('ব্যালেন্স শেষ');

        SmsWallet::credit($this->business, 10, 'purchase');                     // 10: re-armed
        $this->get(route('panel.home'))->assertOk()->assertDontSee('১০টি SMS বাকি');
        $this->assertFalse(SmsWallet::isLow($this->business));
        foreach (range(1, 8) as $i) {
            BusinessSms::send($this->business, '01712345678', 'again '.$i, 'manual');
        }
        $this->assertCount(3, $told());
        // Four that went and eight more: the alerts themselves are no SMS and take no balance.
        $this->assertSame([12, 0], [\App\Modules\Sms\Models\SmsMessage::withoutGlobalScope('business')->count(), \Illuminate\Support\Facades\DB::table('otp_requests')->count()]);
    }

    public function test_the_low_limit_comes_from_the_business_setting(): void
    {
        $this->assertSame(50, SmsWallet::lowLimit($this->business));

        $this->business->forceFill(['settings' => ['sms' => ['low_balance_alert' => 0]]])->save();
        $this->assertSame(0, SmsWallet::lowLimit($this->business));

        SmsWallet::credit($this->business, 1, 'grant');
        $this->assertFalse(SmsWallet::isLow($this->business));
    }

    public function test_a_failure_report_within_24_hours_refunds_once(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $sms = BusinessSms::send($this->business, '01712345678', 'hello', 'statement');
        $this->assertSame(9, SmsWallet::balance($this->business));

        $this->assertTrue(BusinessSms::report($sms, 'failed', 'number off'));
        $this->assertSame(SmsMessage::FAILED, $sms->status);
        $this->assertSame(10, SmsWallet::balance($this->business));
        $this->assertFalse(BusinessSms::refund($sms));
        $this->assertSame(10, SmsWallet::balance($this->business));

        $this->expectException(SmsException::class);
        BusinessSms::report($sms, 'delivered');
    }

    public function test_a_failure_reported_after_24_hours_stays_charged(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $sms = BusinessSms::send($this->business, '01712345678', 'hello', 'statement');

        $this->travel(25)->hours();

        $this->assertFalse(BusinessSms::report($sms, 'failed'));
        $this->assertSame(SmsMessage::FAILED, $sms->status);
        $this->assertSame(9, SmsWallet::balance($this->business));
    }

    public function test_delivered_is_recorded(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $sms = BusinessSms::send($this->business, '01712345678', 'hello', 'statement');

        BusinessSms::report($sms, 'delivered');

        $this->assertSame(SmsMessage::DELIVERED, $sms->fresh()->status);
        $this->assertNotNull($sms->fresh()->delivered_at);
    }

    public function test_messages_of_a_source_are_found_with_for_ref(): void
    {
        SmsWallet::credit($this->business, 10, 'grant');
        $other = BusinessSms::send($this->business, '01712345678', 'first', 'manual');
        $sms = BusinessSms::send($this->business, '01712345678', 'hello', 'statement', null, $other);

        $this->assertSame([(string) $sms->getKey()], SmsMessage::withoutGlobalScope('business')->forRef($other)->pluck('id')->map(fn ($id) => (string) $id)->all());
    }

    /** Batch 49: a live server without a gateway gives the SMS back instead of saying "sent". */
    public function test_a_live_server_without_a_gateway_takes_nothing_from_the_balance(): void
    {
        SmsWallet::credit($this->business, 10, 'grant', null, $this->userId);
        $this->app->detectEnvironment(fn () => 'production');
        $sms = BusinessSms::send($this->business, '01712345678', 'Hello', 'manual', userId: $this->userId);
        $this->app->detectEnvironment(fn () => 'testing');

        $this->assertSame(SmsMessage::FAILED, $sms->status);
        $this->assertSame('gateway_off', $sms->error);
        $this->assertSame(10, SmsWallet::balance($this->business));
        $this->assertSame([], LogSmsGateway::$sent);
    }

    /** Batch 49: an SMS that did not go took nothing, so nobody hears "used up"; the real crossing is told later. */
    public function test_an_sms_that_comes_back_raises_no_alert(): void
    {
        $gateway = new FakeSmsGateway;
        $gateway->refuse = true;
        $this->app->instance(\App\Modules\Sms\Support\SmsGateway::class, $gateway);
        SmsWallet::credit($this->business, 1, 'grant');
        $told = fn () => \App\Modules\Notifications\Models\Notification::query()->where('type', 'like', 'sms.balance_%')->where('channel', 'in_app')->pluck('type')->all();

        $this->assertSame('failed', BusinessSms::send($this->business, '01712345678', 'Hello', 'manual')->status);
        $this->assertSame([1, null, []], [SmsWallet::balance($this->business), SmsWallet::account($this->business)->alert_level, $told()]);

        $gateway->refuse = false;
        $this->assertSame('sent', BusinessSms::send($this->business, '01712345678', 'Hello', 'manual')->status);
        $this->assertSame([0, 'empty', ['sms.balance_empty']], [SmsWallet::balance($this->business), SmsWallet::account($this->business)->alert_level, $told()]);
    }
}
