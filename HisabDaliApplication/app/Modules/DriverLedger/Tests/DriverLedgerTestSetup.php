<?php

namespace App\Modules\DriverLedger\Tests;

use App\Models\Business;
use App\Models\User;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\Deposits;
use App\Modules\DailyDeposits\Support\LetOffs;
use App\Modules\DailyDeposits\Tests\DailyTestSetup;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\DriverLedger\Support\DriverViews;
use App\Modules\Drivers\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** M38.06 The transport business of the daily deposit tests, with days that went by and a driver's own account. Added by hand (batch 24). */
trait DriverLedgerTestSetup
{
    use DailyTestSetup;

    protected const MOBILE = '+8801712000001';

    /** Days that go by from the given one to DAY: the due of each is written, and nothing comes in. */
    protected function days(Business $business, string $from): void
    {
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= self::DAY; $day = $day->addDay()) {
            $this->clockAt($day->toDateString().' 20:00');
            $this->openDay($business, $day->toDateString());
        }
    }

    protected function oldMoney(Business $business, Driver $driver, int $taka, string $day): DailyDeposit
    {
        $account = (string) Deposits::accounts((string) $business->getKey())->first()->getKey();

        return Deposits::old($business->fresh(), $driver->party, $day, $taka * 100, $account, (string) Str::uuid(), (string) $business->owner_id, 'পরে লেখা');
    }

    protected function letOff(Business $business, Driver $driver, int $taka, string $kind = 'waiver', ?string $row = null): void
    {
        LetOffs::give($business->fresh(), $driver->party, ['kind' => $kind, 'amount' => $taka * 100, 'day' => now('Asia/Dhaka')->toDateString(), 'reason' => 'গোপন কারণ লেখা', 'late_reason' => 'পরে', 'row' => $row, 'key' => (string) Str::uuid()], (string) $business->owner_id, true);
    }

    protected function account(string $mobile = self::MOBILE, string $name = 'রহিম উদ্দিন', bool $proved = true): User
    {
        return User::factory()->create(['name' => $name, 'mobile' => $mobile, 'mobile_verified_at' => $proved ? now() : null]);
    }

    /** Opened, agreed and confirmed: he sees his account. */
    protected function opened(Business $business, Driver $driver, User $user): DriverView
    {
        $view = DriverViews::open($driver, (string) $business->owner_id);
        DriverViews::answer($user, (string) $view->getKey(), true);

        return DriverViews::confirm($driver, (string) $view->getKey(), (string) $business->owner_id)->fresh();
    }

    /** Somebody at the website, with no business open. */
    protected function at(User $user): static
    {
        $this->flushSession();
        $this->freshAccess();

        return $this->actingAs($user);
    }
}
