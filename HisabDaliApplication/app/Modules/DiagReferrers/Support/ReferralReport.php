<?php

namespace App\Modules\DiagReferrers\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use Symfony\Component\HttpFoundation\Response;

/** M77.03 The account of a referring doctor on the page, on paper and in Excel: day, number of the bill, sum. No patient, no test. Reads only. Added by hand (batch 45). */
final class ReferralReport
{
    public const REPORT = 'health.diagnostic.referrers';

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('diag_referrers.statement.'.$k), 'money' => $money = in_array($k, ['sum', 'left'], true), 'align' => $money ? 'right' : 'left'], ['day', 'what', 'sum', 'left']);
    }

    /** With what stood before on top. @param array<string, mixed> $statement of Referrals::statement() @return list<array<string, string>> */
    public static function rows(array $statement): array
    {
        return [['day' => (string) __('diag_referrers.statement.before'), 'what' => '', 'sum' => '', 'left' => Money::signed($statement['before'])],
            ...array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'sum' => Money::signed($r['sum']), 'left' => Money::signed($r['left'])], $statement['rows'])];
    }

    /** @param array<string, mixed> $statement @return array<string, string> */
    public static function after(array $statement): array
    {
        return ['day' => (string) __('diag_referrers.statement.after'), 'what' => '', 'sum' => '', 'left' => Money::signed($statement['after'])];
    }

    /** @param array<string, mixed> $statement */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $period, DiagReferrer $referrer, array $statement, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $period, self::columns(), self::rows($statement), self::after($statement), $format, true, [(string) __('diag_referrers.singular') => $referrer->name]);
    }
}
