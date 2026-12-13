<?php

namespace App\Modules\Sms\Support;

use App\Modules\Templates\Support\SmsCounter;

/**
 * How many SMS parts (segments) a text needs (BR-M22.01-01, -02; M22.06
 * field "segments"). Part of the batch-5 SMS contract. Written by hand.
 *
 * GSM-7 when every character is in the GSM 03.38 tables (an extension
 * character such as "{" or "€" counts as 2): 160 characters in one SMS,
 * 153 per part when split. Anything else, and any Bangla letter, makes the
 * whole text Unicode: 70 in one SMS, 67 per part. The counting itself is
 * App\Modules\Templates\Support\SmsCounter (M22.03), so the template form
 * and the business SMS always agree.
 *
 *     SmsText::segments('আপনার বাকি ৳২,৫০০.০০'); // 1
 *     SmsText::isUnicode('Due Tk 2,500');        // false
 */
final class SmsText
{
    /** SMS segments for a body: GSM-7 160/153, Unicode (any Bangla) 70/67 per part. 0 for an empty body. */
    public static function segments(string $body): int
    {
        return SmsCounter::count($body)['segments'];
    }

    public static function isUnicode(string $body): bool
    {
        return SmsCounter::count($body)['encoding'] === 'ucs2';
    }

    /** Characters in the body as the SMS counts them (UTF-16 units for Unicode, extension characters 2). */
    public static function length(string $body): int
    {
        return SmsCounter::count($body)['chars'];
    }
}
