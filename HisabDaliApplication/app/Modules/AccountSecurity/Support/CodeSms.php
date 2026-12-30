<?php

namespace App\Modules\AccountSecurity\Support;

use App\Modules\AccountSecurity\Models\OtpRequest;
use App\Modules\Sms\Support\BulkSmsBdGateway;
use App\Modules\Sms\Support\BusinessSms;
use App\Modules\Sms\Support\LogSmsGateway;
use App\Modules\Sms\Support\SmsGateways;
use App\Modules\Sms\Support\SmsSettings;
use App\Modules\Sms\Support\SmsText;
use App\Modules\SystemHealth\Support\AlertService;
use App\Modules\Templates\Models\NotificationTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M01.01 Sends the codes of Otp, and the security notices of Notice, by SMS
 * at HisabDali's own cost, through the gateway of the Sms module. Added by
 * hand (batch 19). What happens depends on the server (mode()):
 *  - sms: a real gateway with its key: the SMS goes out;
 *  - log: a local machine without a gateway: the code is written to
 *    storage/logs/laravel.log for the developer, never on a page;
 *  - off: any other server without a gateway: no code is made or sent and
 *    the pages say so. A code is never let through unchecked;
 *  - test: tests; Otp::$sent holds the codes.
 */
final class CodeSms
{
    /** Tests only: act as another kind of server. */
    public static ?string $fakeMode = null;

    /** SMS template of each purpose (Templates module); others use otp.code. */
    private const TEMPLATES = [
        'delete_account' => 'otp.code_delete',
        'change_mobile_old' => 'otp.code_change_mobile',
        'change_mobile_new' => 'otp.code_change_mobile',
        'data_export' => 'otp.code_export',
    ];

    public static function mode(): string
    {
        if (self::$fakeMode !== null && app()->runningUnitTests()) {
            return self::$fakeMode;
        }

        $gateway = SmsGateways::current();

        return match (true) {
            $gateway instanceof LogSmsGateway => match (true) {
                app()->runningUnitTests() => 'test',
                app()->environment('local') && (bool) config('hisabdali.account_security.otp.log_in_local', true) => 'log',
                default => 'off',
            },
            $gateway instanceof BulkSmsBdGateway => BulkSmsBdGateway::hasKey() ? 'sms' : 'off',
            default => 'sms',
        };
    }

    /** Can a person get a code from this server? */
    public static function ready(): bool
    {
        return self::mode() !== 'off';
    }

    /** Can a notice really leave this server by SMS? On a local machine it cannot: codes are only written to the log there. */
    public static function canSend(): bool
    {
        return in_array(self::mode(), ['sms', 'test'], true);
    }

    /** Codes sent since midnight in Dhaka. */
    public static function today(): int
    {
        return OtpRequest::query()->where('kind', OtpRequest::CODE)->where('state', OtpRequest::SENT)->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count();
    }

    public static function capReached(): bool
    {
        return self::today() >= CodeSettings::get('daily_cap');
    }

    /** Send one code. False: it did not go, and the code must not wait for anybody. $forName: whose guardian reads it. */
    public static function code(string $purpose, string $mobile, string $code, int $minutes, ?string $forName = null): bool
    {
        $mode = self::mode();

        if ($mode === 'off') {
            return false;
        }

        if ($mode === 'log') {
            Log::info('Code (local machine, not sent) '.$purpose.' to '.Mobile::masked($mobile).': '.$code);
        }

        return self::deliver(OtpRequest::CODE, $purpose, $mobile, self::text($purpose, $code, $minutes, $forName), $mode);
    }

    /**
     * A security notice to a number (number or password changed, account to be
     * deleted): goes when the work is really saved, never stops it, and is not
     * counted in the daily limit of codes.
     */
    public static function notice(string $purpose, string $mobile, string $text): void
    {
        if (self::mode() !== 'sms' || Mobile::normalize($mobile) === null) {
            return;
        }

        DB::afterCommit(function () use ($purpose, $mobile, $text) {
            try {
                self::deliver(OtpRequest::NOTICE, $purpose, $mobile, $text, 'sms');
            } catch (Throwable $e) {
                Log::warning('A security notice did not go', ['purpose' => $purpose, 'error' => $e::class]);
            }
        });
    }

    /**
     * A notice that is sent now and whose end the caller must know (the SMS of
     * a breach notice, M26.08). True only when the gateway took it.
     */
    public static function now(string $purpose, string $mobile, string $text): bool
    {
        return self::canSend() && Mobile::normalize($mobile) !== null && self::deliver(OtpRequest::NOTICE, $purpose, $mobile, $text, self::mode());
    }

    /** Notices of one purpose the gateway took since midnight in Dhaka. */
    public static function noticesToday(string $purpose): int
    {
        return OtpRequest::query()->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->where('kind', OtpRequest::NOTICE)
            ->where('state', OtpRequest::SENT)->where('purpose', $purpose)->count();
    }

    /** Rows older than the time of the data class "otp", and the alert of a day that is over. */
    public static function tidy(): int
    {
        if (self::today() * 100 < CodeSettings::get('daily_cap') * (int) config('hisabdali.account_security.otp.warn_percent', 80)) {
            AlertService::clear('sms.code_cap', 'platform');
        }

        return \App\Support\Privacy\Retention::free(OtpRequest::query(), 'otp', numbers: ['mobile_hash' => 'hash'])->where('created_at', '<', \App\Support\Privacy\Retention::before('otp', now()->subMonthsNoOverflow(self::keepMonths())))->delete();
    }

    /** Months the rows are kept: as the class "otp" says, also when that is longer; one month where it says nothing. */
    public static function keepMonths(): int
    {
        return max(1, (int) \App\Modules\DataRetention\Support\Periods::of('otp'));
    }

    // ---------------------------------------------------------------- inside

    private static function deliver(string $kind, string $purpose, string $mobile, string $text, string $mode): bool
    {
        $gateway = SmsGateways::current();
        $result = ['ok' => true];

        if ($mode === 'sms') {
            try {
                $result = $gateway->send((string) BusinessSms::normalizeMobile($mobile), $text, SmsSettings::get('sender_id'));
            } catch (Throwable) {
                $result = ['ok' => false, 'error' => 'gateway_error'];
            }
        }

        $ok = (bool) ($result['ok'] ?? false);
        $row = (new OtpRequest)->forceFill([
            'kind' => $kind, 'purpose' => mb_substr($purpose, 0, 30), 'mobile_hash' => Mobile::hash($mobile), 'mobile_last4' => Mobile::last4($mobile),
            'state' => $ok ? OtpRequest::SENT : OtpRequest::FAILED, 'segments' => SmsText::segments($text),
            'gateway' => SmsGateways::name($gateway), 'reason' => $ok ? null : mb_substr((string) ($result['error'] ?? 'gateway_failed'), 0, 60),
        ]);

        try {
            $row->save();
        } catch (Throwable $e) {
            // A notice that went has gone, written down or not: the caller must not send it again.
            if ($kind !== OtpRequest::NOTICE) {
                throw $e;
            }
            Log::warning('A notice was not written down', ['purpose' => $purpose, 'ok' => $ok, 'error' => $e::class]);
        }

        if ($ok && $kind === OtpRequest::CODE && $mode === 'sms') {
            self::watchCap();
        }

        return $ok;
    }

    /** Admins hear when most of the day's codes are used, and when all are (BR-M01.01-05). */
    private static function watchCap(): void
    {
        $cap = (int) CodeSettings::get('daily_cap');
        $used = (int) floor(self::today() * 100 / max(1, $cap));
        $warn = (int) config('hisabdali.account_security.otp.warn_percent', 80);

        // Only at the two steps, not with each SMS between them.
        if (! in_array(self::today(), [(int) ceil($cap * $warn / 100), $cap], true)) {
            return;
        }

        try {
            AlertService::raise('sms.code_cap', 'platform', $used >= 100 ? 'critical' : 'warning', $used, $used >= 100 ? 100 : $warn, 'pct', ['count' => self::today()]);
        } catch (Throwable $e) {
            Log::warning('The alert about the daily limit of codes did not go', ['error' => $e::class]);
        }
    }

    private static function text(string $purpose, string $code, int $minutes, ?string $forName = null): string
    {
        $locale = app()->getLocale() === 'en' ? 'en' : 'bn';

        // A guardian is told who asks and what the code says yes to, not "tell nobody" (BR-M26.04-02, batch 49).
        // The name is the asker's own words: letters only and short, so that it carries no link and no number.
        if ($purpose === 'guardian_consent') {
            $name = trim(mb_substr(trim((string) preg_replace('/[^\p{L}\p{M} ]+/u', ' ', (string) $forName)), 0, 25));

            return __($name === '' ? 'account_otp.sms_guardian_plain' : 'account_otp.sms_guardian', ['name' => $name, 'code' => $code, 'minutes' => $minutes], $locale);
        }

        $body = null;

        try {
            $body = DB::transaction(fn () => NotificationTemplate::render(self::TEMPLATES[$purpose] ?? 'otp.code', 'sms', $locale, [
                'app' => $locale === 'en' ? 'HisabDali' : 'হিসাবডালি', 'code' => $code, 'minutes' => $minutes, 'hash' => '',
            ])['body'] ?? null);
        } catch (Throwable) {
            // The words below.
        }

        // Whatever the admin wrote in the template, the code must be in it.
        return is_string($body) && str_contains($body, $code) ? trim($body) : __('account_otp.sms', ['code' => $code, 'minutes' => $minutes], $locale);
    }
}
