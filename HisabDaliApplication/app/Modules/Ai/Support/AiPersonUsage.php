<?php

namespace App\Modules\Ai\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M36.07, M80.17 AI calls that HisabDali pays for a person without a
 * business: the only writer of ai_person_usage. The caller of the gateway
 * says the two limits (how many this person has in a month, how many
 * everybody together has in a day); 0 or nothing is no call at all. A failed
 * call is given back. Added by hand (batch 48).
 */
final class AiPersonUsage
{
    /** The row that counted the call running now (one call at a time in a request). */
    private static ?string $counted = null;

    /** @return string|null why not (an error of AiGateway), or null when one call was counted */
    public static function reserve(User $u, int $perMonth, int $allDay): ?string
    {
        self::$counted = null;

        if ($perMonth < 1 || $allDay < 1) {
            return 'person_off';
        }

        return DB::transaction(function () use ($u, $perMonth, $allDay) {
            // The day is counted over everybody, so one at a time; it is held only for these few lines.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('ai.person_usage'))");

            if (self::used($u) >= $perMonth) {
                return 'person_month';
            }

            if ((int) DB::table('ai_person_usage')->where('day', self::day())->sum('requests') >= $allDay) {
                return 'platform_day';
            }

            self::$counted = self::add($u, ['requests' => DB::raw('requests + 1')]);

            return null;
        });
    }

    /** After the call: tokens and cost, and on a failure the request back. */
    public static function settle(bool $success, int $inputTokens, int $outputTokens, ?float $costUsd, int $costPaisa): void
    {
        if (self::$counted === null) {
            return;
        }

        DB::table('ai_person_usage')->where('id', self::$counted)->update([
            'input_tokens' => DB::raw('input_tokens + '.max(0, $inputTokens)),
            'output_tokens' => DB::raw('output_tokens + '.max(0, $outputTokens)),
            'cost_usd' => DB::raw('cost_usd + '.number_format(max(0.0, (float) $costUsd), 6, '.', '')),
            'cost_paisa' => DB::raw('cost_paisa + '.max(0, $costPaisa)),
            'updated_at' => now(),
        ] + ($success ? [] : ['requests' => DB::raw('GREATEST(requests - 1, 0)'), 'requests_failed' => DB::raw('requests_failed + 1')]));

        if (! $success) {
            self::$counted = null;
        }
    }

    public static function blocked(User $u): void
    {
        self::add($u, ['requests_blocked' => DB::raw('requests_blocked + 1')]);
    }

    /** Calls of this person in this month that counted. */
    public static function used(User $u): int
    {
        return (int) DB::table('ai_person_usage')->where('user_id', $u->getKey())->where('day', '>=', AiSettings::month())->sum('requests');
    }

    /** Everything of one month ('Y-m-01'), for the admin's usage page and the budget. */
    public static function month(string $month): object
    {
        $from = CarbonImmutable::parse($month)->startOfMonth();

        return DB::table('ai_person_usage')->where('day', '>=', $from->toDateString())->where('day', '<', $from->addMonthNoOverflow()->toDateString())
            ->selectRaw('coalesce(sum(requests), 0) as requests, coalesce(sum(requests_failed), 0) as requests_failed, coalesce(sum(requests_blocked), 0) as requests_blocked')
            ->selectRaw('coalesce(sum(input_tokens), 0) as input_tokens, coalesce(sum(output_tokens), 0) as output_tokens, coalesce(sum(cost_usd), 0) as cost_usd')->first();
    }

    private static function day(): string
    {
        return AiSettings::now()->toDateString();
    }

    /** @param array<string, mixed> $change @return string the row of this person and today */
    private static function add(User $u, array $change): string
    {
        DB::table('ai_person_usage')->insertOrIgnore(['id' => (string) Str::uuid7(), 'user_id' => $u->getKey(), 'day' => self::day(), 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('ai_person_usage')->where('user_id', $u->getKey())->where('day', self::day());
        $row->update($change + ['updated_at' => now()]);

        return (string) $row->value('id');
    }
}
