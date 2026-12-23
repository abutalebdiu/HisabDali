<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Modules\StaffLeaving\Models\StaffLeaving;

/**
 * M79.11 How many days of notice, and how many days of pay for each year of
 * service, by why a job ends. The figures are config
 * hisabdali.staff_leaving.rules (read of the law, with the section; looked
 * at by no lawyer), and what the business wrote instead. null = the figure
 * is not known: nothing is proposed. Writes nothing. Added by hand (batch 26).
 */
final class LeavingRules
{
    public const WHO = ['permanent_monthly', 'permanent_other', 'temporary_monthly', 'temporary_other'];

    /** @return array<string, array<string, mixed>> why => section, notice_from, notice, years, permanent_only, gratuity */
    public static function law(): array
    {
        return array_intersect_key((array) config('hisabdali.staff_leaving.rules'), array_flip(StaffLeaving::WHYS));
    }

    /** With the business's own days over the law's. @return array{section: string, notice_from: ?string, notice: array<string, int>, years: array<int, ?int>, permanent_only: bool, gratuity: bool, own: bool} */
    public static function for(Business $business, string $why): array
    {
        $law = self::law()[$why];
        $own = (array) (LeavingSettings::of($business)['own_days'][$why] ?? []);

        return ['notice' => array_replace((array) $law['notice'], (array) ($own['notice'] ?? [])), 'years' => array_replace((array) $law['years'], (array) ($own['years'] ?? [])), 'own' => $own !== []] + $law;
    }

    /** Days of notice for this kind of job, or null when the law we read says nothing. @param array<string, mixed> $rule */
    public static function noticeDays(array $rule, string $jobKind, bool $monthly): ?int
    {
        return $rule['notice'][$jobKind.($monthly ? '_monthly' : '_other')] ?? null;
    }

    /** Days of pay for each full year; 0 = nothing for this kind, null = not known. @param array<string, mixed> $rule */
    public static function daysPerYear(array $rule, string $jobKind, int $years): ?int
    {
        if ($rule['years'] === [] || ($rule['permanent_only'] && $jobKind !== 'permanent')) {
            return 0;
        }

        $days = null;
        ksort($rule['years']);

        foreach ($rule['years'] as $from => $value) {
            $years >= $from && $days = $value;
        }

        return $days === null ? null : (int) $days;
    }

    /** Only what is not the same as the law. @param array<string, array<string, array<int|string, ?int>>> $typed why => notice|years => key => days @return array<string, mixed> */
    public static function different(array $typed): array
    {
        $out = [];

        foreach (self::law() as $why => $law) {
            foreach (['notice', 'years'] as $part) {
                foreach ((array) $law[$part] as $key => $days) {
                    $new = $typed[$why][$part][$key] ?? null;
                    $new !== null && $new !== $days && $out[$why][$part][$key] = $new;
                }
            }
        }

        return $out;
    }
}
