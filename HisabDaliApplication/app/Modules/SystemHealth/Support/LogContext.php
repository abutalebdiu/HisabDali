<?php

namespace App\Modules\SystemHealth\Support;

use App\Support\Audit\Mask;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * M26.03 structured logging rules (BR-M26.03-01, FR-M26.03-02), as a
 * Monolog processor that runs on every log line before it leaves the
 * process. Added by hand. Stand-in for the M26.01 Masker until it exists:
 *
 *  - adds extra.trace_id (TraceId::current()) to every line;
 *  - context keys that hold a secret (password, pin, otp, token, secret,
 *    recovery, api_key, card_number, cvv) are dropped, keys that hold a
 *    phone number are masked to their last 4 digits (App\Support\Audit\Mask);
 *  - any Bangladeshi mobile number in the message or a text value
 *    (01XXXXXXXXX, 8801…, +8801…, also in Bangla digits) becomes
 *    "•••••••0001" (AC-M26.03-04);
 *  - "password=…", "token: …" and similar pairs in text keep the name and lose the value;
 *  - request and response bodies are never logged by this module; only the
 *    names of fields that failed validation (RequestLog).
 *
 * Wired in config/logging.php (SHARED CHANGES) with the LogTap class.
 */
final class LogContext implements ProcessorInterface
{
    private const MOBILE = '/(?<![0-9০-৯])(?:\+?(?:88|৮৮))?[0০][1১][3-9৩-৯][0-9০-৯]{8}(?![0-9০-৯])/u';

    private const SECRET_PAIR = '/\b(password|passwd|pin|otp|token|secret|api[_-]?key|authorization|pgpassword)\b(\s*[=:]\s*)("[^"]*"|\'[^\']*\'|[^\s,;&]+)/i';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::scrub($record->message),
            context: self::clean($record->context),
            extra: ['trace_id' => TraceId::current()] + $record->extra,
        );
    }

    /** Mobile numbers masked and secret pairs emptied in one piece of text. */
    public static function scrub(string $text): string
    {
        $text = preg_replace_callback(self::MOBILE, fn (array $m) => Mask::mobile(\App\Support\BanglaInput::digits($m[0])), $text) ?? $text;

        return preg_replace(self::SECRET_PAIR, '$1$2[hidden]', $text) ?? $text;
    }

    /** @param array<array-key, mixed> $context */
    public static function clean(array $context, int $depth = 0): array
    {
        $out = [];

        foreach ($context as $key => $value) {
            if (is_string($key) && Mask::isSecret($key)) {
                continue;
            }

            if (is_string($key) && Mask::isPhone($key) && is_scalar($value)) {
                $out[$key] = Mask::mobile((string) \App\Support\BanglaInput::digits((string) $value));

                continue;
            }

            $out[$key] = match (true) {
                is_string($value) => self::scrub($value),
                is_array($value) => $depth < 4 ? self::clean($value, $depth + 1) : '[…]',
                $value instanceof \Throwable => ['class' => $value::class, 'message' => self::scrub($value->getMessage()), 'file' => $value->getFile().':'.$value->getLine()],
                default => $value,
            };
        }

        return $out;
    }
}
