<?php

namespace App\Modules\MilkRounds\Tests;

use App\Modules\DairyCows\Tests\DairySetup;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\MilkBills\Models\MilkBill;
use App\Modules\MilkBills\Support\MilkBills;
use App\Modules\MilkCustomers\Models\MilkCustomer;
use App\Modules\MilkCustomers\Support\Customers;
use App\Modules\MilkCustomers\Support\MilkException;
use App\Modules\MilkCustomers\Support\Prices;
use App\Modules\MilkRounds\Support\Deliveries;
use App\Modules\MilkRounds\Support\RoundSheet;
use App\Modules\Parties\Support\PartyBalances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M58.05 A dairy farm with daily customers for the tests; its day is 2026-12-22. Added by hand (batch 36). */
trait MilkSetup
{
    use DairySetup;

    /** @param array<string, mixed> $data */
    protected function customer(string $name, ?float $morning = 2, ?float $evening = null, array $data = []): MilkCustomer
    {
        return Customers::add($this->business, $data + ['party_name' => $name, 'morning_litre' => $morning, 'evening_litre' => $evening, 'starts_on' => '2026-12-01'], (string) $this->user->id);
    }

    protected function price(int $taka, string $from = '2026-12-01', ?MilkCustomer $of = null): void
    {
        Prices::set($this->business, $of, $taka * 100, $from, (string) $this->user->id);
    }

    /** Give these litres, whatever stands there now. @param array<string, ?float> $litres by customer id @param array{answer?: ?string, reason?: ?string} $wait */
    protected function give(array $litres, string $day = '2026-12-20', string $time = 'morning', array $wait = []): int
    {
        $rows = RoundSheet::of($this->business, $day, $time, false)['rows'];

        return Deliveries::write($this->business, $day, $time, $litres, array_map(fn ($r) => $r['now'], $rows), null, [], $wait + ['answer' => null, 'reason' => null], (string) $this->user->id);
    }

    /** One bill of all that is open in these days. */
    protected function bill(MilkCustomer $c, string $from = '2026-12-01', string $to = '2026-12-22', int $less = 0, ?string $note = null): MilkBill
    {
        $seen = MilkBills::preview($this->business, $from, $to, (string) $c->getKey())[(string) $c->getKey()]['paisa'] ?? 0;

        return MilkBills::one($this->business, $c, $from, $to, ['seen' => $seen, 'less' => $less, 'note' => $note], (string) Str::uuid(), (string) $this->user->id);
    }

    /** What stands on the income of milk for one cow, in the ledger (null: on no cow). */
    protected function milkMoney(?LivestockUnit $cow = null): int
    {
        return -(int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->where('a.code', '4986')
            ->when($cow, fn ($q) => $q->where('l.asset_id', $cow->asset_id), fn ($q) => $q->whereNull('l.asset_id'))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as net')->value('net');
    }

    /** What a person owes, in the ledger. */
    protected function owes(MilkCustomer $c): int
    {
        return PartyBalances::receivable((string) $this->business->id, (string) $c->party_id);
    }

    protected function milkRefusal(\Closure $do): ?string
    {
        try {
            $do();
        } catch (MilkException $e) {
            $this->assertStringNotContainsString('milk_customers.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }
}
