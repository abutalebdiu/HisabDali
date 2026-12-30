<?php

namespace App\Modules\Sms\Support;

use App\Support\Display;
use Illuminate\Support\Facades\Lang;

/**
 * Picks the gateway for business SMS (M22.06). Written by hand.
 *
 * The container binding SmsGateway wins when there is one (see the batch
 * report: AppServiceProvider binds SmsGateway to SmsGateways::make()).
 * Otherwise config('hisabdali.sms_business.gateway'): bulksmsbd or log.
 * Tests always get LogSmsGateway unless they bind their own.
 */
final class SmsGateways
{
    public static function make(): SmsGateway
    {
        if (app()->runningUnitTests()) {
            return new LogSmsGateway;
        }

        return match ((string) SmsSettings::get('gateway')) {
            'bulksmsbd' => new BulkSmsBdGateway,
            default => new LogSmsGateway,
        };
    }

    /** The gateway BusinessSms uses now. */
    public static function current(): SmsGateway
    {
        return app()->bound(SmsGateway::class) ? app(SmsGateway::class) : self::make();
    }

    /** Why an SMS did not go, in words; a code of the company that we have no words for is shown as its number, and what a person typed stays as typed. Added by hand (batch 50). */
    public static function why(?string $error, ?string $locale = null): string
    {
        $error = (string) $error;

        return match (true) {
            $error === '' => '',
            preg_match('/^[a-z0-9_]+$/', $error) === 1 && Lang::has('sms.errors.'.$error, $locale) => (string) __('sms.errors.'.$error, [], $locale),
            preg_match('/^bulksmsbd_(\d+)$/', $error, $m) === 1 => (string) __('sms.company_code', ['code' => Display::digits($m[1])], $locale),
            default => $error,
        };
    }

    /** Short name kept on sms_messages.gateway. */
    public static function name(SmsGateway $gateway): string
    {
        return match (true) {
            $gateway instanceof LogSmsGateway => 'log',
            $gateway instanceof BulkSmsBdGateway => 'bulksmsbd',
            default => mb_substr(strtolower(class_basename($gateway)), 0, 20),
        };
    }
}
