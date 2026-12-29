<?php

namespace App\Modules\EduPay\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Payroll\Support\Structures;
use App\Modules\TailorWages\Support\WagePeople;
use Carbon\CarbonImmutable;

/**
 * M74.04 Pay is not kept twice (plan, M79): a teacher who is an employee with
 * a salary in Payroll in a month is paid there, not by the class or by the
 * student here. While HR is off nobody has one, except for a month whose
 * salary was approved while it was on. It only reads. Added by hand (batch 44).
 */
final class Salaried
{
    /** @param list<string> $partyIds @return array<string, true> party ids with a salary for that month ("2027-01") */
    public static function in(Business $b, string $month, array $partyIds): array
    {
        if ($partyIds === []) {
            return [];
        }

        $out = Wages::paidInHr((string) $b->getKey(), $month, $partyIds);

        if (! WagePeople::hrOn($b)) {
            return $out;
        }

        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('party_id', $partyIds)->get()->reject(fn (Employee $e) => $e->isLeft());
        $with = $people->isEmpty() ? collect() : Structures::onDay($b, $people->modelKeys(), min(CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(), Reckon::today()));

        foreach ($people as $e) {
            isset($with[(string) $e->getKey()]) && $out[(string) $e->party_id] = true;
        }

        return $out;
    }
}
