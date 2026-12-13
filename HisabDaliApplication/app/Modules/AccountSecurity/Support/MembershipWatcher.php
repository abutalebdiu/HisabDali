<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\Membership;
use Throwable;

/**
 * M25.06 + M02.03: when a member is removed, their phones get the business
 * wipe order (user_devices.wipe_business_ids); when they become active again
 * before the phone wiped, the order is lifted. Added by hand (batch 8).
 *
 * Not registered by itself (Staff is not this module's to edit): the lead
 * adds one line to AppServiceProvider::boot():
 *
 *     \App\Modules\AccountSecurity\Support\MembershipWatcher::register();
 */
final class MembershipWatcher
{
    public static function register(): void
    {
        Membership::updated(function (Membership $membership): void {
            self::changed($membership);
        });
    }

    public static function changed(Membership $membership): void
    {
        if (! $membership->wasChanged('status')) {
            return;
        }

        try {
            if ($membership->status === Membership::REMOVED) {
                DeviceProtection::memberRemoved($membership);
            } elseif ($membership->status === Membership::ACTIVE) {
                // Active again (restored, or re-invited and accepted): lift removal orders still waiting.
                DeviceProtection::memberRestored($membership);
            }
        } catch (Throwable $e) {
            // The staff change has already been saved; a missing wipe order is logged, never fatal.
            report($e);
        }
    }
}
