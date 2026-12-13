<?php

namespace App\Support\Privacy;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * M26.06 One class of data as other modules read it (Retention::for('otp')):
 * how sensitive it is, how long it is kept, what happens at the end and
 * which outside services receive it. Read-only.
 */
final class RetentionRule
{
    /**
     * @param  list<string>  $partners  processor keys (sms_provider, ai_provider, gps_partner ...)
     * @param  list<string>  $tables
     */
    public function __construct(
        public readonly string $key,
        public readonly string $sensitivity,
        public readonly ?int $months,
        public readonly string $endAction,
        public readonly string $hostingLocation,
        public readonly array $partners,
        public readonly array $tables,
    ) {
    }

    /** Kept while the account or business exists (no fixed period). */
    public function keptWhileExists(): bool
    {
        return $this->months === null;
    }

    /**
     * Rows older than this have passed their period; null when there is no
     * fixed period. Counted in Asia/Dhaka, like the nightly job (03:30).
     */
    public function cutoff(?DateTimeInterface $now = null): ?CarbonImmutable
    {
        if ($this->months === null) {
            return null;
        }

        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now('Asia/Dhaka');

        return $now->subMonthsNoOverflow($this->months);
    }

    /** True when a row made at $madeAt has passed its period. Kept-for-law data never expires here. */
    public function isExpired(DateTimeInterface $madeAt, ?DateTimeInterface $now = null): bool
    {
        $cutoff = $this->cutoff($now);

        return $cutoff !== null && ! $this->keepsForLaw() && $madeAt < $cutoff;
    }

    public function deletes(): bool
    {
        return $this->endAction === 'delete';
    }

    public function anonymises(): bool
    {
        return $this->endAction === 'anonymise';
    }

    public function keepsForLaw(): bool
    {
        return $this->endAction === 'keep_for_law';
    }

    /** Does this data go to that outside service (ai_provider, gps_partner, sms_provider ...)? */
    public function sendsTo(string $partner): bool
    {
        return in_array($partner, $this->partners, true);
    }

    /** Sensitive personal data or secrets: encrypted or hashed (M26.01), masked in logs and exports. */
    public function isSensitive(): bool
    {
        return in_array($this->sensitivity, ['sensitive_personal', 'secret'], true);
    }
}
