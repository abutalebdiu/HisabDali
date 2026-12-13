<?php

namespace App\Modules\Sms\Support;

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
