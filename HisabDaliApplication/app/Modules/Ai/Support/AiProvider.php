<?php

namespace App\Modules\Ai\Support;

/**
 * A model provider adapter (THE AI CONTRACT; BR-M36.01-07). Added by hand.
 *
 * $messages: list of ['role' => 'system'|'user', 'content' => string], already masked
 * (PersonalData) — an adapter never sees raw personal data.
 * $opts: 'feature', 'prompt_key', 'json' (bool), 'timeout' (seconds), 'model' (from
 * the environment, never from code), 'vars' (the masked prompt variables).
 *
 * Returns ['text' => string, 'input_tokens' => int, 'output_tokens' => int].
 * Throws on a provider error; the gateway catches it (it never throws to its caller).
 *
 * Adapters: FakeProvider (default, no network) and HttpProvider (env only).
 * The vendor is named nowhere in code (FR-M36.01-10).
 */
interface AiProvider
{
    public function complete(array $messages, array $opts): array;
}
