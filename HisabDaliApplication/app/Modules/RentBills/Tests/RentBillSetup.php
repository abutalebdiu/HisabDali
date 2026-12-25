<?php

namespace App\Modules\RentBills\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentBills\Support\Taking;
use App\Modules\RentCharges\Support\ChargeBook;
use App\Modules\RentTerms\Support\Agreements;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Vouchers\Support\VoucherException;

/** The landlord of RentSetup with an agreement for A1: 12,000 a month, to be paid until the 10th. Added by hand (batch 34). */
trait RentBillSetup
{
    use RentSetup;

    protected function setUpBills(): void
    {
        $this->setUpRent();
        $this->agree($this->tenancy, 12000_00, '2026-06-01');
    }

    /** @param array<string, mixed> $more */
    protected function agree(RentTenancy $tenancy, int $rent, string $from, array $more = []): void
    {
        Agreements::write($tenancy, ['starts_on' => $from, 'rent' => $rent, 'due_day' => 10] + $more, $this->rentUserId);
    }

    protected function cash(): string
    {
        return (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->rent->getKey())->where('code', '1010')->value('id');
    }

    /** @return array<string, mixed> */
    protected function proposal(string $month, ?RentTenancy $tenancy = null, string $kind = RentBill::MONTH): array
    {
        $tenancy ??= $this->tenancy;

        return Proposal::for($tenancy->fresh(), $month, new ChargeBook($this->rent, $month, [(string) $tenancy->unit_id]), $kind);
    }

    /** The bill of a month as it is proposed. */
    protected function billFor(string $month, ?RentTenancy $tenancy = null): RentBill
    {
        $p = $this->proposal($month, $tenancy);

        return RentBills::make($tenancy ?? $this->tenancy, $month, ['lines' => Proposal::ready($p), 'due_on' => $p['due_on'], 'day' => $p['day']], $this->rentUserId);
    }

    protected function pay(int $paisa, string $day = '2026-12-25', ?RentTenancy $tenancy = null): Voucher
    {
        return Taking::take($tenancy ?? $this->tenancy, $paisa, ['day' => $day, 'account_id' => $this->cash()], $this->rentUserId);
    }

    protected function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (RentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertDoesNotMatchRegularExpression('/^rent_[a-z]+\./', $e->userMessage());
        } catch (VoucherException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }
}
