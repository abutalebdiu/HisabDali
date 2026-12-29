<?php

namespace App\Modules\EduFees\Tests;

use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Tests\EduSetup;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M73.02, M74.02 Fees for the tests of a school and a coaching centre: $this->fee('মাসিক বেতন', 'monthly', 50000); sums in paisa, invented. Added by hand (batch 43). */
trait FeeSetup
{
    use EduSetup;

    /** @param array<string, int> $own group id => paisa */
    protected function fee(string $name = 'মাসিক বেতন', string $kind = 'monthly', ?int $all = 50000, array $own = [], bool $forAll = true, string $month = '2027-01-01'): EduFeeHead
    {
        return Heads::save($this->eduBusiness(), $this->eduHouse, null, ['name' => $name, 'kind' => $kind, 'for_all' => $forAll], ['' => $all] + $own, $month, $this->eduUserId());
    }

    /** @return array<string, mixed> */
    protected function stateOf(EduStudent $student): array
    {
        return Charges::state($this->eduBusiness((string) $student->house), (string) $student->house, [(string) $student->getKey()])[(string) $student->getKey()];
    }

    protected function open(string $month = '2027-01'): int
    {
        return Charges::openMonth($this->eduBusiness(), $this->eduHouse, $month, $this->eduUserId());
    }

    protected function till(): string
    {
        return (string) SystemAccounts::ensure($this->eduBusiness(), '1010')->getKey();
    }

    /** @return array{account_id: string, day: string, key: string} */
    protected function paper(string $day = '2027-01-12'): array
    {
        return ['account_id' => $this->till(), 'day' => $day, 'key' => (string) Str::uuid()];
    }

    protected function guardianOf(EduStudent $student): Party
    {
        return Party::query()->withoutGlobalScope('business')->findOrFail($student->party_id);
    }

    /** Income of one account in the ledger. */
    protected function ledger(string $code): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->eduBusiness()->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as n')->value('n');
    }
}
