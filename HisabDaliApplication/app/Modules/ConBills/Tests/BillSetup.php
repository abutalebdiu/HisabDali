<?php

namespace App\Modules\ConBills\Tests;

use App\Modules\ConBills\Models\ConBill;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConBills\Support\BillException;
use App\Modules\ConBills\Support\Bills;
use App\Modules\ConBills\Support\ClientMoney;
use App\Modules\ConBills\Support\Securities;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Tests\ContractorSetup;
use App\Modules\Vouchers\Support\VoucherException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M45.05 The contractor of ConProjects\Tests\ContractorSetup with bills and money; sums in taka. Added by hand (batch 28). */
trait BillSetup
{
    use ContractorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpContractor();
    }

    /** A draft over a piece of work. @param array<string, mixed> $more */
    protected function bill(ConProject $project, int $taka, array $more = []): ConBill
    {
        return Bills::make($project, $more + ['form_key' => (string) Str::uuid(), 'billed_on' => '2026-12-10', 'this' => $taka * 100], $this->conUserId);
    }

    /** Passed, with the agreed retention unless told otherwise. @param array<string, mixed> $more in paisa */
    protected function pass(ConBill $bill, array $more = []): ConBill
    {
        return Bills::certify($bill, $more + ['day' => '2026-12-15', 'retention' => null, 'advance' => 0, 'other' => 0], $this->conUserId);
    }

    /** Money of the client, sums in taka. @param array<string, mixed> $more */
    protected function take(ConProject $project, array $more = [], string $kind = 'bill'): ConMoneyEntry
    {
        foreach (['cash', 'vat', 'tax', 'retention', 'other'] as $sum) {
            isset($more[$sum]) && $more[$sum] *= 100;
        }

        return ClientMoney::receive($project, $more + ['kind' => $kind, 'day' => '2026-12-20', 'form_key' => (string) Str::uuid(), 'account_id' => $this->conCash, 'cash' => 0], $this->conUserId);
    }

    /** @param array<string, mixed> $more */
    protected function security(ConProject $project, int $taka, array $more = []): ConSecurity
    {
        return Securities::give($project, $more + ['form_key' => (string) Str::uuid(), 'kind' => 'performance', 'form' => 'money', 'amount' => $taka * 100, 'given_on' => '2026-12-05', 'account_id' => $this->conCash], $this->conUserId);
    }

    /** Debit less credit in taka of cash, 1100, 1170, 1175, 1180, 1185, 2190, 4961, 5994, 5995 and 5996, those that are not nothing. @param array<string, int> $taka */
    protected function assertCon(array $taka, ?ConProject $project = null): void
    {
        $now = [];

        foreach (['1100', '1170', '1175', '1180', '1185', '2190', '3020', '4961', '5994', '5995', '5996'] as $code) {
            $net = $this->contractorBalance($code, $project);
            $net !== 0 && $now[$code] = $net / 100;
        }

        $this->assertEquals($taka, $now);
        $all = DB::table('ledger_lines')->where('business_id', $this->contractor->getKey())->selectRaw('sum(debit) as d, sum(credit) as c')->first();
        $this->assertSame((int) $all->d, (int) $all->c);
    }

    /** The figures of a project in taka. @param array<string, int> $some */
    protected function assertFigures(array $some, ConProject $project): void
    {
        $this->assertEquals($some, array_map(fn (int $p) => $p / 100, array_intersect_key(array_replace($some, Bills::figures($project)), $some)));
    }

    /** @param Closure(): mixed $do */
    protected function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (BillException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('con_bills.', $e->userMessage());

            return;
        } catch (VoucherException $e) {
            $this->assertStringContainsString($reason, $e->codeKey);

            return;
        }

        $this->fail('not refused: '.$reason);
    }
}
