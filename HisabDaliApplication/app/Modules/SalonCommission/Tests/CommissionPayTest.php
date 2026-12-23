<?php

namespace App\Modules\SalonCommission\Tests;

use App\Models\BusinessModule;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\MonthClose;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionSheet;
use App\Modules\SalonCommission\Support\Commission;
use App\Modules\SalonCommission\Support\Months;
use App\Modules\SalonCommission\Support\Payments;
use App\Modules\SalonCommission\Support\Reckon;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Support\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.04 Commission that goes with the salary (M79): one way only for a month and a person. Added by hand (batch 26). */
class CommissionPayTest extends TestCase
{
    use CommissionSetup;
    use RefreshDatabase;

    /** An employee on the list of the salon's staff, paid by commission from the salon, with a fixed part. @return array{0: Employee, 1: SalonStaff} */
    private function onSalary(string $name = 'রুমা বেগম', string $from = '2026-01-01', int $basic = 0): array
    {
        $this->salonModule('M79');
        ModuleSwitch::flush();
        $employee = Employees::create($this->salon, ['name' => $name, 'mobile' => null, 'pay_kind' => 'commission', 'joined_on' => '2026-01-01'], null, (string) $this->salonOwner->id)->load('business');
        $this->terms($employee, 'commission', 'salon', $from, $basic);

        return [$employee, Staff::takeOver($this->salon, $employee, (string) $this->salonOwner->id)];
    }

    private function terms(Employee $employee, string $kind, string $from, string $day, int $basic = 0): void
    {
        Structures::add($employee, $day, ['kind' => $kind, 'basic_paisa' => $basic, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => $from, 'commission_bp' => 0, 'absence_by' => 'none'], null, (string) $this->salonOwner->id);
    }

    private function salaryOf(string $month): PayRun
    {
        MonthClose::close($this->salon, $month, true, (string) $this->salonOwner->id);

        return PayRuns::draft($this->salon, $month, (string) $this->salonOwner->id);
    }

    private function approve(PayRun $run): PayRun
    {
        PayRuns::check($run, $run->version, (string) $this->salonOwner->id);

        return PayRuns::approve($run, $run->version, true, (string) $this->salonOwner->id);
    }

    private function line(PayRun $run, Employee $employee): PayLine
    {
        return PayLine::query()->where('pay_run_id', $run->id)->where('employee_id', $employee->id)->sole();
    }

    public function test_the_salary_takes_it_and_nothing_is_posted_here(): void
    {
        [$ruma, $staff] = $this->onSalary(basic: 500000);
        $this->rule('all', 'percent', 1000);
        $this->bill([[$this->facial, $staff], [$this->haircut, $this->shirin]]);
        $this->assertSame([10000, 10000, 0, 'open'], [Commission::forEmployee($ruma->id, '2026-12-01', '2026-12-31'), Commission::forEmployee($ruma->id, '2026-12-22', '2026-12-22'), Commission::forEmployee($ruma->id, '2026-12-01', '2026-12-21'), Commission::state($ruma->id, '2026-12')]);
        $this->clockAt('2027-01-02 10:00');
        Months::change($this->salon, $staff, '2026-12', 3000, 'ভালো কাজ', (string) Str::uuid(), (string) $this->salonOwner->id);

        // Before the month is closed the salary says so.
        $open = $this->line($this->salaryOf('2026-12'), $ruma);
        $this->assertContains('salon_open', array_column($open->warnings, 'key'));
        $this->assertSame(['salary', 'here'], array_values(Commission::by($this->salon, [$staff, $this->shirin], '2026-12')));
        $this->close('2026-12');
        $this->assertSame([CommissionSheet::SALARY, 13000, null], [($s = CommissionSheet::query()->where('staff_id', $staff->id)->sole())->by, $s->total_paisa, $s->voucher_id]);
        // Only the other one is owed from here.
        $this->assertSame([2000, -2000, [$this->shirin->id => 2000]], [$this->balance('5140'), $this->balance('2020'), Payments::open($this->salon)]);

        $run = PayRun::query()->sole();
        PayRuns::work($run, (string) $this->salonOwner->id);
        $line = $this->line($run, $ruma);
        $this->assertNotContains('salon_open', array_column($line->warnings, 'key'));
        $this->assertSame([513000, 13000], [$line->gross_paisa, collect($line->items)->firstWhere('unit', 'salon')['amount']]);
        $this->approve($run->refresh());
        $this->assertSame(-513000, $this->balance('2020', $ruma->party_id));
        $this->assertSame(13000, Commission::inSalary($ruma->id, '2026-12'));
        $this->assertSame('in_salary', $this->refused(fn () => Months::open(CommissionMonth::query()->sole(), 'ভুল ধরা পড়েছে মাসে', (string) $this->salonOwner->id)));
        $this->get(route('panel.payroll.line', [$run, $line]))->assertOk()->assertSee('কমিশন')->assertDontSee('name="commission"', false);
        $this->get(route('panel.salon_commission.index', ['month' => '2026-12']))->assertOk()->assertSee('বেতনের শিটে গেছে');
    }

    public function test_a_month_closed_here_is_never_in_the_salary_too(): void
    {
        $this->rule('all', 'percent', 1000);
        $this->salonModule('M79');
        ModuleSwitch::flush();
        // On the list of employees, but his pay says nothing of the salon yet.
        $employee = Employees::create($this->salon, ['name' => 'রুমা বেগম', 'mobile' => null, 'pay_kind' => 'commission', 'joined_on' => '2026-01-01'], null, (string) $this->salonOwner->id)->load('business');
        $staff = Staff::takeOver($this->salon, $employee, (string) $this->salonOwner->id);
        $this->bill([[$this->facial, $staff]]);
        $this->clockAt('2027-01-02 10:00');
        $this->close('2026-12');
        $this->assertSame([-10000, 'here'], [$this->balance('2020', $staff->party_id), Commission::state($employee->id, '2026-12')]);
        $this->terms($employee, 'commission', 'salon', '2026-01-01', 100000);
        $line = $this->line($this->salaryOf('2026-12'), $employee);
        $this->assertSame([100000, true, 0], [$line->gross_paisa, in_array('salon_here', array_column($line->warnings, 'key'), true), Commission::forEmployee($employee->id, '2026-12-01', '2026-12-31')]);
    }

    public function test_what_the_salary_paid_otherwise_is_evened_out_in_the_next_month(): void
    {
        [$ruma, $staff] = $this->onSalary();
        $this->rule('all', 'percent', 1000);
        $gone = $this->bill([[$this->facial, $staff]]);
        $this->clockAt('2027-01-02 10:00');
        // The salary was approved first, then the month moved and was closed.
        $this->approve($this->salaryOf('2026-12'));
        Months::change($this->salon, $staff, '2026-12', 2500, 'ভুলে বাদ ছিল', (string) Str::uuid(), (string) $this->salonOwner->id);
        $this->close('2026-12');
        $this->assertSame([-2500, 2500], [Reckon::month($this->salon, '2027-01')[$staff->id]['carried'], $this->total('2027-01', $staff)]);
        // The bill of December is reversed: a minus that the pay of January cannot take, so February gets it.
        Bills::reverse($gone, 'গ্রাহক সেবা নেননি আসলে', (string) $this->salonOwner->id);
        $this->assertSame(-7500, $this->total('2027-01', $staff));
        $this->clockAt('2027-02-01 10:00');
        $this->close('2027-01');
        $this->assertSame(-7500, Commission::forEmployee($ruma->id, '2027-01-01', '2027-01-31'));
        $this->assertSame(0, $this->line($this->salaryOf('2027-01'), $ruma)->gross_paisa);
        $this->bill([[$this->facial, $staff]]);
        $this->assertSame([7500, 2500], [Reckon::month($this->salon, '2027-02')[$staff->id]['carried'], $this->total('2027-02', $staff)]);
        $this->clockAt('2027-03-01 10:00');
        $this->close('2027-02');
        $this->assertSame([2500, 0], [Commission::forEmployee($ruma->id, '2027-02-01', '2027-02-28'), Commission::forEmployee($ruma->id, '2027-01-01', '2027-01-31')]);
    }

    public function test_the_pay_form_offers_it_only_to_a_salon(): void
    {
        [$ruma] = $this->onSalary();
        $this->get(route('panel.salaries.create', $ruma))->assertOk()->assertSee('সেলুনের সেবা থেকে');
        $this->post(route('panel.salaries.store', $ruma), ['starts_on' => '2027-01-01', 'kind' => 'commission', 'basic' => '৫০০০', 'over_way' => 'none', 'commission_from' => 'salon'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pay_structures', ['employee_id' => $ruma->id, 'starts_on' => '2027-01-01', 'commission_from' => 'salon', 'commission_bp' => 0]);
        $this->get(route('panel.salaries.show', $ruma))->assertOk()->assertSee('সেলুনের সেবা থেকে');

        ['business' => $shop, 'user' => $user] = $this->signInOwner('retail');
        BusinessModule::query()->updateOrCreate(['business_id' => $shop->getKey(), 'module' => 'M79'], ['enabled' => true]);
        ModuleSwitch::flush();
        $other = Employees::create($shop, ['name' => 'করিম মিয়া', 'mobile' => null, 'pay_kind' => 'monthly', 'joined_on' => '2026-01-01'], null, (string) $user->id);
        $this->get(route('panel.salaries.create', $other))->assertOk()->assertDontSee('সেলুনের সেবা থেকে');
    }
}
