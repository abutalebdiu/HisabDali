<?php

namespace App\Modules\Ai\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Models\AiLimitOverride;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\AiCredits\Support\AiCreditWallet;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M36.07 AI usage metering and monthly limits (THE AI CONTRACT). Added by hand.
 *
 * The limit is a number of AI REQUESTS per business per calendar month in
 * Asia/Dhaka, as the SRS defines it (BR-M36.07-02): the business's active
 * override (ai_limit_overrides), else the platform default
 * ai.default_monthly_requests. Only a call that returned an answer counts:
 * the gateway reserves one request before the call and gives it back on a
 * failure (BR-M36.07-01). Per user: ai.max_requests_per_user_day and
 * ai.max_requests_per_user_minute (cache counters, BR-M36.07-05). Platform:
 * ai.platform_monthly_budget_usd (sum of the month's cost_usd).
 *
 * Batch 11 (M32.07): the monthly limit is the FREE part. When it is used up a
 * draft is paid with the AI credit the business bought (AiCreditWallet); only
 * without enough credit is the call refused. A draft paid with credit is
 * counted in credit_requests, never in requests, and a failed one gives its
 * credit back.
 *
 *  - remaining($b):  free requests left this month (never below 0);
 *  - canUse($b, $f): switches on, module on, free requests or credit left,
 *    budget not used up;
 *  - monthTotals($b, 'YYYY-MM'): used, limit, remaining, failed, blocked,
 *    tokens, cost, resets_on, state (ok | warned | reached), percent, and
 *    credit_drafts (drafts of the month paid with credit).
 *
 * The gateway uses reserve(), settle(), blocked() and the user counters.
 * Warnings at ai.warn_percent and at 100% go once per business-month: an
 * in-app notice through Notify (M22.02, type ai.limit_warning) to the
 * members who may see the usage, and the audit event
 * ai.assistant.limit.reached at 100%.
 */
final class AiUsage
{
    /** @var array<string, string> business id => the credit entry that paid the call running now (one call at a time in a request) */
    private static array $paidWith = [];

    // ---------------------------------------------------------------- contract

    public static function remaining(Business $b): int
    {
        $month = AiSettings::month();

        return max(0, self::limitFor($b, $month) - self::used($b, $month));
    }

    public static function canUse(Business $b, string $feature): bool
    {
        return AiSettings::enabled()
            && AiSettings::featureEnabled($feature)
            && self::moduleOn($b)
            && (self::remaining($b) > 0 || AiCreditWallet::canPay($b, $feature))
            && self::budgetState() !== 'reached';
    }

    /**
     * Totals of one business-month ('YYYY-MM' or a date in it; now when null).
     *
     * @return array{month: string, used: int, limit: int, remaining: int, credit_drafts: int, failed: int, blocked: int,
     *               input_tokens: int, output_tokens: int, cost_usd: float, cost_paisa: int,
     *               resets_on: string, state: string, percent: int, low: bool}
     */
    public static function monthTotals(Business $b, ?string $month = null): array
    {
        $month = self::monthStart($month);
        $row = self::row($b, $month);
        $limit = self::limitFor($b, $month);
        $used = (int) ($row->requests ?? 0);
        $remaining = max(0, $limit - $used);

        return [
            'month' => substr($month, 0, 7),
            'used' => $used,
            'limit' => $limit,
            'remaining' => $remaining,
            'credit_drafts' => (int) ($row->credit_requests ?? 0),
            'failed' => (int) ($row->requests_failed ?? 0),
            'blocked' => (int) ($row->requests_blocked ?? 0),
            'input_tokens' => (int) ($row->input_tokens ?? 0),
            'output_tokens' => (int) ($row->output_tokens ?? 0),
            'cost_usd' => (float) ($row->cost_usd ?? 0),
            'cost_paisa' => (int) ($row->cost_paisa ?? 0),
            'resets_on' => CarbonImmutable::parse($month)->addMonthNoOverflow()->toDateString(),
            'state' => self::state($used, $limit),
            'percent' => $limit > 0 ? (int) min(100, floor($used * 100 / $limit)) : 100,
            'low' => $remaining <= (int) ceil($limit * (int) AiSettings::get('low_percent') / 100),
        ];
    }

    // ---------------------------------------------------------------- limits

    /** Effective limit L of a business in a month (BR-M36.07-02): the free drafts. Bought credit is not part of it (M32.07). */
    public static function limitFor(Business $b, ?string $month = null): int
    {
        $month = self::monthStart($month);

        try {
            $override = AiLimitOverride::query()->where('business_id', $b->getKey())->covering($month)->latest('created_at')->first();
        } catch (Throwable) {
            $override = null;
        }

        return $override !== null ? (int) $override->monthly_requests : (int) AiSettings::get('default_monthly_requests');
    }

    /** ok | warned | reached (status flow of M36.07, worked out, not stored). */
    public static function state(int $used, int $limit): string
    {
        if ($used >= $limit) {
            return 'reached';
        }

        return $used >= (int) ceil($limit * (int) AiSettings::get('warn_percent') / 100) ? 'warned' : 'ok';
    }

    public static function row(Business $b, ?string $month = null): ?AiUsageMonth
    {
        try {
            return AiUsageMonth::query()->where('business_id', $b->getKey())->whereDate('month', self::monthStart($month))->first();
        } catch (Throwable) {
            return null;
        }
    }

    public static function used(Business $b, ?string $month = null): int
    {
        return (int) (self::row($b, $month)->requests ?? 0);
    }

    public static function moduleOn(Business $b): bool
    {
        try {
            return ModuleSwitch::on($b, (string) AiSettings::get('module_key'));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Reserve one request of the month (FR-M36.07-02): the conditional UPDATE
     * serializes on the row, so the month never goes over the limit. When
     * the free part is used up, the draft of this feature is paid with
     * credit (M32.07); settle() gives it back when the call fails.
     *
     * @return array{ok: bool, used: int, limit: int, credit: bool}
     */
    public static function reserve(Business $b, string $month, ?string $feature = null, ?User $u = null): array
    {
        unset(self::$paidWith[(string) $b->getKey()]);
        $limit = self::limitFor($b, $month);
        $now = now();

        DB::table('ai_usage_monthly')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'month' => $month,
            'limit_requests' => $limit, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $query = DB::table('ai_usage_monthly')->where('business_id', $b->getKey())->whereDate('month', $month);

        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne(
                'UPDATE ai_usage_monthly SET requests = requests + 1, limit_requests = ?, updated_at = ? WHERE business_id = ? AND month = ? AND requests < ? RETURNING requests',
                [$limit, $now, $b->getKey(), $month, $limit]
            );
            $used = $row !== null ? (int) $row->requests : null;
        } else {
            $done = (clone $query)->where('requests', '<', $limit)->update(['requests' => DB::raw('requests + 1'), 'limit_requests' => $limit, 'updated_at' => $now]);
            $used = $done === 1 ? (int) (clone $query)->value('requests') : null;
        }

        if ($used === null) {
            $entry = AiCreditWallet::spend($b, $feature, $u !== null ? (string) $u->getKey() : null);

            if ($entry !== null) {
                (clone $query)->update(['credit_requests' => DB::raw('credit_requests + 1'), 'updated_at' => $now]);
                self::$paidWith[(string) $b->getKey()] = (string) $entry->getKey();
            }

            return ['ok' => $entry !== null, 'used' => (int) (clone $query)->value('requests'), 'limit' => $limit, 'credit' => $entry !== null];
        }

        self::warn($b, $month, $used, $limit);

        return ['ok' => true, 'used' => $used, 'limit' => $limit, 'credit' => false];
    }

    /** After the call: add tokens and cost; on failure give the request back (BR-M36.07-01). */
    public static function settle(Business $b, string $month, bool $success, int $inputTokens, int $outputTokens, ?float $costUsd, int $costPaisa): void
    {
        $changes = [
            'input_tokens' => DB::raw('input_tokens + '.max(0, $inputTokens)),
            'output_tokens' => DB::raw('output_tokens + '.max(0, $outputTokens)),
            'cost_usd' => DB::raw('cost_usd + '.number_format(max(0.0, (float) $costUsd), 6, '.', '')),
            'cost_paisa' => DB::raw('cost_paisa + '.max(0, $costPaisa)),
            'updated_at' => now(),
        ];

        if (! $success) {
            // Give back what reserve() took: the credit of this call, or one free request.
            $entryId = self::$paidWith[(string) $b->getKey()] ?? null;
            unset(self::$paidWith[(string) $b->getKey()]);

            if ($entryId === null) {
                $changes['requests'] = DB::raw('GREATEST(requests - 1, 0)');
            } elseif (AiCreditWallet::giveBack($entryId)) {
                $changes['credit_requests'] = DB::raw('GREATEST(credit_requests - 1, 0)');
            }

            $changes['requests_failed'] = DB::raw('requests_failed + 1');
        }

        DB::table('ai_usage_monthly')->where('business_id', $b->getKey())->whereDate('month', $month)->update($changes);
        Cache::forget(self::budgetCacheKey($month));
    }

    /** A call refused by a limit: requests_blocked + 1 (the row is made if it is the month's first). */
    public static function blocked(Business $b, string $month): void
    {
        $now = now();
        DB::table('ai_usage_monthly')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'month' => $month,
            'limit_requests' => self::limitFor($b, $month), 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ai_usage_monthly')->where('business_id', $b->getKey())->whereDate('month', $month)
            ->update(['requests_blocked' => DB::raw('requests_blocked + 1'), 'updated_at' => $now]);
    }

    // ---------------------------------------------------------------- per user

    /** Count one call in the user's minute; false when the minute limit is passed (no row, no count). */
    public static function hitMinute(User $u): bool
    {
        $key = 'ai:u:'.$u->getKey().':m:'.AiSettings::now()->format('YmdHi');
        Cache::add($key, 0, 120);
        $n = (int) Cache::increment($key);

        return $n <= (int) AiSettings::get('max_requests_per_user_minute');
    }

    /** Count one call in the user's day; false when the day limit is passed (the count is taken back). */
    public static function hitDay(User $u): bool
    {
        $key = self::dayKey($u);
        if (! Cache::has($key)) {
            Cache::put($key, self::dayFromLog($u), 26 * 3600);
        }
        $n = (int) Cache::increment($key);

        if ($n > (int) AiSettings::get('max_requests_per_user_day')) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    /** A refunded failure does not use up the day (BR-M36.07-01). */
    public static function releaseDay(User $u): void
    {
        if (Cache::has(self::dayKey($u))) {
            Cache::decrement(self::dayKey($u));
        }
    }

    /** The user's calls today that counted (for the panel "my today"). */
    public static function today(User $u): int
    {
        return (int) (Cache::get(self::dayKey($u)) ?? self::dayFromLog($u));
    }

    /** Seconds left in the current minute (Retry-After of user_minute). */
    public static function secondsLeftInMinute(): int
    {
        return max(1, 60 - (int) AiSettings::now()->format('s'));
    }

    // ---------------------------------------------------------------- platform

    /** Month-to-date platform cost in USD (cached 60 seconds, cleared at each settlement). */
    public static function platformCost(?string $month = null): float
    {
        $month = self::monthStart($month);

        return (float) Cache::remember(self::budgetCacheKey($month), 60, function () use ($month) {
            try {
                // With what HisabDali paid for people without a business (batch 48).
                return (float) DB::table('ai_usage_monthly')->whereDate('month', $month)->sum('cost_usd') + (float) AiPersonUsage::month($month)->cost_usd;
            } catch (Throwable) {
                return 0.0;
            }
        });
    }

    /** @internal for the gateway, after a call without a business */
    public static function forgetPlatformCost(string $month): void
    {
        Cache::forget(self::budgetCacheKey($month));
    }

    /** unset | ok | warned | reached for this month's platform budget (FR-M36.07-10). */
    public static function budgetState(?string $month = null): string
    {
        $budget = AiSettings::budget();
        if ($budget === null) {
            return 'unset';
        }

        $spent = self::platformCost($month);
        if ($spent >= $budget) {
            return 'reached';
        }

        return $spent >= $budget * (int) AiSettings::get('budget_warn_percent') / 100 ? 'warned' : 'ok';
    }

    /** Raise the platform budget warnings once a month (audit events; NTF-37 has no admin inbox yet). */
    public static function checkBudget(?string $month = null): void
    {
        $month = self::monthStart($month);
        $state = self::budgetState($month);

        if (! in_array($state, ['warned', 'reached'], true)) {
            return;
        }

        $event = $state === 'reached' ? 'ai.assistant.budget.reached' : 'ai.assistant.budget.warned';
        if (Cache::add('ai:budget:'.$event.':'.$month, true, 40 * 86400)) {
            Audit::record($event, null, summary: __('ai_usage.budget_'.($state === 'reached' ? 'reached' : 'warning'), [
                'percent' => Display::number((string) (int) AiSettings::get('budget_warn_percent')),
                'spent' => Display::number(number_format(self::platformCost($month), 2, '.', '')),
                'budget' => Display::number(number_format((float) AiSettings::budget(), 2, '.', '')),
            ]), meta: ['month' => substr($month, 0, 7)], business: false, actorType: 'system');
        }
    }

    /**
     * Calls per member of the business this month, counts only (FR-M36.07-14).
     *
     * @return list<array{user_id: string, name: string, calls: int}>
     */
    public static function members(Business $b, ?string $month = null): array
    {
        $month = self::monthStart($month);

        try {
            $rows = AiCall::query()->where('business_id', $b->getKey())->whereDate('month', $month)
                ->where('status', AiCall::OK)->whereNotNull('user_id')
                ->selectRaw('user_id, count(*) as n')->groupBy('user_id')->orderByDesc('n')->get();
        } catch (Throwable) {
            return [];
        }

        $names = User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'user_id' => (string) $r->user_id,
            'name' => (string) ($names[(string) $r->user_id] ?? '—'),
            'calls' => (int) $r->n,
        ])->values()->all();
    }

    /** First day of a month as Y-m-d, from 'YYYY-MM', a date, or now (Asia/Dhaka). */
    public static function monthStart(?string $month = null): string
    {
        if ($month === null || $month === '') {
            return AiSettings::month();
        }

        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month .= '-01';
        }

        return CarbonImmutable::parse($month)->startOfMonth()->toDateString();
    }

    // ---------------------------------------------------------------- private

    private static function warn(Business $b, string $month, int $used, int $limit): void
    {
        $percent = (int) AiSettings::get('warn_percent');
        $levels = [];

        if ($used >= (int) ceil($limit * $percent / 100)) {
            $levels['warned_80_at'] = $percent;
        }
        if ($used >= $limit) {
            $levels['warned_100_at'] = 100;
        }

        foreach ($levels as $column => $level) {
            $first = DB::table('ai_usage_monthly')->where('business_id', $b->getKey())->whereDate('month', $month)
                ->whereNull($column)->update([$column => now()]);

            if ($first !== 1) {
                continue;
            }

            $data = [
                'percent' => Display::number((string) $level),
                'used' => Display::number((string) $used),
                'limit' => Display::number((string) $limit),
                'date' => Display::date(CarbonImmutable::parse($month)->addMonthNoOverflow()),
            ];

            if ($level === 100) {
                Audit::record('ai.assistant.limit.reached', null, summary: __('ai_usage.limit_reached_audit', $data),
                    meta: ['month' => substr($month, 0, 7), 'limit' => $limit], business: $b, actorType: 'system');
            }

            self::notify($b, $month, $level, $data);
        }
    }

    private static function notify(Business $b, string $month, int $level, array $data): void
    {
        if (! class_exists(Notify::class)) {
            return;
        }

        try {
            Notify::send($b, null, 'ai.limit_warning', [
                'title' => __('ai_usage.title'),
                'body' => __('ai_usage.warning', $data),
                '_dedupe' => substr($month, 0, 7).'-'.$level,
            ], route('panel.ai_usage.show', absolute: false));
        } catch (Throwable) {
            // A notice that cannot be written never stops an AI call.
        }
    }

    private static function dayKey(User $u): string
    {
        return 'ai:u:'.$u->getKey().':d:'.AiSettings::now()->format('Ymd');
    }

    /** The day count from the log when the cache has none (step 9 of M36.07). */
    private static function dayFromLog(User $u): int
    {
        try {
            $start = AiSettings::now()->startOfDay()->utc();

            return AiCall::query()->where('user_id', $u->getKey())->where('created_at', '>=', $start)
                ->where('status', AiCall::OK)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private static function budgetCacheKey(string $month): string
    {
        return 'ai:platform_cost:'.$month;
    }
}
