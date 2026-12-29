<?php

namespace App\Modules\EduMessages\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Tests\EduSetup;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** M73.03, M73.06 Fees asked and taken, for the tests of SMS and reports. Added by hand (batch 43). */
trait EduFeesSetup
{
    use EduSetup;

    protected function setUpFees(string $house = 'school'): void
    {
        $this->setUpEdu($house);
        BusinessBooks::setUp($this->school);
        BusinessBooks::setUp($this->coaching);
    }

    /** A fee with one sum for everybody, in taka. */
    protected function feeHead(string $kind = 'monthly', int $taka = 1000, string $name = 'মাসিক বেতন', string $month = '2026-12-01'): EduFeeHead
    {
        return Heads::save($this->eduBusiness(), $this->eduHouse, null, ['name' => $name, 'kind' => $kind, 'for_all' => true], ['' => $taka * 100], $month, $this->eduUserId());
    }

    /** The oldest rows of this guardian are paid, in taka. */
    protected function pay(EduStudent $student, int $taka, ?string $day = null): EduReceipt
    {
        $left = $taka * 100;
        $sums = [];

        foreach (Charges::ofGuardian($student->party, $this->eduHouse) as $state) {
            foreach ($state['rows'] as $r) {
                $take = min($left, $r['owed']);
                $take > 0 && $sums[$r['id']] = $take;
                $left -= max(0, $take);
            }
        }

        $this->assertSame(0, $left);

        return Receipts::take($this->eduBusiness(), $this->eduHouse, $student->party, $sums, ['account_id' => $this->cashOf($this->eduBusiness()), 'day' => $day ?? Charges::today(), 'key' => (string) Str::uuid()], $this->eduUserId());
    }

    protected function cashOf(Business $business): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', '1010')->sole()->getKey();
    }

    protected function clock(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Dhaka')->utc());
    }

    /** The page opens and no word of it is missing. */
    protected function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(edu_messages|edu_reports|edu_students|edu_fees|reports)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags((string) preg_replace('/<(script|style).*?<\/\1>/s', '', (string) $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }
}
