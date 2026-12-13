<?php

namespace App\Modules\Privacy\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Policies\Models\PolicyDocument;
use App\Modules\Privacy\Models\Consent;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * M26.04 Consent state and the rows behind it. Added by hand.
 *
 * A person's consent of a type is the latest row of that type
 * (FR-M26.04-03). States: granted, outdated (agreed to an older version of
 * a policy that changed), withdrawn, missing. Rows are only ever added
 * (FR-M26.04-02); agreeing twice to the same version writes nothing.
 *
 * Versions: terms and privacy come from the live policy_documents row
 * (Policies module). "requires_reconsent" is not a column there yet, so
 * config privacy.reconsent_on_new_version (true) decides for every new
 * version (stand-in for M24.04). ai_processing uses config
 * privacy.ai_notice_version until an "ai_notice" policy type exists;
 * marketing has no version.
 *
 * Minors (users.is_minor): a grant of an optional consent needs the
 * guardian's code (purpose guardian_consent, to the guardian's own number,
 * never the person's: MSG-M26.04-06), and the row carries the guardian's
 * details with by_guardian = true (FR-M26.04-04). Withdrawing never needs it.
 */
class Consents
{
    public static function setting(string $key, mixed $default = null): mixed
    {
        return config('hisabdali.privacy.'.$key, $default);
    }

    /**
     * The version a new row of this type should name.
     *
     * @return array{0: ?string, 1: ?string} [policy_document_id, version]
     */
    public static function current(string $type): array
    {
        if (in_array($type, Consent::REQUIRED, true)) {
            $live = PolicyDocument::liveOf($type);

            return [$live?->getKey(), $live?->version];
        }

        if ($type === 'ai_processing') {
            return [null, (string) self::setting('ai_notice_version', '1.0')];
        }

        return [null, null];
    }

    /** @return Collection<string, Consent> latest row of each type */
    public static function latest(User $user): Collection
    {
        return Consent::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('created_at')
            ->when(DB::getDriverName() === 'pgsql', fn ($q) => $q->orderByDesc('seq'))
            ->get()
            ->unique('consent_type')
            ->keyBy('consent_type');
    }

    public static function stateOf(?Consent $row, string $type): string
    {
        if ($row === null) {
            return 'missing';
        }

        if (! $row->granted) {
            return 'withdrawn';
        }

        [, $version] = self::current($type);

        if ($version !== null && $row->policy_version !== null && $row->policy_version !== $version
            && PolicyDocument::compareVersions($row->policy_version, $version) < 0
            && (bool) self::setting('reconsent_on_new_version', true)) {
            return 'outdated';
        }

        return 'granted';
    }

    /**
     * @return array<string, array{state: string, agreed_version: ?string, current_version: ?string, by_guardian: bool, at: ?Carbon}>
     */
    public static function states(User $user): array
    {
        $latest = self::latest($user);
        $out = [];

        foreach (Consent::TYPES as $type) {
            $row = $latest->get($type);
            $out[$type] = [
                'state' => self::stateOf($row, $type),
                'agreed_version' => $row?->policy_version,
                'current_version' => self::current($type)[1],
                'by_guardian' => (bool) $row?->by_guardian,
                'at' => $row?->created_at,
            ];
        }

        return $out;
    }

    /** Required types that need agreement now (CONSENT_REQUIRED, FR-M26.04-06). */
    public static function pendingRequired(User $user): array
    {
        $states = self::states($user);

        return array_values(array_filter(Consent::REQUIRED, function ($type) use ($states) {
            return $states[$type]['current_version'] !== null && $states[$type]['state'] !== 'granted';
        }));
    }

    /** True when the person has agreed to AI processing for the current notice (FR-M26.04-07). */
    public static function allowsAi(User $user): bool
    {
        return self::states($user)['ai_processing']['state'] === 'granted';
    }

    /**
     * Agree to the current terms and privacy versions (registration or
     * re-consent). Returns the number of rows written.
     *
     * @param  list<string>  $types
     * @param  array{name: string, mobile: string, relation: string}|null  $guardian  verified guardian (minors)
     */
    public static function agree(User $user, array $types, string $channel, ?UserDevice $device = null, ?string $ip = null, ?array $guardian = null): int
    {
        $written = 0;

        DB::transaction(function () use ($user, $types, $channel, $device, $ip, $guardian, &$written) {
            User::query()->lockForUpdate()->find($user->getKey());
            $latest = self::latest($user);

            foreach (array_intersect(Consent::REQUIRED, $types) as $type) {
                [$policyId, $version] = self::current($type);

                if ($version === null) {
                    throw new RuntimeException("No published {$type} policy.");
                }

                $before = $latest->get($type);

                // Duplicate edge case: the same version already granted writes nothing.
                if ($before && $before->granted && $before->policy_version === $version) {
                    continue;
                }

                $row = self::write($user, $type, true, $policyId, $version, $channel, $device, $ip, $guardian);
                $written++;

                Audit::record($before ? 'core.security.consent.reconsented' : 'core.security.consent.granted', $row,
                    summary: __('consents.audit.granted', ['type' => __('consents.options.consent_type.'.$type, [], 'bn'), 'version' => $version], 'bn'),
                    changes: ['policy_version' => [$before?->policy_version, $version]],
                    meta: ['channel' => $channel, 'by_guardian' => $guardian !== null],
                    business: false,
                    actor: $user);
            }
        });

        return $written;
    }

    /**
     * Registration hook (shared change for AuthPageController::registerStore):
     * terms and privacy rows in the same transaction as the account
     * (FR-M01.01-05), is_minor and the verified guardian for a minor.
     *
     * @param  array{name: string, mobile: string, relation: string}|null  $guardian
     */
    public static function recordRegistration(User $user, string $channel, bool $isMinor, ?array $guardian, ?UserDevice $device = null, ?string $ip = null): void
    {
        if ($isMinor && $guardian === null) {
            throw new RuntimeException('A minor needs a verified guardian.');
        }

        DB::transaction(function () use ($user, $channel, $isMinor, $guardian, $device, $ip) {
            $user->forceFill(['is_minor' => $isMinor])->save();
            self::agree($user, Consent::REQUIRED, $channel, $device, $ip, $isMinor ? $guardian : null);

            if ($isMinor) {
                Audit::record('core.security.guardian.verified', $user,
                    summary: __('consents.audit.guardian_verified', ['relation' => __('consents.options.guardian_relation.'.$guardian['relation'], [], 'bn'), 'last4' => Mobile::last4($guardian['mobile'])], 'bn'),
                    meta: ['relation' => $guardian['relation']],
                    business: false,
                    actor: $user);
            }
        });
    }

    /**
     * Switch an optional consent (AI, marketing) on or off. Returns the
     * message to show; writes nothing when already in that state.
     *
     * @param  array{name: string, mobile: string, relation: string}|null  $guardian  verified guardian (a minor switching on)
     */
    public static function setOptional(User $user, string $type, bool $on, string $channel, ?UserDevice $device = null, ?string $ip = null, ?array $guardian = null): string
    {
        if (! in_array($type, Consent::OPTIONAL, true)) {
            throw new RuntimeException("{$type} cannot be switched here.");
        }

        if ($on && $user->is_minor && $guardian === null) {
            throw new RuntimeException('A minor needs the guardian\'s code to switch this on.');
        }

        $message = $on
            ? ($type === 'ai_processing' ? __('consents.msg.ai_granted') : __('consents.msg.marketing_on'))
            : ($type === 'ai_processing' ? __('consents.msg.ai_withdrawn') : __('consents.msg.marketing_off'));

        DB::transaction(function () use ($user, $type, $on, $channel, $device, $ip, $guardian) {
            User::query()->lockForUpdate()->find($user->getKey());
            $state = self::stateOf(self::latest($user)->get($type), $type);

            if (($on && $state === 'granted') || (! $on && in_array($state, ['withdrawn', 'missing'], true))) {
                return;
            }

            [$policyId, $version] = self::current($type);
            $row = self::write($user, $type, $on, $policyId, $version, $channel, $device, $ip, $on ? $guardian : null);

            Audit::record($on ? 'core.security.consent.granted' : 'core.security.consent.withdrawn', $row,
                summary: __($on ? 'consents.audit.granted' : 'consents.audit.withdrawn', ['type' => __('consents.options.consent_type.'.$type, [], 'bn'), 'version' => (string) $version], 'bn'),
                changes: ['granted' => [$state === 'granted', $on]],
                meta: ['channel' => $channel, 'by_guardian' => $on && $guardian !== null],
                business: false,
                actor: $user);
        });

        return $message;
    }

    /** The guardian on record: from the person's latest row given by a guardian. */
    public static function guardianOnRecord(User $user): ?array
    {
        $row = Consent::query()
            ->where('user_id', $user->getKey())
            ->where('by_guardian', true)
            ->orderByDesc('created_at')
            ->when(DB::getDriverName() === 'pgsql', fn ($q) => $q->orderByDesc('seq'))
            ->first();

        return $row ? ['name' => $row->guardian_name, 'mobile' => $row->guardian_mobile_enc, 'relation' => $row->guardian_relation] : null;
    }

    /** Send the guardian's code. Returns null when sent, else the message (MSG-M26.04-06, OTP limits). */
    public static function sendGuardianCode(?string $ownMobile, string $guardianMobile, ?string $ip = null): ?string
    {
        $guardianMobile = Mobile::normalize($guardianMobile) ?? $guardianMobile;

        if ($ownMobile !== null && Mobile::normalize($ownMobile) === $guardianMobile) {
            return __('consents.msg.guardian_same_number');
        }

        return Otp::send('guardian_consent', $guardianMobile, $ip);
    }

    /** @param  array{name: string, mobile: string, relation: string}|null  $guardian */
    private static function write(User $user, string $type, bool $granted, ?string $policyId, ?string $version, string $channel, ?UserDevice $device, ?string $ip, ?array $guardian): Consent
    {
        $row = new Consent;
        $row->forceFill([
            'user_id' => $user->getKey(),
            'consent_type' => $type,
            'policy_document_id' => $policyId,
            'policy_version' => $version,
            'granted' => $granted,
            'by_guardian' => $guardian !== null,
            'guardian_name' => $guardian['name'] ?? null,
            'guardian_mobile_enc' => $guardian['mobile'] ?? null,
            'guardian_mobile_hash' => isset($guardian['mobile']) ? Mobile::hash($guardian['mobile']) : null,
            'guardian_mobile_last4' => isset($guardian['mobile']) ? Mobile::last4($guardian['mobile']) : null,
            'guardian_relation' => $guardian['relation'] ?? null,
            'guardian_verified_at' => $guardian !== null ? now() : null,
            'channel' => in_array($channel, Consent::CHANNELS, true) ? $channel : 'web',
            'device_id' => $device?->getKey(),
            'ip' => $ip,
        ])->save();

        return $row;
    }
}
