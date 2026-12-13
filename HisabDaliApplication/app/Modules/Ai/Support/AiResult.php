<?php

namespace App\Modules\Ai\Support;

/**
 * What one AI gateway call gives back (THE AI CONTRACT, batch 7; M36.01).
 * Added by hand.
 *
 *  - ok:        true when the provider answered and (with json) the answer parsed;
 *  - text:      the answer with personal data put back (unmasked for the user only);
 *  - json:      the parsed answer when the call asked for JSON, strings unmasked;
 *  - error:     an error code when ok is false (see AiGateway::ERRORS);
 *  - callId:    the ai_calls row id (null when the call was refused at checks 1 to 5
 *               or by the per-user minute limit: no row is written then, FR-M36.01-17);
 *  - inputTokens / outputTokens / costPaisa: what the call used (cost in paisa at the
 *               dollar rate of the settings; 0 when no price or rate is set);
 *  - limited:   true when a usage limit refused the call (business month, user day or
 *               minute, platform budget), so the caller can show the limit text.
 *
 * Extra fields beyond the contract (safe to ignore): message (the user-facing text
 * for the error in the page language), replayed (same client_request_id within 24
 * hours), promptVersion ("entry_draft@1"), maskedCounts (per kind, never the values).
 */
final class AiResult
{
    public function __construct(
        public bool $ok = false,
        public ?string $text = null,
        public ?array $json = null,
        public ?string $error = null,
        public ?string $callId = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $costPaisa = 0,
        public bool $limited = false,
        public ?string $message = null,
        public bool $replayed = false,
        public ?string $promptVersion = null,
        public array $maskedCounts = [],
    ) {}

    /** A refusal or failure with its code and user-facing message. */
    public static function failed(string $error, ?string $message = null, bool $limited = false, ?string $callId = null): self
    {
        return new self(ok: false, error: $error, callId: $callId, limited: $limited, message: $message);
    }
}
