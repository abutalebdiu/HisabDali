<?php

namespace App\Modules\Instalments\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Instalments\Models\InstalmentPlan;
use App\Modules\Instalments\Support\Instalments;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** M13.10 A transport business with a seller, a vehicle and the clock on 22 December 2026. Added by hand (batch 21). */
trait InstalmentTestSetup
{
    protected Business $business;

    protected array $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-22 11:00', 'Asia/Dhaka'));
        $this->owner = $this->signInOwner('transport');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    /** Debit less credit on an account. */
    protected function net(string $code): int
    {
        return (int) DB::table('ledger_lines')->where('business_id', $this->business->id)->where('account_id', $this->account($code))->selectRaw('coalesce(sum(debit) - sum(credit), 0) as n')->value('n');
    }

    protected function party(string $name = 'রহমান মোটরস', ?Business $business = null): Party
    {
        $party = new Party;
        $party->forceFill(['business_id' => ($business ?? $this->business)->id, 'name' => $name])->save();

        return $party;
    }

    protected function vehicle(string $name = 'লাল সিএনজি', array $fields = []): Asset
    {
        return AssetRegister::create('vehicle', $fields + ['name' => $name, 'ownership' => 'own'], [], $this->business);
    }

    /** ৳5,00,000 with ৳1,00,000 down, ৳60,000 interest, 10 months of ৳46,000 from 10 October. */
    protected function buy(array $changes = []): InstalmentPlan
    {
        return Instalments::create($this->business, array_replace([
            'party_id' => $changes['party_id'] ?? $this->party()->id, 'asset_id' => isset($changes['new_asset']) ? null : ($changes['asset_id'] ?? $this->vehicle()->id),
            'bought_on' => '2026-09-10', 'price_paisa' => 50000000, 'down_paisa' => 10000000, 'pay_account_id' => $this->account('1010'),
            'charge_paisa' => 6000000, 'freq' => 'monthly', 'every' => 1, 'count' => 10, 'first_due_on' => '2026-10-10', 'remind_before_days' => 3,
        ], $changes), $this->owner['user']->id);
    }

    protected function give(InstalmentPlan $plan, int $paisa, string $day = '2026-12-20', array $more = []): Voucher
    {
        return Instalments::pay($plan, $more + ['voucher_date' => $day, 'account_id' => $this->account('1010'), 'amount_paisa' => $paisa], $this->owner['user']->id);
    }
}
