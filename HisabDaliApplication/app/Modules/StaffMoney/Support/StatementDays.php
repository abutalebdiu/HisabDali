<?php

namespace App\Modules\StaffMoney\Support;

use App\Modules\Hr\Support\Employees;
use App\Support\BanglaInput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** M79.09 From and to of a statement in the address: real days in order, else the last three months. Added by hand (batch 19). */
final class StatementDays
{
    /** @return array{0: string, 1: string} */
    public static function of(Request $request): array
    {
        $to = self::day($request->query('to')) ?? Employees::today();
        $from = self::day($request->query('from')) ?? Carbon::parse($to)->startOfMonth()->subMonthsNoOverflow(2)->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    private static function day(mixed $value): ?string
    {
        $day = is_string($value) ? (string) BanglaInput::digits($value) : '';

        return preg_match('/^20\d{2}-\d{2}-\d{2}$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
    }
}
