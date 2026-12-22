<?php

namespace App\Modules\AiCredits\Support;

use App\Models\Business;
use App\Modules\Ai\Models\AiCall;
use App\Modules\AiCredits\Models\AiCreditEntry;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M32.07 How a business uses AI: drafts and credits per day for the owner's
 * page, and the real cost of a draft for the admin's prices. Added by hand.
 */
final class AiCreditUse
{
    /**
     * The last days, newest first, days without any draft included.
     *
     * @return list<array{day: string, drafts: int, credits: int}>
     */
    public static function days(Business $business, ?int $days = null, ?CarbonImmutable $now = null): array
    {
        $days ??= (int) AiCreditSettings::get('use_days');
        $today = ($now ?? CarbonImmutable::now())->setTimezone('Asia/Dhaka')->startOfDay();
        $from = $today->subDays($days - 1)->utc();

        $drafts = AiCall::query()->where('business_id', $business->getKey())->where('status', AiCall::OK)
            ->where('created_at', '>=', $from)->pluck('created_at')->all();
        $credits = AiCreditEntry::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('reason', [AiCreditEntry::USE, AiCreditEntry::GIVE_BACK])->where('created_at', '>=', $from)
            ->get(['created_at', 'change'])->map(fn (AiCreditEntry $e) => [$e->created_at, -(int) $e->change])->all();

        return self::fill($today, $days, $drafts, $credits);
    }

    /**
     * Put times on their Dhaka days. Plain sums, no database.
     *
     * @param  list<DateTimeInterface>  $drafts
     * @param  list<array{0: DateTimeInterface, 1: int}>  $credits
     * @return list<array{day: string, drafts: int, credits: int}>
     */
    public static function fill(DateTimeInterface $today, int $days, array $drafts, array $credits): array
    {
        $zone = new \DateTimeZone('Asia/Dhaka');
        $first = \DateTimeImmutable::createFromFormat('!Y-m-d', $today->format('Y-m-d'), $zone);
        $out = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $first->modify("-{$i} days")->format('Y-m-d');
            $out[$day] = ['day' => $day, 'drafts' => 0, 'credits' => 0];
        }

        $dayOf = fn (DateTimeInterface $at) => \DateTimeImmutable::createFromInterface($at)->setTimezone($zone)->format('Y-m-d');

        foreach ($drafts as $at) {
            if (isset($out[$dayOf($at)])) {
                $out[$dayOf($at)]['drafts']++;
            }
        }
        foreach ($credits as [$at, $n]) {
            if (isset($out[$dayOf($at)])) {
                $out[$dayOf($at)]['credits'] += $n;
            }
        }

        // A credit given back after midnight never shows a day below 0.
        return array_values(array_map(fn (array $d) => ['credits' => max(0, $d['credits'])] + $d, $out));
    }

    /**
     * Sum of a run of days: weeks(days) gives the last 7 and the 7 before.
     *
     * @param  list<array{day: string, drafts: int, credits: int}>  $days
     * @return array{drafts: int, credits: int}
     */
    public static function sum(array $days, int $offset, int $length): array
    {
        $part = array_slice($days, $offset, $length);

        return ['drafts' => array_sum(array_column($part, 'drafts')), 'credits' => array_sum(array_column($part, 'credits'))];
    }

    /** Average cost of one draft to HisabDali in paisa over the last months, or null when nothing was measured (no draft, or the fake AI). */
    public static function averageCostPaisa(): ?float
    {
        $from = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->subMonths(max(0, (int) AiCreditSettings::get('cost_months') - 1))->toDateString();

        try {
            $row = DB::table('ai_usage_monthly')->where('month', '>=', $from)
                ->selectRaw('coalesce(sum(cost_paisa), 0) as cost, coalesce(sum(requests + credit_requests), 0) as drafts')->first();
        } catch (Throwable) {
            return null;
        }

        return $row !== null && (int) $row->drafts > 0 && (int) $row->cost > 0 ? (int) $row->cost / (int) $row->drafts : null;
    }
}
