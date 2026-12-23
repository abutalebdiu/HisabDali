<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Payroll\Tests\PayrollTestSetup;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffLeaving\Support\Settlements;
use Illuminate\Support\Str;

/** M79.11 Somebody with 15,000 a month who leaves on 10 December 2026, for the tests. Added by hand (batch 26). */
trait LeavingTestSetup
{
    use PayrollTestSetup;

    /** 12 December 2026; Karim has worked since 1 January 2020 (6 full years). @return array{0: User, 1: Business, 2: Employee} */
    protected function leaver(string $joined = '2020-01-01', array $terms = []): array
    {
        $this->clockAt('2026-12-12 10:00');
        [$owner, $business] = $this->owner();
        $karim = $this->employee($business, 'করিম মিয়া', ['mobile' => '+8801711223344', 'joined_on' => $joined]);
        $this->pay($karim, $terms, $joined);

        return [$owner, $business, $karim];
    }

    /** @param array<string, mixed> $data */
    protected function settle(Employee $employee, array $data = []): StaffLeaving
    {
        return Settlements::open($employee, $data + ['why' => 'resigned', 'last_day' => '2026-12-10', 'notice_on' => '2026-10-01', 'job_kind' => 'permanent', 'note' => null, 'key' => (string) Str::uuid()], (string) $employee->business->owner_id);
    }

    protected function approve(StaffLeaving $row, string $day = '2026-12-10'): StaffLeaving
    {
        $owner = (string) $row->employee->business->owner_id;
        Settlements::check($row, $row->version, $owner);

        return Settlements::approve($row, $row->version, true, $day, $owner);
    }

    /** @return array<string, array{0: int, 1: bool}> slot => amount and whether it counts */
    protected function sums(StaffLeaving $row): array
    {
        return $row->lines()->get()->mapWithKeys(fn ($l) => [$l->isOwn() ? $l->key : $l->slot => [$l->amount_paisa, $l->included]])->all();
    }

    protected function lineOf(StaffLeaving $row, string $key): \App\Modules\StaffLeaving\Models\StaffLeavingLine
    {
        return $row->lines()->where('key', $key)->firstOrFail();
    }

    /** @param array<string, mixed> $values */
    protected function leavingRules(Business $business, array $values): void
    {
        LeavingSettings::save($business, $values);
    }

    protected function cash(): string
    {
        return (string) array_key_first(WageBook::paymentAccounts());
    }

    /** No key of our language files left on the page. */
    protected function noKeys(string $html): void
    {
        $text = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));
        $this->assertSame(0, preg_match('/\b(staff_leaving|staff_certificates|payroll|hr|asset_care|ui)\.[a-z_]+(\.[a-z_]+)*/', $text, $m), $m[0] ?? '');
    }
}
