<?php

namespace App\Modules\CoopProfit\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopMembers\Tests\CoopSetup;
use App\Modules\CoopProfit\Models\ProfitShare;
use App\Modules\CoopProfit\Support\Payouts;
use App\Modules\CoopProfit\Support\ProfitPlan;
use App\Modules\CoopProfit\Support\ProfitShares;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\YearClose\Models\YearClose;
use App\Modules\YearClose\Support\FiscalYear;
use App\Modules\YearClose\Support\YearChecks;
use App\Modules\YearClose\Support\YearCloses;
use Closure;
use Illuminate\Support\Str;

/**
 * M49.05 The association of CoopMembers\Tests\CoopSetup on 10 July 2027: the
 * year 2026-27 is over. Shares cost ৳100: member 1 holds 10 since 1 January
 * 2027 (six month ends), member 2 holds 20 since 30 June (one). Member 1
 * saved ৳1,200 on 1 January, member 3 ৳600 on 1 April. Sums in taka.
 * Added by hand (batch 31).
 */
trait ProfitSetup
{
    use CoopSetup;

    protected const YEAR = '2026-07-01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
        $this->coopClock('2027-07-10 11:00');
        CoopSettings::save($this->coop, ['kind' => CoopSettings::UNREGISTERED, 'share_prices' => [['from' => '2026-07-01', 'paisa' => 100_00]]]);
        $this->bought(1, 10, '2027-01-01');
        $this->bought(2, 20, '2027-06-30');
        $this->saved(1, 1200, '2027-01-01');
        $this->saved(3, 600, '2027-04-01');
    }

    protected function bought(int $n, int $count, string $day): void
    {
        Shares::take($this->coop, $this->members[$n], ['day' => $day, 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'count' => $count], $this->coopUserId);
    }

    protected function saved(int $n, int $taka, string $day): void
    {
        Collect::take($this->coop, [$this->id($n) => ['main' => $taka * 100]], ['account_id' => $this->coopCash, 'day' => $day, 'key' => (string) Str::uuid()], $this->coopUserId);
    }

    /** Income (or a cost, below 0) in taka on a day. */
    protected function earned(int $taka, string $day = '2027-05-01'): void
    {
        $code = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->coop->getKey())->where('account_type', $taka > 0 ? 'income' : 'expense')->where('requires_party', false)->orderBy('code')->value('code');
        Posting::post($this->coop, $day, ['1010' => [$taka > 0 ? 'debit' : 'credit' => abs($taka) * 100], $code => [$taka > 0 ? 'credit' : 'debit' => abs($taka) * 100]], ['type' => 'test', 'id' => (string) Str::uuid()]);
    }

    protected function closeYear(string $first = self::YEAR): YearClose
    {
        $year = FiscalYear::of($first, $this->coop);
        $checks = YearChecks::run($this->coop, $year);
        $this->assertTrue($checks['ready']);

        return YearCloses::close($this->coop->refresh(), $first, array_keys($checks['look']), null, null, $this->coopUserId);
    }

    /** A year closed with a profit, shared by a way and written in the books. @param array<string, mixed> $way @param array<string, array{how: string, value: int}> $keep */
    protected function shared(array $way = ['way' => 'shares'], array $keep = [], string $first = self::YEAR, string $day = '2027-07-10'): ProfitShare
    {
        $this->drafted($way, $keep, $first);

        return $this->agreed($first, $day);
    }

    /** @param array<string, mixed> $way @param array<string, array{how: string, value: int}> $keep */
    protected function drafted(array $way = ['way' => 'shares'], array $keep = [], string $first = self::YEAR): ProfitShare
    {
        ProfitShares::keep($this->coop, $first, $keep, 'শিক্ষা', $this->coopUserId);

        return ProfitShares::way($this->coop, $first, $way, $this->coopUserId);
    }

    protected function agreed(string $first = self::YEAR, string $day = '2027-07-10'): ProfitShare
    {
        return ProfitShares::book($this->coop, $first, ['day' => $day, 'words' => 'সাধারণ সভায় সবার সম্মতিতে', 'seal' => $this->seal($first)], $this->coopUserId);
    }

    protected function seal(string $first = self::YEAR): string
    {
        [$draft, $close] = [ProfitShares::of($this->coop, $first), ProfitPlan::close($this->coop, $first)];
        $sums = ProfitShares::sums($this->coop, $draft, $close);

        return ProfitPlan::seal($sums, ProfitPlan::parts($this->coop, $draft, $sums['members']));
    }

    /** What the draft gives each member, in paisa; who gets nothing is not in it. @return array<int, int> number => paisa */
    protected function parts(string $first = self::YEAR): array
    {
        $draft = ProfitShares::of($this->coop, $first);
        $rows = ProfitPlan::parts($this->coop, $draft, ProfitShares::sums($this->coop, $draft, ProfitPlan::close($this->coop, $first))['members']);

        return $rows->where('paisa', '>', 0)->pluck('paisa', 'number')->all();
    }

    /** @param array<int, int> $rows number => taka @return list<Voucher> */
    protected function paid(array $rows, string $to = Payouts::SAVINGS, string $day = '2027-07-10', ?string $key = null): array
    {
        return Payouts::pay($this->coop, collect($rows)->mapWithKeys(fn (int $taka, int $n) => [$this->id($n) => $taka * 100])->all(), ['to' => $to, 'day' => $day, 'key' => $key ?? (string) Str::uuid()], $this->coopUserId);
    }

    protected function id(int $n): string
    {
        return (string) $this->members[$n]->getKey();
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (CoopException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('.errors.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
