<?php

namespace App\Modules\StaffFunds\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Support\PayMath;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Modules\Payroll\Support\Structures;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79.10 Gratuity. The rule of the business over the starting values of the
 * law (FundSettings): so many days' pay for each counted year, more days
 * when service is over ten years, at the last pay: the basic and the
 * allowances the business marked as dearness or ad hoc. By the day it is 30
 * times the day, by the hour 30 days of the usual hours. To be confirmed by
 * a lawyer.
 *
 * Setting money aside is a choice: voucher gratuity_set, Dr 5987 / Cr 2180
 * for each employee, only what is missing up to what would be due. What was
 * set aside is read from 2180. Added by hand (batch 26).
 */
final class Gratuity
{
    /**
     * on = the business gives gratuity; years as they count, days a year, wage of 30 days, the sum, and what stands on 2180 for the person (also when it is off).
     *
     * @return array{on: bool, years: int, days: int, wage_paisa: int, paisa: int, set_aside: int}
     */
    public static function due(Employee $employee, string $day): array
    {
        $business = $employee->business()->firstOrFail();

        return self::sum(FundSettings::of($business), PayrollSettings::of($business), $employee, Structures::on($employee, $day), $day, PfBook::ledger($business, 'gratuity', [(string) $employee->party_id])[(string) $employee->party_id] ?? 0);
    }

    /**
     * Everybody who works here on that day, and who left with something still set aside.
     *
     * @return Collection<int, array{employee: Employee, on: bool, years: int, days: int, wage_paisa: int, paisa: int, set_aside: int, missing: int}>
     */
    public static function everybody(Business $business, string $day): Collection
    {
        $aside = PfBook::ledger($business, 'gratuity');
        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['party', 'post'])
            ->where(fn ($q) => $q->where(fn ($now) => $now->thereBetween($day, $day))->orWhereIn('party_id', array_keys($aside)))->get();
        $structures = Structures::onDay($business, array_map('strval', $people->modelKeys()), $day);
        [$set, $rules] = [FundSettings::of($business), PayrollSettings::of($business)];

        return $people->map(function (Employee $e) use ($set, $rules, $structures, $day, $aside) {
            $sum = $e->wasThereOn($day) ? self::sum($set, $rules, $e, $structures[(string) $e->getKey()] ?? null, $day, $aside[(string) $e->party_id] ?? 0) : ['on' => false, 'years' => 0, 'days' => 0, 'wage_paisa' => 0, 'paisa' => 0, 'set_aside' => $aside[(string) $e->party_id] ?? 0];

            return ['employee' => $e] + $sum + ['missing' => $sum['on'] ? max(0, $sum['paisa'] - $sum['set_aside']) : 0];
        })->sortBy(fn (array $r) => $r['employee']->displayName())->values();
    }

    /**
     * Set aside what is missing for everybody (or these) up to a day.
     *
     * @param  list<string>|null  $employeeIds
     * @return list<Voucher>
     *
     * @throws StaffFundException|\App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException part_off, nothing_missing
     */
    public static function setAside(Business $business, string $day, ?array $employeeIds, ?string $note, string $userId): array
    {
        if (! FundSettings::isOn($business, 'gratuity')) {
            throw new StaffFundException('part_off', [], 'day');
        }

        return DB::transaction(function () use ($business, $day, $employeeIds, $note, $userId) {
            StaffHold::people($business, self::everybody($business, $day)->map(fn (array $r) => (string) $r['employee']->getKey())->all());
            // Read again now that nobody else can write.
            $rows = self::everybody($business, $day)->filter(fn (array $r) => $r['missing'] > 0 && ($employeeIds === null || in_array((string) $r['employee']->getKey(), $employeeIds, true)));

            if ($rows->isEmpty()) {
                throw new StaffFundException('nothing_missing', [], 'day');
            }

            $account = SystemAccounts::ensure($business, PfBook::code('gratuity'));

            return $rows->chunk((int) FundSettings::get('voucher_people'))->map(fn (Collection $some) => Vouchers::create($business, 'gratuity_set', ['voucher_date' => $day, 'notes' => $note],
                $some->map(fn (array $r) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'party_id' => (string) $r['employee']->party_id, 'amount_paisa' => $r['missing']])->values()->all(), $userId))->values()->all();
        });
    }

    /**
     * @param  array<string, mixed>  $set
     * @param  array<string, mixed>  $rules
     * @return array{on: bool, years: int, days: int, wage_paisa: int, paisa: int, set_aside: int}
     */
    private static function sum(array $set, array $rules, Employee $employee, ?PayStructure $structure, string $day, int $aside): array
    {
        $on = (int) $set['gratuity_on'] === 1;
        $full = ServiceTime::of($employee, $day);
        $years = ServiceTime::years($employee, $day, (int) $set['gratuity_round'] === 1);
        // "Over ten years": ten years and a day.
        $long = $full['years'] > (int) $set['gratuity_long_after'] || ($full['years'] === (int) $set['gratuity_long_after'] && $full['months'] + $full['days'] > 0);
        $days = (int) $set[$long ? 'gratuity_long_days' : 'gratuity_days'];
        $wage = $structure === null ? 0 : self::wage($set, $rules, $structure->terms());

        return ['on' => $on, 'years' => $years, 'days' => $days, 'wage_paisa' => $wage, 'paisa' => $on && $years >= (int) $set['gratuity_from_years'] ? PayMath::share($wage, $years * $days, 30) : 0, 'set_aside' => $aside];
    }

    /** Pay of 30 days that counts. @param array<string, mixed> $set @param array<string, mixed> $rules @param array<string, mixed> $terms */
    private static function wage(array $set, array $rules, array $terms): int
    {
        $basic = match ($terms['kind']) {
            'daily' => 30 * (int) $terms['basic_paisa'],
            'hourly' => 30 * (int) $rules['day_hours'] * (int) $terms['basic_paisa'],
            default => (int) $terms['basic_paisa'],
        };

        return $basic + array_sum(array_map(fn (array $a) => in_array((string) $a['key'], array_map('strval', (array) $set['gratuity_allowances']), true) ? PayMath::allowance($a, $basic) : 0, $terms['allowances']));
    }
}
