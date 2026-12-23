<?php

namespace App\Modules\SalonCommission\Tests;

use App\Modules\SalonBills\Models\SalonBill;
use App\Modules\SalonBills\Support\Bills;
use App\Modules\SalonCommission\Models\CommissionMonth;
use App\Modules\SalonCommission\Models\CommissionRule;
use App\Modules\SalonCommission\Support\CommissionException;
use App\Modules\SalonCommission\Support\Months;
use App\Modules\SalonCommission\Support\Reckon;
use App\Modules\SalonCommission\Support\Rules;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Tests\SalonSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** M42.04 A salon with bills and rules for the tests. Added by hand (batch 26). */
trait CommissionSetup
{
    use SalonSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpSalon();
    }

    /** @param array<string, mixed> $data */
    protected function rule(string $scope, string $way, int $value, ?SalonStaff $staff = null, array $data = []): CommissionRule
    {
        return Rules::add($this->salon, $data + ['scope' => $scope, 'way' => $way, 'value' => $value, 'staff_id' => $staff?->id, 'starts_on' => '2026-11-01'], (string) $this->salonOwner->id);
    }

    /** A bill paid at once: rows of [service, staff, discount in percent]. @param list<array{0: SalonService, 1: ?SalonStaff, 2?: string}> $rows */
    protected function bill(array $rows, array $data = []): SalonBill
    {
        return Bills::create($this->salon, $data + [
            'form_key' => (string) Str::uuid(), 'customer_name' => 'পথচারী', 'auto_pay' => true, 'payments' => [['account_id' => $this->cash()]],
            'services' => array_map(fn (array $r) => ['service_id' => $r[0]->id, 'staff_id' => $r[1]?->id] + (isset($r[2]) ? ['discount_type' => 'percent', 'discount_value' => $r[2]] : []), $rows),
        ], (string) $this->salonOwner->id);
    }

    protected function total(string $month, SalonStaff $staff): int
    {
        return Reckon::month($this->salon, $month, (string) $staff->id)[$staff->id]['total'] ?? 0;
    }

    protected function close(string $month): CommissionMonth
    {
        return Months::close($this->salon, $month, array_sum(array_column(Reckon::month($this->salon, $month), 'total')), (string) $this->salonOwner->id);
    }

    /** Debit less credit of an account. */
    protected function balance(string $code, ?string $party = null): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->salon->id)->where('a.code', $code)->when($party, fn ($q) => $q->where('l.party_id', $party))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net');
    }

    protected function cash(): string
    {
        return (string) DB::table('accounts')->where('business_id', $this->salon->id)->where('code', '1010')->value('id');
    }

    protected function refused(\Closure $do): string
    {
        try {
            $do();
        } catch (CommissionException $e) {
            return $e->reason;
        }

        $this->fail('nothing was refused');
    }
}
