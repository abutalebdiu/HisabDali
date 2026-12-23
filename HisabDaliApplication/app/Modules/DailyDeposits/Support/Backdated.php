<?php

namespace App\Modules\DailyDeposits\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * M38.05 An entry written later than its day: how many days, is a reason
 * asked, and the line in the audit log.
 *
 *     $late = Backdated::mark($business, '2026-12-23', $reason);   // ['late_days' => 2, 'late_reason' => '…'], or DailyException
 *     Backdated::log($business, $deposit, 'daily_deposit', 'written', '2026-12-23', $late['late_reason']);
 *
 * Yesterday does not count until an hour of the morning that the business
 * sets (10:00 at the start): the money of the evening is often written
 * then. What is taken back is always in the log, also in that hour. The
 * days between are kept on the row, so another rule moves no old mark.
 * Added by hand (batch 22).
 */
final class Backdated
{
    /** Days between the day of the entry and now; 0 when it does not count as late. */
    public static function days(Business $business, string $day): int
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $days = self::between($day, $now);

        return $days === 1 && $now->hour < (int) DailySettings::of($business)['late_until'] ? 0 : $days;
    }

    /** Whole days from the one to the other, never below 0. */
    public static function between(string $day, DateTimeInterface $at): int
    {
        return max(0, (int) CarbonImmutable::parse($day, 'UTC')->diffInDays(CarbonImmutable::parse(CarbonImmutable::instance($at)->timezone('Asia/Dhaka')->toDateString(), 'UTC'), false));
    }

    /** Must the person say why? */
    public static function asks(Business $business, string $day): bool
    {
        return (int) DailySettings::of($business)['late_ask'] === 1 && self::days($business, $day) > 0;
    }

    /** What a row keeps about it. @return array{late_days: int, late_reason: ?string} @throws DailyException late_reason */
    public static function mark(Business $business, string $day, ?string $reason): array
    {
        $days = self::days($business, $day);
        $reason = trim((string) $reason);

        if ($days > 0 && mb_strlen($reason) < (int) DailySettings::get('reason_min') && self::asks($business, $day)) {
            throw new DailyException('late_reason', ['days' => Display::number($days)], 'late_reason');
        }

        return ['late_days' => min(32000, $days), 'late_reason' => $days > 0 && $reason !== '' ? mb_substr($reason, 0, (int) DailySettings::get('note')) : null];
    }

    /**
     * One line in the audit log, event transport.collection.<what>.backdated:
     * the day it is for and the moment it was written.
     *
     * @param  string  $what  daily_deposit, day, daily_waiver, daily_write_off, daily_due
     * @param  string  $did  written, stood, changed, again, reversed
     */
    public static function log(Business $business, Model $subject, string $what, string $did, string $day, ?string $reason): void
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $days = self::between($day, $now);

        if ($days < 1) {
            return;
        }

        Audit::record('transport.collection.'.$what.'.backdated', $subject,
            summary: __('daily_backdated.audit', ['what' => __('daily_backdated.did.'.$did, [], 'bn'), 'day' => CarbonImmutable::parse($day)->format('d-m-Y'), 'days' => (string) $days], 'bn'),
            meta: array_filter(['did' => $did, 'day' => $day, 'written_at' => $now->format('Y-m-d H:i:s'), 'days' => $days, 'reason' => $reason], fn ($v) => $v !== null && $v !== ''), business: $business);
    }

    /** "পেছনের তারিখের এন্ট্রি, ২ দিন পরে লেখা". */
    public static function words(int $days, ?string $locale = null): string
    {
        return __('daily_backdated.mark', ['days' => $locale === null ? Display::number($days) : (string) $days], $locale);
    }
}
