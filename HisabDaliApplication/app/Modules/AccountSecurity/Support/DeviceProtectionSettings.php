<?php

namespace App\Modules\AccountSecurity\Support;

/**
 * M25.06 Device protection settings, from config('hisabdali.device_protection.*')
 * with these defaults (all [PROPOSED] in the SRS). Added by hand. The lead
 * copies DEFAULTS into config/hisabdali.php under 'device_protection'.
 *
 *     DeviceProtectionSettings::get('lock_after_minutes_default')   // 5
 *
 * The phone receives the 'policy' part with every device check, so a change
 * here reaches every phone at its next contact without an app update.
 */
final class DeviceProtectionSettings
{
    public const DEFAULTS = [
        // Sent to the phone as its lock policy (PG-A06, PG-A08, PG-A60 "এই ফোন").
        'policy' => [
            'pin_required' => true,
            'pin_length' => [4, 6],                    // OI-12: 4–6 digit PIN
            'lock_after_minutes_options' => [1, 5, 15], // FR-M25.06-01 [PROPOSED]
            'lock_after_minutes_default' => 5,          // auth.app_lock_after_minutes
            'biometric_allowed' => true,                // FR-M25.06-02: on top of the PIN
            'biometric_class' => 'strong',              // Android BiometricPrompt class 3 only
            'biometric_fail_limit' => 3,                // then PIN only until the next correct PIN
            'pin_wait_after' => 5,                      // auth.pin_wait_after (BR-M01.02-05)
            'pin_wait_seconds' => 60,
            'pin_password_after' => 10,                 // auth.pin_password_after
            'secure_screens' => true,                   // FLAG_SECURE, blank recent-apps preview (FR-M25.06-03)
            'photos_private' => true,                   // FR-M25.06-04
            'max_accounts_per_phone' => 2,              // sync.max_accounts_per_phone (FR-M25.06-05)
            'wipe_wait_hours' => 72,                    // FR-M25.06-08: push first, then wipe anyway
            'integrity_blocks' => false,                // FR-M25.06-10: a warning only
        ],
        // FR-M25.06-09: "last sent" warning (MSG-M25.06-05) for a phone quiet longer than this.
        'lost_phone_after_hours' => 24,
        // Verdicts the phone may report (FR-M25.06-10); anything else is stored as "unknown".
        'integrity_verdicts' => ['ok', 'rooted', 'emulator', 'unknown'],
        // Lengths of the reason typed for a lock, wipe or block.
        'reason' => [0, 200],
        'admin_reason' => [10, 200],
        'per_page' => 25,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.device_protection.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return array<string, mixed> the policy the phone receives, filled from the defaults */
    public static function policy(): array
    {
        return array_replace(self::DEFAULTS['policy'], (array) config('hisabdali.device_protection.policy', []));
    }
}
