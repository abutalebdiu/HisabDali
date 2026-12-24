<?php

namespace App\Modules\CoopSavings\Tests;

use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Tests\CoopSetup;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Models\CoopSavingSheet;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\CoopSavings\Support\PayBacks;
use App\Modules\CoopSavings\Support\Rates;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Str;

/** M49.02 The association of CoopMembers\Tests\CoopSetup; every member saves ৳200 a week since Wednesday 2 December 2026, so four times (2, 9, 16, 23) are due today. Sums in taka. Added by hand (batch 30). */
trait SavingSetup
{
    use CoopSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
    }

    /** @param list<int> $numbers */
    protected function weekly(int $taka = 200, array $numbers = [1, 2, 3, 4, 5], string $from = '2026-12-02'): void
    {
        Rates::many($this->coop, array_map(fn (int $n) => (string) $this->members[$n]->getKey(), $numbers), $taka * 100, 'weekly', $from, $this->coopUserId);
    }

    /** @param array<int, int|array<string, mixed>> $rows number => taka, or main, second, fine in taka and why @param array<string, mixed> $more */
    protected function took(array $rows, string $day = '2026-12-23', array $more = []): CoopSavingSheet
    {
        $all = [];

        foreach ($rows as $n => $row) {
            $row = is_array($row) ? $row : ['main' => $row];
            $all[(string) $this->members[$n]->getKey()] = array_map(fn ($v) => is_int($v) ? $v * 100 : $v, $row);
        }

        return Collect::take($this->coop, $all, $more + ['account_id' => $this->coopCash, 'day' => $day, 'key' => (string) Str::uuid()], $this->coopUserId);
    }

    /** @param array<string, mixed> $more */
    protected function gaveBack(int $n, int $taka, array $more = []): CoopSavingBack
    {
        return PayBacks::ask($this->coop, $this->members[$n], $more + ['series' => 'main', 'sum' => $taka * 100, 'day' => '2026-12-23', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid()], $this->coopUserId);
    }

    /** @param array<string, mixed> $set */
    protected function rules(array $set): void
    {
        CoopSettings::save($this->coop, $set);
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
