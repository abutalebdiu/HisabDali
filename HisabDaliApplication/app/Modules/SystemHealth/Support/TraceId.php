<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * M26.03 one trace id per request or job (FR-M26.03-01, BR-M26.03-01
 * "trace_id"): the same id is in every log line of the request, in the
 * X-Trace-Id response header (the app's error screen shows it, §3.0.3) and
 * in meta.trace_id of API answers once the API exists. An id sent by the
 * caller in X-Trace-Id is kept when it looks like one (letters, digits,
 * dashes, 8 to 40 characters); anything else gets a new ULID. Added by hand.
 */
final class TraceId
{
    public const HEADER = 'X-Trace-Id';

    private static ?string $current = null;

    public static function start(?Request $request = null): string
    {
        $given = $request?->headers->get(self::HEADER);

        self::$current = is_string($given) && preg_match('/^[A-Za-z0-9\-]{8,40}$/', $given) === 1
            ? $given
            : (string) Str::ulid();

        $request?->attributes->set('trace_id', self::$current);

        return self::$current;
    }

    /** The id of this request or job; a new one when none was started (a console job). */
    public static function current(): string
    {
        return self::$current ??= (string) Str::ulid();
    }

    /** Forget the id (end of a job or a test). */
    public static function reset(): void
    {
        self::$current = null;
    }
}
