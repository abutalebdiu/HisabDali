<?php

namespace App\Modules\SystemHealth\Support;

use App\Support\BanglaInput;
use Carbon\CarbonImmutable;

/**
 * Date and time typed on the restore-test and alert forms, in Asia/Dhaka.
 * Bangla digits are turned into English ones first (BR-TXT-03, edge case
 * "Mixed digits": "০২/০১/২০২৭ ২১:৩৭"). Accepted: 2027-01-02 21:37,
 * 2027-01-02T21:37 (a date-time box), with seconds, and 02/01/2027 21:37 or
 * 02-01-2027 21:37 (day first). Added by hand.
 */
final class DateTimeInput
{
    public const ZONE = 'Asia/Dhaka';

    private const FORMATS = ['Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'd/m/Y H:i', 'd-m-Y H:i', 'd/m/Y H:i:s', 'd-m-Y H:i:s'];

    /** The typed text in the one form the rules check ("Y-m-d H:i:s"), or the cleaned text when it cannot be read. */
    public static function normalise(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = trim(preg_replace('/\s+/', ' ', (string) BanglaInput::digits($value)) ?? '');
        $parsed = self::parse($clean);

        return $parsed ? $parsed->format('Y-m-d H:i:s') : $clean;
    }

    public static function parse(?string $value): ?CarbonImmutable
    {
        $value = trim((string) BanglaInput::digits((string) $value));

        if ($value === '') {
            return null;
        }

        foreach (self::FORMATS as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone(self::ZONE));
            $errors = \DateTimeImmutable::getLastErrors();

            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($date);
            }
        }

        return null;
    }

    /** For a form box: "2027-01-02 21:37" in Dhaka time. */
    public static function show(?\DateTimeInterface $value): string
    {
        return $value ? CarbonImmutable::instance($value)->setTimezone(self::ZONE)->format('Y-m-d H:i') : '';
    }

    /** For a page: "02-01-2027 21:37" in Dhaka time, Bangla digits on a Bangla page. */
    public static function display(?\DateTimeInterface $value): string
    {
        return $value ? \App\Support\Display::digits(CarbonImmutable::instance($value)->setTimezone(self::ZONE)->format('d-m-Y H:i')) : '';
    }
}
