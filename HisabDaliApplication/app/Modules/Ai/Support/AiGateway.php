<?php

namespace App\Modules\Ai\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Models\AiPrompt;
use App\Modules\Parties\Models\Party;
use App\Modules\Privacy\Support\Consents;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * M36.01 The AI gateway: the only path from the platform to an AI model
 * (THE AI CONTRACT; FR-M36.01-01). Server-internal; no public endpoint.
 * Added by hand.
 *
 *     $r = AiGateway::complete($business, $user, 'entry_draft', 'entry_draft',
 *         ['text' => 'করিমকে ৫ মণ ধান বেচলাম ১২০০ করে', 'allowed_kinds' => ['sale', 'expense'], 'kind_hint' => null],
 *         ['json' => true, 'permission' => 'ai.assistant.entry.create', 'client_request_id' => $uuid]);
 *     if (! $r->ok) { show $r->message (code $r->error, $r->limited) }
 *
 * $vars: prompt variables; the user's words are $vars['text'] (or the name in
 * $opts['input']). Every string variable is normalized and masked.
 * $opts:
 *  - json (bool): the answer must be one JSON object (code fences allowed);
 *  - required_keys (list): keys the JSON object must have (invalid_output otherwise);
 *  - input (string): the variable holding the user's words (default 'text');
 *  - permission (string): the feature's business permission the user must hold (check 3);
 *  - client_request_id (uuid): a repeat within ai.replay_hours returns the stored result (FR-M36.01-03);
 *  - names (list): more names to mask, strings or ['name', 'id', 'kind'];
 *    the business's parties, members and the user are always added;
 *  - pictures (list, batch 11, M36.03): ['mime', 'bytes'] of each picture. A
 *    picture cannot be masked, so the caller must have told the user; it is
 *    never logged. The answer is what stands on the user's own paper: the
 *    caller gets it as it is, the log keeps it masked (names too);
 *  - timeout (int): seconds for a call with pictures.
 *
 * Order (BR-M36.01-01): 1 switches (paused) · 2 module ai.assistant on
 * (module_disabled; home_off when the owner of a personal or family book has not said yes) · 3 member and permission (forbidden) · 4 ai_processing
 * consent (consent_required) · 5 input size (input_empty, input_too_long) and
 * pictures (pictures_off, pictures_invalid) — no row, nothing counted · 6 replay · 7 user minute (no row) and day limits
 * · 8 platform budget · 9 business month (reserve one request) · 10 active
 * prompt, approved provider, circuit · 11 mask · 12 call · 13 validate,
 * scan the answer for unmasked numbers (masking anomaly) · 14 cost, settle
 * (a failure gives the request back), one ai_calls row, audit.
 *
 * Without a business (batch 48, M80.17) HisabDali pays: completeForPerson().
 * Checks 2, 2b and the permission fall away, a person must be named, and in
 * place of 9 the person's month and everybody's day are counted
 * (AiPersonUsage); all the rest is the same.
 *
 * Never throws for provider errors: returns ok = false with an error code.
 *
 * Stand-ins (batch report): speech-to-text, the read-only lookup tools and
 * the spoken number and date readers are not part of the gateway yet (the
 * caller, M36.02, reads numbers and dates); one provider at a time (no
 * fallback adapter); no canary prompts.
 */
final class AiGateway
{
    /** Error codes of AiResult::$error, with whether a limit refused the call. */
    public const ERRORS = [
        'paused' => false, 'module_disabled' => false, 'home_off' => false, 'forbidden' => false, 'consent_required' => false,
        'input_empty' => false, 'input_too_long' => false, 'pictures_off' => false, 'pictures_invalid' => false,
        'user_minute_limit' => true, 'user_day_limit' => true, 'platform_budget' => true, 'business_limit' => true,
        'person_off' => false, 'person_month' => true, 'platform_day' => true,
        'provider_down' => false, 'timeout' => false, 'provider_error' => false, 'invalid_output' => false, 'masking_failed' => false,
    ];

    /** Provider adapter keys and classes (FR-M36.01-10: vendor-neutral keys). */
    public const PROVIDERS = ['fake' => FakeProvider::class, 'http' => HttpProvider::class];

    /** Use this provider instead of the configured one (tests). */
    private static ?AiProvider $override = null;

    public static function complete(Business $b, ?User $u, string $feature, string $promptKey, array $vars, array $opts = []): AiResult
    {
        return self::run($b, $u, $feature, $promptKey, $vars, $opts);
    }

    /**
     * A call that HisabDali pays, for a person without a business (M80.17).
     *
     * @param  array{0: int, 1: int}  $limits  how many this person has in a month, and everybody together in a day; 0 = none
     */
    public static function completeForPerson(User $u, array $limits, string $feature, string $promptKey, array $vars, array $opts = []): AiResult
    {
        return self::run(null, $u, $feature, $promptKey, $vars, $opts, $limits);
    }

    /** @param array{0: int, 1: int} $limits of a person; only without a business */
    private static function run(?Business $b, ?User $u, string $feature, string $promptKey, array $vars, array $opts, array $limits = [0, 0]): AiResult
    {
        $started = hrtime(true);

        // 1. Kill switches.
        if (! AiSettings::enabled() || ! AiSettings::featureEnabled($feature)) {
            return self::refuse('paused');
        }

        // 2. Module ai.assistant on for the business (M31.04).
        if ($b !== null && ! AiUsage::moduleOn($b)) {
            return self::refuse('module_disabled');
        }

        // 2b. The book of a person or a family: nothing goes out until its owner said yes (M52, batch 32).
        if ($b !== null && ! HomeAi::allowed($b)) {
            return self::refuse('home_off');
        }

        // 3. The user is an active member holding the feature's permission.
        if ($b === null ? $u === null : ($u !== null && ! self::userMay($b, $u, $opts['permission'] ?? null))) {
            return self::refuse('forbidden');
        }

        // 4. ai_processing consent (FR-M26.04-07).
        if ($u !== null && AiSettings::get('require_consent') && ! self::consented($u)) {
            return self::refuse('consent_required');
        }

        // 5. Input: normalized (BanglaText), square brackets removed so nobody types a fake placeholder.
        $inputVar = (string) ($opts['input'] ?? 'text');
        $vars = self::normalize($vars, $inputVar);
        $input = array_key_exists($inputVar, $vars) && is_string($vars[$inputVar]) ? $vars[$inputVar] : null;
        $max = (int) AiSettings::get('max_input_chars');

        if ($input !== null && $input === '') {
            return self::refuse('input_empty');
        }
        if ($input !== null && mb_strlen($input) > $max) {
            return self::refuse('input_too_long', ['max' => Display::number((string) $max)]);
        }

        // 5b. Pictures (M36.03): only to a provider that reads them, and only what the settings allow.
        $pictures = array_values((array) ($opts['pictures'] ?? []));
        if ($pictures !== []) {
            if (! self::takesPictures()) {
                return self::refuse('pictures_off');
            }
            if (! self::picturesFit($pictures)) {
                return self::refuse('pictures_invalid');
            }
        }

        $names = self::names($b, $u, (array) ($opts['names'] ?? []));
        $crid = isset($opts['client_request_id']) && Str::isUuid((string) $opts['client_request_id']) ? (string) $opts['client_request_id'] : null;

        // 6. Replay of the same client_request_id (FR-M36.01-03): no call, no count.
        if ($u !== null && $crid !== null && ($old = self::previous($u, $crid)) !== null) {
            return self::replay($old, $vars, $names, $inputVar);
        }

        $month = AiSettings::month();
        $provider = (string) AiSettings::get('provider');
        $base = [
            'business_id' => $b?->getKey(), 'user_id' => $u?->getKey(), 'feature' => $feature, 'prompt_key' => $promptKey,
            'provider' => $provider, 'client_request_id' => $crid, 'month' => $month,
        ];

        // 7. Per-user limits (BR-M36.07-05).
        if ($u !== null && ! AiUsage::hitMinute($u)) {
            return self::refuse('user_minute_limit', ['seconds' => Display::number((string) AiUsage::secondsLeftInMinute())], limited: true);
        }
        if ($u !== null && ! AiUsage::hitDay($u)) {
            return self::block($b, $base, 'user_day_limit', ['limit' => Display::number((string) AiSettings::get('max_requests_per_user_day'))]);
        }

        // 8. Platform budget (FR-M36.07-09, -10).
        if (self::budgetRefuses($provider)) {
            self::release($u);

            return self::block($b, $base, 'platform_budget');
        }

        // 9. Business month: reserve one request (atomic, FR-M36.07-02).
        if ($b === null && ($why = AiPersonUsage::reserve($u, (int) $limits[0], (int) $limits[1])) !== null) {
            self::release($u);

            return self::block($b, $base, $why, ['limit' => Display::number((string) (int) $limits[0]),
                'date' => Display::date(CarbonImmutable::parse($month)->addMonthNoOverflow())]);
        }
        $reserved = $b === null ? ['ok' => true] : AiUsage::reserve($b, $month, $feature, $u);
        if (! $reserved['ok']) {
            self::release($u);

            return self::block($b, $base, 'business_limit', [
                'limit' => Display::number((string) $reserved['limit']),
                'date' => Display::date(CarbonImmutable::parse($month)->addMonthNoOverflow()),
            ]);
        }

        // From here every failure gives the request back (refunded).

        // 10. Active prompt, approved provider, circuit closed.
        $prompt = AiPrompts::active($promptKey);
        $adapter = self::provider($provider);
        if ($prompt === null || $adapter === null || self::circuitOpen($provider)) {
            return self::fail($b, $u, $base + self::promptCols($prompt), 'provider_down', $started);
        }

        // 11. Mask every string variable (one map for the call, FR-M36.01-06, -08).
        try {
            [$masked, $map, $counts] = self::maskVars($vars, $names);
        } catch (Throwable) {
            return self::fail($b, $u, $base + self::promptCols($prompt), 'masking_failed', $started);
        }

        $maskedInput = $input !== null ? (string) $masked[$inputVar] : (json_encode($masked, JSON_UNESCAPED_UNICODE) ?: '');
        $base += self::promptCols($prompt) + [
            'model' => $provider === 'http' ? ($pictures === [] ? HttpProvider::model() : HttpProvider::pictureModel()) : null,
            'masked_input_hash' => hash('sha256', $maskedInput.implode('', array_map(fn ($p) => hash('sha256', (string) $p['bytes']), $pictures))),
            'masked_input' => AiSettings::get('log_text') ? $maskedInput : null,
        ];

        // 12. Call the provider.
        try {
            $answer = $adapter->complete(AiPrompts::messages($prompt, $masked, $input !== null ? $maskedInput : null), [
                'feature' => $feature, 'prompt_key' => $promptKey, 'json' => ! empty($opts['json']),
                'timeout' => $pictures === [] ? (int) AiSettings::get('llm_timeout_seconds')
                    : (int) ($opts['timeout'] ?? AiSettings::get('pictures.timeout_seconds')),
                'vars' => $masked,
            ] + ($pictures === [] ? [] : ['pictures' => $pictures]));
            self::circuitSucceeded($provider);
        } catch (Throwable $e) {
            self::circuitFailed($provider);

            return self::fail($b, $u, $base + ['masked_counts' => ['input' => $counts]], self::isTimeout($e) ? 'timeout' : 'provider_error', $started);
        }

        $text = (string) ($answer['text'] ?? '');
        $inTokens = max(0, (int) ($answer['input_tokens'] ?? 0));
        $outTokens = max(0, (int) ($answer['output_tokens'] ?? 0));
        [$costUsd, $costPaisa] = self::cost($provider, $inTokens, $outTokens);
        $usage = ['input_tokens' => $inTokens, 'output_tokens' => $outTokens, 'cost_usd' => $costUsd, 'cost_paisa' => $costPaisa];

        // 13. Scan the answer: a number the model wrote that was not a placeholder is masked (FR-M36.01-16).
        // A paper has its own numbers and names on it, so with pictures that is no anomaly: they are masked for the log only.
        $scan = PersonalData::mask($text, $pictures === [] ? [] : $names, ['counts' => self::countsFromMap($map)]);
        $outText = $scan['text'];
        $answerText = $pictures === [] ? $outText : $text;
        $allCounts = ['input' => $counts, 'output' => $scan['counts']];
        if ($scan['counts'] !== [] && $pictures === []) {
            self::anomaly($b, PersonalData::total($scan['counts']));
        }

        $json = null;
        if (! empty($opts['json'])) {
            $json = self::decode($answerText);
            $missing = array_diff((array) ($opts['required_keys'] ?? []), array_keys($json ?? []));
            if ($json === null || $missing !== []) {
                return self::fail($b, $u, $base + $usage + ['masked_counts' => $allCounts, 'masked_output' => AiSettings::get('log_text') ? $outText : null], 'invalid_output', $started);
            }
        }

        // 14. Settle, log, audit, return.
        self::settle($b, $month, true, $inTokens, $outTokens, $costUsd, $costPaisa);
        $call = self::log($base + $usage + [
            'status' => AiCall::OK, 'masked_counts' => $allCounts, 'latency_ms' => self::ms($started),
            'masked_output' => AiSettings::get('log_text') ? $outText : null,
        ]);

        if ($call === null) {
            // Another call with the same client_request_id won the insert: give ours back and replay that one.
            self::settle($b, $month, false, 0, 0, 0.0, 0);
            $old = $u !== null && $crid !== null ? self::previous($u, $crid) : null;

            return $old !== null ? self::replay($old, $vars, $names, $inputVar) : AiResult::failed('provider_error', self::message('provider_error'));
        }

        Audit::record('ai.assistant.draft.created', $call, summary: $prompt->label(),
            meta: ['feature' => $feature, 'prompt_version' => $prompt->label(), 'latency_ms' => $call->latency_ms]
                + ($pictures === [] ? [] : ['pictures' => count($pictures)]),
            business: $b ?? false, actor: $u, actorType: 'ai');
        AiUsage::checkBudget($month);

        return new AiResult(
            ok: true,
            text: PersonalData::unmask($answerText, $map),
            json: $json !== null ? PersonalData::unmaskArray($json, $map) : null,
            callId: (string) $call->getKey(),
            inputTokens: $inTokens,
            outputTokens: $outTokens,
            costPaisa: $costPaisa,
            promptVersion: $prompt->label(),
            maskedCounts: $allCounts,
        );
    }

    /** The user-facing text of an error code, in the page language. */
    public static function message(string $error, array $params = []): string
    {
        return __('ai_gateway.errors.'.$error, $params);
    }

    /** May pictures be sent now: the provider in use is approved, set up and reads pictures (M36.03). */
    public static function takesPictures(): bool
    {
        $adapter = self::provider((string) AiSettings::get('provider'));

        return $adapter instanceof PictureProvider && $adapter->takesPictures();
    }

    // ---------------------------------------------------------------- tests

    public static function useProvider(?AiProvider $provider): void
    {
        self::$override = $provider;
    }

    public static function resetCircuit(): void
    {
        foreach (array_keys(self::PROVIDERS) as $key) {
            Cache::forget('ai:circuit:'.$key.':failures');
            Cache::forget('ai:circuit:'.$key.':open_until');
        }
    }

    // ---------------------------------------------------------------- checks

    private static function userMay(Business $b, User $u, ?string $permission): bool
    {
        try {
            $membership = Membership::query()->withoutGlobalScope('business')
                ->where('business_id', $b->getKey())->where('user_id', $u->getKey())->where('status', Membership::ACTIVE)
                ->with('role')->first();
        } catch (Throwable) {
            return false;
        }

        if ($membership === null || $membership->role === null) {
            return false;
        }

        return $permission === null || $permission === '' || $membership->role->isOwner()
            || in_array($permission, $membership->role->permissionKeys(), true);
    }

    private static function consented(User $u): bool
    {
        try {
            return class_exists(Consents::class) && Consents::allowsAi($u);
        } catch (Throwable) {
            return false;
        }
    }

    /** FR-M36.07-09: no budget set refuses in production, except with the fake provider (no cost). */
    private static function budgetRefuses(string $provider): bool
    {
        $state = AiUsage::budgetState();

        if ($state === 'reached') {
            return true;
        }

        return $state === 'unset' && $provider !== 'fake' && app()->environment('production') && (bool) AiSettings::get('budget_required_in_production');
    }

    private static function provider(string $key): ?AiProvider
    {
        if (self::$override !== null) {
            return self::$override;
        }

        if (! isset(self::PROVIDERS[$key]) || ! in_array($key, AiSettings::list('approved_providers'), true)) {
            return null;
        }

        if ($key === 'http' && ! HttpProvider::configured()) {
            return null;
        }

        return app(self::PROVIDERS[$key]);
    }

    /** @param  list<array{mime?: string, bytes?: string}>  $pictures */
    private static function picturesFit(array $pictures): bool
    {
        if (count($pictures) > (int) AiSettings::get('pictures.max')) {
            return false;
        }

        foreach ($pictures as $p) {
            $bytes = is_array($p) ? ($p['bytes'] ?? null) : null;
            if (! is_string($bytes) || $bytes === '' || strlen($bytes) > (int) AiSettings::get('pictures.max_kb') * 1024
                || ! in_array($p['mime'] ?? null, AiSettings::list('pictures.mimes'), true)) {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- circuit (BR-M36.01-07)

    private static function circuitOpen(string $provider): bool
    {
        return (int) Cache::get('ai:circuit:'.$provider.':open_until', 0) > time();
    }

    private static function circuitFailed(string $provider): void
    {
        $key = 'ai:circuit:'.$provider.':failures';
        Cache::add($key, 0, (int) AiSettings::get('circuit.window_seconds'));
        $n = (int) Cache::increment($key);

        if ($n >= (int) AiSettings::get('circuit.failures')) {
            Cache::put('ai:circuit:'.$provider.':open_until', time() + (int) AiSettings::get('circuit.open_seconds'), (int) AiSettings::get('circuit.open_seconds'));
            Cache::forget($key);
            Audit::record('ai.assistant.provider.down', null, summary: __('ai_gateway.provider_down_audit', ['provider' => $provider]), business: false, actorType: 'system');
        }
    }

    private static function circuitSucceeded(string $provider): void
    {
        if (Cache::pull('ai:circuit:'.$provider.':open_until') !== null) {
            Audit::record('ai.assistant.provider.up', null, summary: $provider, business: false, actorType: 'system');
        }
        Cache::forget('ai:circuit:'.$provider.':failures');
    }

    private static function isTimeout(Throwable $e): bool
    {
        return ($e instanceof ConnectionException && str_contains(strtolower($e->getMessage()), 'timed out'))
            || str_contains(strtolower($e->getMessage()), 'timeout');
    }

    // ---------------------------------------------------------------- masking

    /** @return array{0: array, 1: array<string, string>, 2: array<string, int>} masked vars, map, counts */
    private static function maskVars(array $vars, array $names, array $map = []): array
    {
        $counts = [];
        $out = [];

        foreach ($vars as $key => $value) {
            $more = [];
            if (is_string($value)) {
                $m = PersonalData::mask($value, $names, ['map' => $map, 'counts' => self::countsFromMap($map)]);
                [$out[$key], $map, $more] = [$m['text'], $m['map'], $m['counts']];
            } elseif (is_array($value)) {
                [$out[$key], $map, $more] = self::maskVars($value, $names, $map);
            } else {
                $out[$key] = $value;
            }

            foreach ($more as $kind => $n) {
                $counts[$kind] = ($counts[$kind] ?? 0) + $n;
            }
        }

        return [$out, $map, $counts];
    }

    /** Highest number used per kind in a map, so a later mask goes on from there. */
    private static function countsFromMap(array $map): array
    {
        $counts = [];
        foreach (array_keys($map) as $token) {
            if (preg_match('/^\[([A-Z]+)_(\d+)\]$/', $token, $m)) {
                $kind = strtolower($m[1]);
                $counts[$kind] = max($counts[$kind] ?? 0, (int) $m[2]);
            }
        }

        return $counts;
    }

    /** Normalize string variables; the input loses square brackets (pipeline step 5). */
    private static function normalize(array $vars, string $inputVar): array
    {
        foreach ($vars as $key => $value) {
            if (is_string($value)) {
                $value = (string) BanglaInput::text($value);
                if ($key === $inputVar) {
                    $value = trim((string) preg_replace('/\s+/u', ' ', str_replace(['[', ']'], ' ', $value)));
                }
                $vars[$key] = $value;
            }
        }

        return $vars;
    }

    /**
     * Names of people the business knows (BR-M36.01-03): parties (active and
     * archived), members and the user, plus the caller's own list.
     *
     * @return list<string|array{name: string, id?: string, kind?: string}>
     */
    private static function names(?Business $b, ?User $u, array $extra): array
    {
        $names = $extra;
        $max = (int) AiSettings::get('mask.max_names');

        if ($b === null) {
            return $u !== null && $u->name ? [...$names, ['name' => (string) $u->name, 'id' => (string) $u->getKey(), 'kind' => 'user']] : $names;
        }

        try {
            Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
                ->orderBy('name')->limit($max)->get(['id', 'name'])
                ->each(function (Party $p) use (&$names) {
                    $names[] = ['name' => (string) $p->name, 'id' => (string) $p->getKey(), 'kind' => 'party'];
                });
        } catch (Throwable) {
            // No parties table: only the other names.
        }

        try {
            Membership::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())
                ->where('status', Membership::ACTIVE)->limit($max)->get(['id', 'name', 'user_id'])
                ->each(function (Membership $m) use (&$names) {
                    if ($m->name) {
                        $names[] = ['name' => (string) $m->name, 'id' => (string) $m->user_id, 'kind' => 'member'];
                    }
                });
        } catch (Throwable) {
            // No memberships: only the other names.
        }

        if ($u !== null && $u->name) {
            $names[] = ['name' => (string) $u->name, 'id' => (string) $u->getKey(), 'kind' => 'user'];
        }

        return $names;
    }

    // ---------------------------------------------------------------- results and log

    private static function refuse(string $error, array $params = [], bool $limited = false): AiResult
    {
        return AiResult::failed($error, self::message($error, $params), $limited || (self::ERRORS[$error] ?? false));
    }

    /** A limit refused the call after checks 1–6: a blocked_limit row, requests_blocked + 1. */
    private static function block(?Business $b, array $base, string $error, array $params = []): AiResult
    {
        $b === null ? AiPersonUsage::blocked(User::query()->findOrFail($base['user_id'])) : AiUsage::blocked($b, (string) $base['month']);
        $call = self::log($base + ['status' => AiCall::BLOCKED, 'error' => $error]);

        if ($error === 'platform_budget') {
            AiUsage::checkBudget((string) $base['month']);
        }

        return AiResult::failed($error, self::message($error, $params), true, $call ? (string) $call->getKey() : null);
    }

    /** A failure after the reservation: refund, a failed row, audit. Cost still counts when billed. */
    private static function fail(?Business $b, ?User $u, array $row, string $error, int $started): AiResult
    {
        self::settle($b, (string) $row['month'], false, (int) ($row['input_tokens'] ?? 0), (int) ($row['output_tokens'] ?? 0),
            isset($row['cost_usd']) ? (float) $row['cost_usd'] : null, (int) ($row['cost_paisa'] ?? 0));
        self::release($u);

        $call = self::log($row + ['status' => AiCall::FAILED, 'error' => $error, 'refunded' => true, 'latency_ms' => self::ms($started)]);

        if ($call !== null) {
            Audit::record('ai.assistant.request.failed', $call, summary: $error, meta: ['feature' => $row['feature'] ?? null, 'error' => $error],
                business: $b ?? false, actorType: 'system');
        }

        return new AiResult(
            ok: false, error: $error, callId: $call ? (string) $call->getKey() : null,
            inputTokens: (int) ($row['input_tokens'] ?? 0), outputTokens: (int) ($row['output_tokens'] ?? 0),
            costPaisa: (int) ($row['cost_paisa'] ?? 0), message: self::message($error),
            promptVersion: isset($row['prompt_key'], $row['prompt_version']) ? $row['prompt_key'].'@'.$row['prompt_version'] : null,
        );
    }

    /** Of the business, or of the person when HisabDali pays. */
    private static function settle(?Business $b, string $month, bool $success, int $in, int $out, ?float $usd, int $paisa): void
    {
        if ($b !== null) {
            AiUsage::settle($b, $month, $success, $in, $out, $usd, $paisa);

            return;
        }

        AiPersonUsage::settle($success, $in, $out, $usd, $paisa);
        AiUsage::forgetPlatformCost($month);
    }

    private static function release(?User $u): void
    {
        if ($u !== null) {
            AiUsage::releaseDay($u);
        }
    }

    /** Write one ai_calls row; null when (user, client_request_id) is already taken. */
    private static function log(array $row): ?AiCall
    {
        $call = new AiCall;
        $call->forceFill(array_intersect_key($row, array_flip([
            'business_id', 'user_id', 'feature', 'prompt_id', 'prompt_key', 'prompt_version', 'provider', 'model', 'status', 'error',
            'client_request_id', 'input_tokens', 'output_tokens', 'cost_usd', 'cost_paisa', 'latency_ms', 'refunded',
            'masked_input_hash', 'masked_input', 'masked_output', 'masked_counts', 'month',
        ])));

        try {
            $call->save();
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'ai_calls_user_request_unique') || str_contains(strtolower($e->getMessage()), 'unique')) {
                return null;
            }
            throw $e;
        }

        return $call;
    }

    private static function previous(User $u, string $crid): ?AiCall
    {
        try {
            return AiCall::query()->where('user_id', $u->getKey())->where('client_request_id', $crid)
                ->where('created_at', '>=', now()->subHours((int) AiSettings::get('replay_hours')))->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** The stored result again (replayed = true); the names are masked again to put them back. */
    private static function replay(AiCall $old, array $vars, array $names, string $inputVar): AiResult
    {
        if ($old->status !== AiCall::OK) {
            $r = AiResult::failed((string) $old->error, self::message((string) $old->error), $old->status === AiCall::BLOCKED, (string) $old->getKey());
            $r->replayed = true;

            return $r;
        }

        try {
            [, $map] = self::maskVars($vars, $names);
        } catch (Throwable) {
            $map = [];
        }

        $text = (string) $old->masked_output;
        $json = self::decode($text);

        return new AiResult(
            ok: true, text: PersonalData::unmask($text, $map), json: $json !== null ? PersonalData::unmaskArray($json, $map) : null,
            callId: (string) $old->getKey(), inputTokens: 0, outputTokens: 0, costPaisa: 0,
            replayed: true, promptVersion: $old->promptLabel(), maskedCounts: (array) $old->masked_counts,
        );
    }

    /** One JSON object from the answer; ```json fences and text around the object are allowed. */
    private static function decode(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*(.*?)```/s', $text, $m)) {
            $text = trim($m[1]);
        }

        $data = json_decode($text, true);
        if (! is_array($data)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            $data = $start !== false && $end !== false && $end > $start ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        }

        return is_array($data) && ! array_is_list($data) ? $data : null;
    }

    private static function promptCols(?AiPrompt $prompt): array
    {
        return $prompt === null ? [] : ['prompt_id' => $prompt->getKey(), 'prompt_version' => $prompt->version];
    }

    /**
     * Cost of one call (BR-M36.01-09; no speech in R1 here): USD from the
     * prices of the settings, NULL when a price is missing (FR-M36.01-19);
     * paisa at the dollar rate, 0 when no rate. The fake provider costs 0.
     *
     * @return array{0: ?float, 1: int}
     */
    private static function cost(string $provider, int $in, int $out): array
    {
        if ($provider === 'fake') {
            return [0.0, 0];
        }

        $pIn = AiSettings::price('input');
        $pOut = AiSettings::price('output');

        if ($pIn === null || $pOut === null) {
            if (Cache::add('ai:price_missing:'.now()->toDateString(), true, 86400)) {
                Audit::record('ai.assistant.cost.price_missing', null, summary: __('ai_gateway.price_missing', ['model' => (string) (HttpProvider::model() ?? $provider)]),
                    business: false, actorType: 'system');
            }

            return [null, 0];
        }

        $usd = round($in * $pIn / 1000000 + $out * $pOut / 1000000, 6);
        $rate = AiSettings::rate();

        return [$usd, $rate === null ? 0 : (int) round($usd * $rate * 100)];
    }

    /** NTF-37 stand-in: an audit event (no admin notice inbox yet). */
    private static function anomaly(?Business $b, int $n): void
    {
        Audit::record('ai.assistant.masking.anomaly', null, summary: __('ai_gateway.masking_anomaly', ['n' => Display::number((string) $n)]),
            business: $b ?? false, actorType: 'system');
    }

    private static function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1000000);
    }
}
