<?php

namespace App\Modules\CoopLoans\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoopLoans\Models\CoopLoan;
use App\Modules\CoopLoans\Models\CoopLoanPermit;
use App\Modules\CoopLoans\Support\LoanGate;
use App\Modules\CoopLoans\Support\LoanPermits;
use App\Modules\CoopLoans\Support\LoanRequests;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Sales\Support\SalesBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local demo for M49.03, called by CoopDemoSeeder: one loan that runs with an
 * instalment that has not come, one that was refused and one that waits. The
 * gate is opened with papers marked নমুনা for as long as this takes and shut
 * again at the end, so the demo shows it as it starts: shut. Only while no
 * paper was ever written down, and only with a demo admin. Added by hand (batch 30).
 */
final class CoopLoanDemo
{
    public static function fill(Business $business, string $by): void
    {
        $owner = User::query()->find($by);
        $admin = User::query()->whereHas('platformAdmin')->get()->first(fn (User $u) => ReportAccess::adminHolds($u, 'admin.coop_loan.update'));
        $people = Members::active($business);

        if ($owner === null || $admin === null || $people->count() < 4 || CoopLoanPermit::query()->exists() || CoopLoan::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists()) {
            return;
        }

        DB::transaction(function () use ($business, $by, $owner, $admin, $people) {
            $today = CarbonImmutable::parse(CoopSettings::today());
            $day = fn (int $weeks) => $today->subWeeks($weeks)->toDateString();
            $paper = ['number' => 'নমুনা-০', 'issued_on' => $day(6), 'no_end' => true, 'checked_by' => 'নমুনা: কেউ না', 'words' => 'নমুনা তথ্য, আসল কোনো কাগজ নয়।'];
            $papers = [LoanPermits::open($business, ['kind' => 'other', 'given_by' => 'নমুনা: কোনো আইনজীবী নন'] + $paper, $admin), LoanPermits::open(null, ['given_by' => 'নমুনা: কোনো আইনজীবী নন'] + $paper, $admin)];
            $cash = (string) SalesBook::cashAccountId($business);
            $ask = fn (int $who, int $taka, int $weeks, array $with = []) => LoanRequests::ask($business, $with + ['party_id' => (string) $people[$who]->getKey(), 'amount_paisa' => $taka * 100, 'asked_on' => $day($weeks), 'freq' => 'weekly', 'count' => 6, 'charge_kind' => 'none', 'note' => 'নমুনা তথ্য'], $by);

            $loan = $ask(0, 1200, 5, ['purpose' => 'নমুনা: দোকানের মাল', 'charge_kind' => 'fixed', 'charge_value' => 60_00, 'guarantors' => [(string) $people[1]->getKey()]]);
            LoanRequests::approve($loan, $day(5), 'নমুনা: সভায় সবার মতে', $owner);
            $loan = MemberLoans::payOut($loan, ['day' => $day(4), 'account_id' => $cash, 'first_due_on' => $day(3), 'form_key' => (string) Str::uuid()], $by);
            MemberLoans::take($loan, ['day' => $day(3), 'account_id' => $cash, 'paisa' => 210_00], $by);
            MemberLoans::take($loan, ['day' => $day(2), 'account_id' => $cash, 'paisa' => 210_00], $by);
            LoanRequests::refuse($ask(2, 5000, 3, ['purpose' => 'নমুনা: রিকশা কেনা']), $day(2), 'নমুনা: এখন তহবিল কম', $by);
            $ask(3, 800, 1, ['purpose' => 'নমুনা: সেলাই মেশিন']);

            foreach ($papers as $permit) {
                LoanPermits::shut($permit, 'নমুনা শেষ। আসল কাগজ না আসা পর্যন্ত বন্ধ।', $admin);
            }
        });

        assert(! LoanGate::open($business));
    }
}
