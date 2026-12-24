<?php

namespace App\Modules\CoopLoans\Tests;

use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopLoans\Support\LoanPermits;
use App\Modules\CoopLoans\Support\LoanRequests;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Tests\CoopSetup;
use Illuminate\Support\Str;

/** M49.03 An association that may lend, for the tests: setUpCoop(), then openGate(). Papers, names and numbers are invented. Added by hand (batch 30). */
trait LoanSetup
{
    use CoopSetup;

    protected ?User $loanAdmin = null;

    /** What an admin writes down. @return array<string, mixed> */
    protected function paper(array $with = []): array
    {
        return $with + ['kind' => 'cooperative', 'given_by' => 'জেলা সমবায় অফিস (নমুনা)', 'number' => 'নমুনা-১২/২০২৬', 'issued_on' => '2026-12-01', 'valid_until' => '2027-12-01', 'checked_by' => 'নমুনা আইনজীবী', 'words' => 'উপ-আইনে সদস্যকে ঋণ দেওয়ার কথা আছে।'];
    }

    protected function admin(): User
    {
        if ($this->loanAdmin === null) {
            $this->loanAdmin = $this->signInAdmin();
            $this->asCoopOwner();
        }

        return $this->loanAdmin;
    }

    protected function openPlatform(): CoopLoanPermit
    {
        return LoanPermits::open(null, ['no_end' => true] + $this->paper(), $this->admin());
    }

    protected function openGate(array $with = []): CoopLoanPermit
    {
        $this->openPlatform();

        return LoanPermits::open($this->coop, $this->paper($with), $this->admin());
    }

    /** What a member asks for: ৳5,000 in 10 weeks with ৳500 charge. @return array<string, mixed> */
    protected function wish(array $with = []): array
    {
        return $with + ['party_id' => (string) $this->members[1]->getKey(), 'amount_paisa' => 5000_00, 'asked_on' => '2026-12-20', 'purpose' => 'দোকানের মাল', 'freq' => 'weekly', 'count' => 10, 'charge_kind' => 'fixed', 'charge_value' => 500_00, 'guarantors' => [], 'form_key' => (string) Str::uuid()];
    }

    protected function asked(array $with = []): CoopLoan
    {
        return LoanRequests::ask($this->coop, $this->wish($with), $this->coopUserId);
    }

    /** Paid out on 23 December 2026, first instalment a week later. */
    protected function given(array $with = [], array $pay = []): CoopLoan
    {
        $loan = LoanRequests::approve($this->asked($with), '2026-12-22', 'সভায় সবার মতে', $this->coopOwner);

        return MemberLoans::payOut($loan, $pay + ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'first_due_on' => '2026-12-30', 'form_key' => (string) Str::uuid()], $this->coopUserId)->load(['party', 'loan']);
    }

    /** @return array<string, mixed> */
    protected function money(int $paisa, array $with = []): array
    {
        return $with + ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'paisa' => $paisa, 'form_key' => (string) Str::uuid()];
    }
}
