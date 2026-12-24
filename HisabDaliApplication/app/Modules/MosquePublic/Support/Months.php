<?php

namespace App\Modules\MosquePublic\Support;

use App\Models\Business;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** M48.06 Months as "2026-11", in Dhaka. Added by hand (batch 30). */
final class Months
{
    public static function current(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->format('Y-m');
    }

    public static function first(string $ym): string
    {
        return $ym.'-01';
    }

    public static function last(string $ym): string
    {
        return CarbonImmutable::parse($ym.'-01')->endOfMonth()->toDateString();
    }

    /** "৩০-১১-২০২৬", the last day of a month. */
    public static function lastDay(string $ym): string
    {
        return Display::date(CarbonImmutable::parse(self::last($ym)));
    }

    /** A month that is over can be published; the one that runs is a draft only. */
    public static function isOver(string $ym): bool
    {
        return $ym < self::current();
    }

    /** "নভেম্বর ২০২৬". */
    public static function label(string $ym, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $text = CarbonImmutable::parse($ym.'-01')->locale($locale)->translatedFormat('F Y');

        return $locale === 'en' ? $text : strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /** The month that runs, then the ones before it, the newest first, back to the first entry in the books. @return list<string> */
    public static function offered(Business $business): array
    {
        $first = DB::table('ledger_lines')->where('business_id', $business->getKey())->min('entry_date');
        $from = $first === null ? self::current() : min(substr((string) $first, 0, 7), self::current());
        $month = CarbonImmutable::parse(self::current().'-01');
        $out = [];

        for ($i = 0; $i <= (int) config('hisabdali.mosque_public.panel_months', 24) && $month->format('Y-m') >= $from; $i++) {
            $out[] = $month->format('Y-m');
            $month = $month->subMonth();
        }

        return $out;
    }
}
