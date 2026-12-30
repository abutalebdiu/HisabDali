<?php

namespace App\Modules\AiDrafts\Support;

use App\Modules\AiDrafts\Models\AiDraft;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M36.08 BR-M36.08-01 measures, the same for the dashboard and the nightly
 * job (FR-M36.08-04). Added by hand. Counts are over ai_drafts created in
 * the period, leaving out drafts closed with consent_withdrawn or
 * module_off (they say nothing about quality). Symbols as in the SRS:
 *
 *   U confirmed (unchanged) · E changed · X discarded (empty, user or
 *   superseded reason); X_cm changed_mind; X_w = X − X_cm · A timeout, or
 *   drafted and older than draft_ttl_hours · P drafted and younger · F failed
 *   C = U+E+X+A+P+F · D = U+E+X
 *
 * Rates are percentages rounded half-up to 2 decimals; a zero denominator
 * gives null ("—"). Cost is shown in paisa from the drafts (the gateway's
 * cost at the dollar rate) and in USD from ai_calls.cost_usd when present.
 */
final class QualityMeasures
{
    public const EXCLUDED_REASONS = ['consent_withdrawn', 'module_off'];

    /**
     * @param  array{kind?: ?string, mode?: ?string, not_mode?: ?string, prompt_version?: ?string}  $filters
     */
    public static function compute(CarbonImmutable $from, CarbonImmutable $to, array $filters = [], ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rows = self::rows($from, $to, $filters);

        $m = self::measure($rows, $now);
        $m['period'] = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        $m['by_kind'] = [];
        foreach (DraftKinds::all() as $kind) {
            $part = array_values(array_filter($rows, fn ($r) => $r['draft_kind'] === $kind));
            if ($part !== []) {
                $m['by_kind'][$kind] = self::measure($part, $now, false);
            }
        }
        // M36.03: photos are read by another prompt and are harder, so they are counted apart from words.
        $m['by_mode'] = [];
        foreach (AiDraft::MODES as $mode) {
            $part = array_values(array_filter($rows, fn ($r) => $r['input_mode'] === $mode));
            if ($part !== []) {
                $m['by_mode'][$mode] = self::measure($part, $now, false);
            }
        }
        $m['by_version'] = [];
        foreach (array_unique(array_filter(array_column($rows, 'prompt_version'))) as $version) {
            $m['by_version'][$version] = self::measure(array_values(array_filter($rows, fn ($r) => $r['prompt_version'] === $version)), $now, false);
        }
        $m['retention'] = self::retention($from, $to);

        return $m;
    }

    /** Figures per week (Monday to Sunday), newest first, for the dashboard's weekly table. */
    public static function weekly(int $weeks, array $filters = [], ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('Asia/Dhaka');
        $start = $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $out = [];

        for ($i = 0; $i < $weeks; $i++) {
            $from = $start->subWeeks($i);
            $to = $from->addDays(6);
            $out[] = ['from' => $from->toDateString(), 'to' => $to->toDateString()] + self::measure(self::rows($from, $to, $filters), $now, false);
        }

        return $out;
    }

    /** @return list<array> the drafts of the period, as plain arrays */
    public static function rows(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): array
    {
        return AiDraft::everywhere()
            // Batch 51: the days are Dhaka's and the columns hold UTC; the database gets a time without its zone.
            ->where('created_at', '>=', $from->startOfDay()->utc())
            ->where('created_at', '<', $to->addDay()->startOfDay()->utc())
            ->where(fn ($q) => $q->whereNull('discard_reason')->orWhereNotIn('discard_reason', self::EXCLUDED_REASONS))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('draft_kind', $k))
            ->when($filters['mode'] ?? null, fn ($q, $mode) => $q->where('input_mode', $mode))
            ->when($filters['not_mode'] ?? null, fn ($q, $mode) => $q->where('input_mode', '!=', $mode))
            ->when($filters['prompt_version'] ?? null, fn ($q, $v) => $q->where('prompt_version', $v))
            ->orderBy('created_at')
            ->get(['id', 'user_id', 'ai_call_id', 'status', 'discard_reason', 'input_mode', 'draft_kind', 'prompt_version', 'latency_ms', 'cost_paisa',
                'draft_fields', 'edited_fields', 'resolved_fields', 'created_at', 'confirmed_at'])
            ->map(fn (AiDraft $d) => [
                'id' => (string) $d->id, 'user_id' => (string) $d->user_id, 'ai_call_id' => $d->ai_call_id, 'status' => $d->status,
                'discard_reason' => $d->discard_reason, 'input_mode' => $d->input_mode, 'draft_kind' => $d->draft_kind, 'prompt_version' => $d->prompt_version,
                'latency_ms' => $d->latency_ms, 'cost_paisa' => (int) $d->cost_paisa,
                'draft_fields' => (array) $d->draft_fields, 'edited_fields' => (array) $d->edited_fields, 'resolved_fields' => (array) $d->resolved_fields,
                'created_at' => CarbonImmutable::parse($d->created_at),
            ])->all();
    }

    /** BR-M36.08-01 over a list of rows. */
    public static function measure(array $rows, CarbonImmutable $now, bool $details = true): array
    {
        $ttl = (int) AiDraftSettings::get('draft_ttl_hours');
        $c = ['U' => 0, 'E' => 0, 'X' => 0, 'X_cm' => 0, 'X_w' => 0, 'A' => 0, 'P' => 0, 'F' => 0, 'Q' => 0];
        $latency = [];
        $costPaisa = 0;
        $fieldN = $fieldE = [];
        $callIds = [];

        foreach ($rows as $r) {
            $costPaisa += $r['cost_paisa'];
            if ($r['ai_call_id']) {
                $callIds[] = (string) $r['ai_call_id'];
            }

            switch ($r['status']) {
                case AiDraft::CONFIRMED:
                case AiDraft::CHANGED:
                    $r['status'] === AiDraft::CONFIRMED ? $c['U']++ : $c['E']++;
                    if ($r['resolved_fields'] !== []) {
                        $c['Q']++;
                    }
                    foreach (array_unique($r['draft_fields']) as $f) {
                        $fieldN[$f] = ($fieldN[$f] ?? 0) + 1;
                        if (in_array($f, $r['edited_fields'], true)) {
                            $fieldE[$f] = ($fieldE[$f] ?? 0) + 1;
                        }
                    }
                    break;
                case AiDraft::DISCARDED:
                    if ($r['discard_reason'] === 'timeout') {
                        $c['A']++;
                    } else {
                        $c['X']++;
                        $r['discard_reason'] === 'changed_mind' ? $c['X_cm']++ : $c['X_w']++;
                    }
                    break;
                case AiDraft::DRAFTED:
                    $r['created_at']->lessThan($now->subHours($ttl)) ? $c['A']++ : $c['P']++;
                    break;
                case AiDraft::FAILED:
                    $c['F']++;
                    break;
            }

            if ($r['status'] !== AiDraft::FAILED && $r['latency_ms'] !== null) {
                $latency[] = (int) $r['latency_ms'];
            }
        }

        $D = $c['U'] + $c['E'] + $c['X'];
        $C = $D + $c['A'] + $c['P'] + $c['F'];
        $confirmed = $c['U'] + $c['E'];
        sort($latency);

        $out = $c + [
            'C' => $C, 'D' => $D,
            'unchanged_rate' => self::rate($c['U'], $D),
            'edited_rate' => self::rate($c['E'], $D),
            'discard_rate' => self::rate($c['X'], $D),
            'wrong_rate' => self::rate($c['E'] + $c['X_w'], $D),
            'abandon_rate' => self::rate($c['A'], $D + $c['A']),
            'question_rate' => self::rate($c['Q'], $confirmed),
            'failure_rate' => self::rate($c['F'], $C),
            'cost_paisa' => $costPaisa,
            'cost_per_confirmed_paisa' => $confirmed > 0 ? intdiv($costPaisa + intdiv($confirmed, 2), $confirmed) : null,
            'latency_p50' => self::percentile($latency, 50),
            'latency_p90' => self::percentile($latency, 90),
            'latency_n' => count($latency),
        ];

        if ($details) {
            $fields = [];
            foreach ($fieldN as $f => $n) {
                $fields[$f] = ['n' => $n, 'edited' => $fieldE[$f] ?? 0, 'rate' => self::rate($fieldE[$f] ?? 0, $n)];
            }
            ksort($fields);
            $out['fields'] = $fields;
            $usd = self::usd($callIds);
            $out['cost_usd'] = $usd;
            $out['cost_per_confirmed_usd'] = $usd !== null && $confirmed > 0 ? round($usd / $confirmed, 6) : null;
        }

        return $out;
    }

    /**
     * AI-user retention: of the users with a confirmed draft in month M, the share with one in M + 1.
     *
     * @return list<array{month: string, users: int, kept: int, rate: ?string}>
     */
    public static function retention(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        $month = $from->startOfMonth();

        while ($month->lessThanOrEqualTo($to) && count($out) < 12) {
            $next = $month->addMonthNoOverflow();
            $users = self::confirmedUsers($month, $next);
            $later = self::confirmedUsers($next, $next->addMonthNoOverflow());
            $kept = count(array_intersect($users, $later));
            $out[] = ['month' => $month->format('Y-m'), 'users' => count($users), 'kept' => $kept, 'rate' => self::rate($kept, count($users))];
            $month = $next;
        }

        return $out;
    }

    public static function rate(int $part, int $whole): ?string
    {
        if ($whole <= 0) {
            return null;
        }

        // Half-up to 2 decimals on whole numbers: part × 10000 ÷ whole.
        $basis = intdiv($part * 10000 * 2 + $whole, 2 * $whole);

        return intdiv($basis, 100).'.'.str_pad((string) ($basis % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Nearest-rank percentile. */
    public static function percentile(array $sorted, int $p): ?int
    {
        $n = count($sorted);
        if ($n === 0) {
            return null;
        }

        return $sorted[max(0, (int) ceil($p / 100 * $n) - 1)];
    }

    /** @return list<string> */
    private static function confirmedUsers(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return AiDraft::everywhere()->whereIn('status', [AiDraft::CONFIRMED, AiDraft::CHANGED])
            ->where('confirmed_at', '>=', $from->utc())->where('confirmed_at', '<', $to->utc())
            ->whereNotNull('user_id')->distinct()->pluck('user_id')->map(fn ($id) => (string) $id)->all();
    }

    private static function usd(array $callIds): ?float
    {
        if ($callIds === []) {
            return null;
        }

        try {
            $sum = 0.0;
            $any = false;
            foreach (array_chunk($callIds, 1000) as $chunk) {
                $value = DB::table('ai_calls')->whereIn('id', $chunk)->whereNotNull('cost_usd')->sum('cost_usd');
                $any = $any || DB::table('ai_calls')->whereIn('id', $chunk)->whereNotNull('cost_usd')->exists();
                $sum += (float) $value;
            }

            return $any ? round($sum, 6) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
