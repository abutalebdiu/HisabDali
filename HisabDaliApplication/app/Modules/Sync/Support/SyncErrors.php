<?php

namespace App\Modules\Sync\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * The error codes the sync API answers (SRS R1 Part 1 §3.0.3) and the error
 * body shape:
 *
 *     { "error": { "code": "MODULE_DISABLED", "message_key": "core.registry.module.disabled",
 *                  "message": "…", "module": "agri.labor", "trace_id": "…" } }
 *
 * Messages come from lang/<locale>/sync.php (errors.<code>). Added by hand.
 */
final class SyncErrors
{
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';

    public const DEVICE_REVOKED = 'DEVICE_REVOKED';

    public const FORBIDDEN = 'FORBIDDEN';

    public const MODULE_DISABLED = 'MODULE_DISABLED';

    public const BUSINESS_SUSPENDED = 'BUSINESS_SUSPENDED';

    public const BUSINESS_LIMITED = 'BUSINESS_LIMITED';

    public const NOT_FOUND = 'NOT_FOUND';

    public const ID_CONFLICT = 'ID_CONFLICT';

    public const VERSION_CONFLICT = 'VERSION_CONFLICT';

    public const INVALID_TRANSITION = 'INVALID_TRANSITION';

    public const PERIOD_LOCKED = 'PERIOD_LOCKED';

    public const INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';

    public const DEPENDENCY_REJECTED = 'DEPENDENCY_REJECTED';

    public const VALIDATION_FAILED = 'VALIDATION_FAILED';

    public const UNKNOWN_ENTITY = 'UNKNOWN_ENTITY';

    public const UNSUPPORTED_ACTION = 'UNSUPPORTED_ACTION';

    public const APP_VERSION_UNSUPPORTED = 'APP_VERSION_UNSUPPORTED';

    public const RATE_LIMITED = 'RATE_LIMITED';

    public const SERVER_ERROR = 'SERVER_ERROR';

    /** HTTP status of each code (§3.0.3). */
    public const HTTP = [
        self::UNAUTHENTICATED => 401,
        self::DEVICE_REVOKED => 401,
        self::FORBIDDEN => 403,
        self::MODULE_DISABLED => 403,
        self::BUSINESS_SUSPENDED => 403,
        self::BUSINESS_LIMITED => 403,
        self::NOT_FOUND => 404,
        self::ID_CONFLICT => 409,
        self::VERSION_CONFLICT => 409,
        self::INVALID_TRANSITION => 409,
        self::PERIOD_LOCKED => 409,
        self::INSUFFICIENT_STOCK => 409,
        self::DEPENDENCY_REJECTED => 409,
        self::VALIDATION_FAILED => 422,
        self::UNKNOWN_ENTITY => 422,
        self::UNSUPPORTED_ACTION => 422,
        self::APP_VERSION_UNSUPPORTED => 426,
        self::RATE_LIMITED => 429,
        self::SERVER_ERROR => 500,
    ];

    /** SRS message keys (Part 1 §3.0.13 and the module message tables) of codes that have one. */
    public const MESSAGE_KEYS = [
        self::MODULE_DISABLED => 'core.registry.module.disabled',
        self::FORBIDDEN => 'core.error.forbidden',
        self::BUSINESS_SUSPENDED => 'core.error.business_suspended',
        self::APP_VERSION_UNSUPPORTED => 'core.sync.update_required',
        self::RATE_LIMITED => 'core.error.rate_limited',
    ];

    /** The person's text for a code, in the page language. */
    public static function message(string $code, array $replace = []): string
    {
        $key = 'sync.errors.'.strtolower($code);
        $text = __($key, $replace);

        return $text === $key ? (string) __('sync.errors.server_error') : (string) $text;
    }

    /** @return array{code: string, message_key: ?string, message: string, trace_id: string} plus $extra */
    public static function body(string $code, array $extra = [], ?string $message = null): array
    {
        return ['error' => [
            'code' => $code,
            'message_key' => self::MESSAGE_KEYS[$code] ?? 'core.sync.'.strtolower($code),
            'message' => $message ?? self::message($code, array_filter($extra, 'is_scalar')),
        ] + $extra + ['trace_id' => self::traceId()]];
    }

    public static function response(string $code, array $extra = [], ?string $message = null, array $headers = []): JsonResponse
    {
        return response()->json(self::body($code, $extra, $message), self::HTTP[$code] ?? 400, $headers);
    }

    /** The request's trace id (SystemHealth TraceId, M26.03), else a new one. */
    public static function traceId(): string
    {
        if (class_exists(\App\Modules\SystemHealth\Support\TraceId::class)) {
            return \App\Modules\SystemHealth\Support\TraceId::current();
        }

        return (string) Str::ulid();
    }
}
