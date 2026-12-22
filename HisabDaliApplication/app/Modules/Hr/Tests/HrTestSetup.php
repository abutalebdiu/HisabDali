<?php

namespace App\Modules\Hr\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\HrShift;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** M79 A business with HR on, employees, shifts and logins for the tests. Added by hand (batch 18). */
trait HrTestSetup
{
    /** Switch M79 on for the open business (or this one). */
    protected function hrOn(?Business $business = null, bool $on = true): void
    {
        $business ??= CurrentBusiness::get();
        BusinessModule::query()->updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        ModuleSwitch::flush();
    }

    /** @return array{0: User, 1: Business} */
    protected function owner(string $type = 'retail'): array
    {
        $this->withoutVite();
        ['user' => $user, 'business' => $business] = $this->signInOwner($type);
        $this->hrOn($business);

        return [$user, $business];
    }

    /** Back to somebody who is in the business already. */
    protected function asMember(User $user, Business $business): void
    {
        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $business);
    }

    protected function clockAt(string $dhaka): void
    {
        Carbon::setTestNow(Carbon::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function employee(Business $business, string $name = 'করিম মিয়া', array $data = []): Employee
    {
        return Employees::create($business, $data + ['name' => $name, 'mobile' => null, 'pay_kind' => 'monthly', 'joined_on' => '2026-01-01'], null, (string) $business->owner_id)->load('business');
    }

    /** An employee with a login of the data entry role. @return array{0: Employee, 1: User} */
    protected function employeeWithLogin(Business $business, string $name = 'সালমা খাতুন', array $data = []): array
    {
        $user = $this->signInStaff($business, 'data_entry');
        $membership = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $user->getKey())->sole();

        return [$this->employee($business, $name, $data + ['membership_id' => $membership->getKey()]), $user];
    }

    protected function shift(Business $business, string $from = '09:00', string $to = '17:00', bool $main = true): HrShift
    {
        $shift = new HrShift(['name' => $from.' '.$to, 'starts_at' => $from, 'ends_at' => $to, 'grace_minutes' => 10, 'is_default' => $main, 'active' => true]);
        $shift->forceFill(['business_id' => $business->getKey()])->save();

        return $shift;
    }

    protected function rules(Business $business, array $values): void
    {
        HrSettings::save($business, $values);
    }

    protected function picture(): UploadedFile
    {
        return UploadedFile::fake()->image('me.jpg', 1200, 800);
    }

    /** @return array<string, mixed> */
    protected function form(array $data = []): array
    {
        return array_replace(['name' => 'করিম মিয়া', 'mobile' => '০১৭১১-২২৩৩৪৪', 'joined_on' => '2026-01-05', 'pay_kind' => 'monthly'], $data);
    }
}
